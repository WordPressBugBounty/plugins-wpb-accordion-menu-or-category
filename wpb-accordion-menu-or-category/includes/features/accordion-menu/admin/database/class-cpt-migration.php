<?php
defined('ABSPATH') || exit;

/**
 * Migrates legacy `wpb_wmca_shortcodes` CPT posts (from the old "WPB Accordion
 * Menu or Category" free and Pro plugins) into the custom DB table.
 *
 * Runs in the background, on its own:
 *  - on `init` of any request (front end, admin, REST, cron) until it's done,
 *    guarded by a lock and a small time budget, so the first visitor after
 *    the update normally completes it in one go;
 *  - via a WP-Cron single event as a backup when a run had to stop early.
 * Until a legacy accordion is migrated, wpbean_me_resolve_accordion() renders
 * it straight from its post meta, so nothing ever shows up broken.
 *
 * IDs are preserved: each migrated row gets `id = legacy post ID` (when free),
 * and the table's AUTO_INCREMENT is moved past the highest legacy ID first,
 * so `[wpb_wmca_accordion_pro id="123"]`, widgets, blocks and Elementor
 * widgets that stored legacy IDs keep resolving to the same accordion — and a
 * future accordion can never take a legacy ID. `legacy_post_id` is stored too
 * (fallback lookup if an ID was already taken).
 *
 * Idempotent: a duplicate-check guard on `legacy_post_id` prevents
 * re-importing the same CPT post. Legacy posts/meta are never modified or
 * deleted.
 */
class WPBean_ME_CPT_Migration
{
    const CPT_SLUG    = 'wpb_wmca_shortcodes';
    const META_PREFIX = 'wpb_wmca_';
    const CHUNK_SIZE  = 25;

    const DONE_OPT    = 'wpb_me_cpt_migration_done';
    const LAST_ID_OPT = 'wpb_me_cpt_migration_last_id';

    /** Lock (option holding a timestamp) so concurrent requests don't run the same chunk. */
    const LOCK_OPT = 'wpb_me_cpt_migration_lock';
    const LOCK_TTL = 60;

    /** AUTO_INCREMENT already moved past the highest legacy ID. */
    const PREPARED_OPT = 'wpb_me_cpt_migration_prepared';

    /** Migrated-count + "show the success notice" flag. */
    const RESULT_OPT = 'wpb_me_cpt_migration_result';

    /** Seconds one request may spend migrating before handing over to cron. */
    const TIME_BUDGET = 3.0;

    const CRON_HOOK = 'wpbean_me_cpt_migration_batch';

    const STATUSES = ['publish', 'draft', 'pending', 'private', 'future', 'trash'];

    /**
     * Register hooks. Safe to call more than once per request.
     */
    public static function init()
    {
        static $booted = false;
        if ($booted) {
            return;
        }
        $booted = true;

        add_action(self::CRON_HOOK, [__CLASS__, 'run']);
        add_action('admin_notices', [__CLASS__, 'show_notice']);

        if (get_option(self::DONE_OPT)) {
            return;
        }

        // init:10, registered right after WPBean_ME_Accordions_Migrator::maybe_upgrade()
        // (same priority, earlier registration = runs first, so the table exists)
        // and before the off-canvas shortcode's own init:10 callback reads the
        // table to attach legacy custom-hook buttons — so even the very first
        // request after the update sees migrated rows.
        add_action('init', [__CLASS__, 'run'], 10);
    }

    /*--------------------------------------------------------------
    # RUNNER
    --------------------------------------------------------------*/

    /**
     * Migrate as many chunks as fit in TIME_BUDGET; schedule a cron event
     * for the rest.
     */
    public static function run()
    {
        if (get_option(self::DONE_OPT)) {
            return;
        }

        if (! self::table_exists() || ! self::acquire_lock()) {
            return;
        }

        try {
            self::prepare_auto_increment();

            $start = microtime(true);
            do {
                $more = self::process_chunk();
            } while ($more && (microtime(true) - $start) < self::TIME_BUDGET);

            if ($more) {
                self::schedule_next();
            }
        } catch (\Throwable $e) {
            // Never break a page load over the migration — legacy accordions
            // keep rendering from post meta; retry on a later request.
            self::schedule_next();
        } finally {
            self::release_lock();
        }
    }

    /**
     * Process one CHUNK_SIZE batch of CPT posts. Advances a cursor (last
     * processed ID) stored in options so progress survives across requests.
     *
     * @return bool True when more posts may remain.
     */
    public static function process_chunk()
    {
        global $wpdb;

        $last_id  = (int) get_option(self::LAST_ID_OPT, 0);
        $table    = WPBean_ME_Accordions_Schema::table_name();
        $statuses = "'" . implode("','", self::STATUSES) . "'";

        $posts = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT ID, post_title, post_status, post_date, post_modified
                 FROM {$wpdb->posts}
                 WHERE post_type   = %s
                   AND post_status IN ({$statuses})
                   AND ID          > %d
                 ORDER BY ID ASC
                 LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                self::CPT_SLUG,
                $last_id,
                self::CHUNK_SIZE
            ),
            ARRAY_A
        );

        if (empty($posts)) {
            self::complete();
            return false;
        }

        // One query for all meta of this chunk instead of one per post.
        update_meta_cache('post', wp_list_pluck($posts, 'ID'));

        $migrated = 0;

        foreach ($posts as $post) {
            $legacy_id = (int) $post['ID'];

            $already_migrated = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE legacy_post_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $legacy_id
                )
            );

            if ($already_migrated) {
                continue;
            }

            $title = '' !== trim((string) $post['post_title'])
                ? $post['post_title']
                /* translators: %d: legacy accordion ID */
                : sprintf(__('Accordion #%d', 'wpb-accordion-menu-or-category'), $legacy_id);

            $data = [
                'title'          => $title,
                'status'         => self::map_status($post['post_status']),
                'config'         => wp_json_encode(self::build_config($legacy_id)),
                'config_version' => 1,
                'legacy_post_id' => $legacy_id,
                'created_at'     => $post['post_date'],
                'updated_at'     => $post['post_modified'],
            ];
            $formats = ['%s', '%s', '%s', '%d', '%d', '%s', '%s'];

            // Keep the legacy ID as the row ID when it's free.
            $id_taken = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare("SELECT id FROM {$table} WHERE id = %d", $legacy_id) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            );

            $inserted = false;
            if (! $id_taken) {
                $inserted = $wpdb->insert($table, ['id' => $legacy_id] + $data, array_merge(['%d'], $formats)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            }
            if (! $inserted) {
                $inserted = $wpdb->insert($table, $data, $formats); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            }

            if ($inserted) {
                $migrated++;
                // A pre-migration lookup may have cached "no row" for this legacy ID.
                wp_cache_delete('accordion_legacy_' . $legacy_id, 'WPBean_ME_accordions');
                wp_cache_delete('accordion_' . $legacy_id, 'WPBean_ME_accordions');
            }
        }

        if ($migrated) {
            $result          = self::get_result();
            $result['count'] += $migrated;
            update_option(self::RESULT_OPT, $result, false);
        }

        update_option(self::LAST_ID_OPT, (int) end($posts)['ID'], false);

        if (count($posts) < self::CHUNK_SIZE) {
            self::complete();
            return false;
        }

        return true;
    }

    /**
     * Everything migrated: mark done and clear caches that may still hold
     * markup rendered by the legacy plugin.
     */
    private static function complete()
    {
        update_option(self::DONE_OPT, time());
        delete_option(self::LAST_ID_OPT);
        wp_clear_scheduled_hook(self::CRON_HOOK);

        if (class_exists('WPBean_ME_Accordions_Repository')) {
            WPBean_ME_Accordions_Repository::flush_all_caches();
        }

        $result = self::get_result();
        if ($result['count'] > 0) {
            $result['notice'] = 1;
            update_option(self::RESULT_OPT, $result, false);
            self::clear_page_builder_caches();
        }

        /**
         * Fires once all legacy accordions are in the new table.
         *
         * @param int $count Number of accordions migrated.
         */
        do_action('wpbean_me_legacy_migration_complete', $result['count']);
    }

    /**
     * Elementor can cache a widget's rendered HTML (element cache) and its
     * generated CSS — both may still contain the legacy plugin's markup.
     */
    private static function clear_page_builder_caches()
    {
        delete_post_meta_by_key('_elementor_element_cache');

        try {
            if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
        } catch (\Throwable $e) {
            // Cache clearing is best-effort.
        }
    }

    /**
     * Move the table's AUTO_INCREMENT past the highest legacy post ID, once,
     * so new accordions never get an ID an old shortcode still points at.
     */
    private static function prepare_auto_increment()
    {
        global $wpdb;

        if (get_option(self::PREPARED_OPT)) {
            return;
        }

        $table      = WPBean_ME_Accordions_Schema::table_name();
        $max_legacy = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare("SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type = %s", self::CPT_SLUG)
        );

        if ($max_legacy > 0) {
            // MySQL 8 caches table statistics (information_schema_stats_expiry),
            // so Auto_increment may be stale — never lower than the real value,
            // though, and MAX(id) + 1 is a floor for it.
            $status  = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $max_row = (int) $wpdb->get_var("SELECT MAX(id) FROM {$table}"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $next_id = max($max_row + 1, $status && isset($status->Auto_increment) ? (int) $status->Auto_increment : 0);

            if ($next_id <= $max_legacy) {
                $wpdb->query("ALTER TABLE {$table} AUTO_INCREMENT = " . ($max_legacy + 1)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
        }

        update_option(self::PREPARED_OPT, 1, false);
    }

    private static function schedule_next()
    {
        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + 30, self::CRON_HOOK);
        }
    }

    private static function acquire_lock(): bool
    {
        $now = time();

        // add_option() is a no-op (returns false) when the option exists.
        if (add_option(self::LOCK_OPT, $now, '', 'no')) {
            return true;
        }

        $locked_at = (int) get_option(self::LOCK_OPT, 0);
        if ($locked_at && ($now - $locked_at) < self::LOCK_TTL) {
            return false;
        }

        // Stale lock (a run died mid-way) — take it over.
        update_option(self::LOCK_OPT, $now, false);
        return true;
    }

    private static function release_lock()
    {
        delete_option(self::LOCK_OPT);
    }

    private static function table_exists(): bool
    {
        global $wpdb;
        $table = WPBean_ME_Accordions_Schema::table_name();
        return $table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    private static function get_result(): array
    {
        $result = get_option(self::RESULT_OPT, []);
        return [
            'count'  => (int) ($result['count'] ?? 0),
            'notice' => (int) ($result['notice'] ?? 0),
        ];
    }

    /**
     * Whether legacy accordions exist that haven't been migrated yet.
     * Used to skip seeding the sample accordion on legacy sites.
     */
    public static function has_legacy_posts(): bool
    {
        global $wpdb;
        return (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare("SELECT 1 FROM {$wpdb->posts} WHERE post_type = %s LIMIT 1", self::CPT_SLUG)
        );
    }

    /*--------------------------------------------------------------
    # ADMIN NOTICE
    --------------------------------------------------------------*/

    public static function show_notice()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        if (! get_option(self::DONE_OPT)) {
            if (! self::has_legacy_posts()) {
                return;
            }
?>
            <div class="notice notice-info">
                <p>
                    <strong><?php esc_html_e('WPBean Menu Extender', 'wpb-accordion-menu-or-category'); ?>:</strong>
                    <?php esc_html_e('Moving your accordions from WPB Accordion Menu or Category to the new system in the background. They keep working on your site meanwhile — no action needed.', 'wpb-accordion-menu-or-category'); ?>
                </p>
            </div>
        <?php
            return;
        }

        $result = self::get_result();
        if (! $result['notice']) {
            return;
        }
        $result['notice'] = 0;
        update_option(self::RESULT_OPT, $result, false);
        ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <strong><?php esc_html_e('WPBean Menu Extender', 'wpb-accordion-menu-or-category'); ?>:</strong>
                <?php
                printf(
                    /* translators: %d: number of accordions */
                    esc_html(_n('%d accordion was moved to the new system.', '%d accordions were moved to the new system.', $result['count'], 'wpb-accordion-menu-or-category')),
                    (int) $result['count']
                );
                ?>
                <?php esc_html_e('They keep their IDs, so existing shortcodes, widgets, blocks and Elementor widgets work unchanged.', 'wpb-accordion-menu-or-category'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wpb-accordions')); ?>"><?php esc_html_e('View accordions', 'wpb-accordion-menu-or-category'); ?></a>
            </p>
        </div>
<?php
    }

    /*--------------------------------------------------------------
    # PRIVATE HELPERS
    --------------------------------------------------------------*/

    /**
     * Build a fully-mapped config array from legacy CPT post meta.
     *
     * The old system stored settings as flat snake_case meta keys
     * (with a typo: `data_socure`) and serialised arrays for composite
     * values. This method:
     *   1. Collects all `wpb_wmca_*` meta values and unserialises them.
     *   2. Renames every key to the camelCase convention used by the new UI.
     *   3. Flattens serialised composite keys (skin_customizer,
     *      typography_customizer, hamburger_style, etc.) into top-level keys.
     *   4. Collapses per-taxonomy and per-post-type filter keys into the
     *      generic taxExclude / postsExclude family.
     *   5. Casts string booleans ("1"/"") and string numbers to proper types.
     */
    public static function build_config(int $post_id): array
    {
        $all_meta = get_post_meta($post_id);
        $raw      = [];
        $prefix   = self::META_PREFIX;
        $plen     = strlen($prefix);

        foreach ($all_meta as $key => $values) {
            if (strncmp($key, $prefix, $plen) !== 0) {
                continue;
            }
            $short       = substr($key, $plen);
            $raw[$short] = maybe_unserialize($values[0] ?? '');
        }

        // ── 1. Simple 1-to-1 key renames ─────────────────────────────────────
        // 'data_socure' is a typo in the old codebase for 'data_source';
        // the new key is 'dataSource'.
        $key_map = [
            'data_socure'                           => 'dataSource',
            'menu_id'                               => 'menuId',
            'menu_depth'                            => 'menuDepth',
            'jc_submenu'                            => 'jcSubmenu',
            'taxonomy'                              => 'taxonomy',
            'tax_orderby'                           => 'taxOrderby',
            'tax_order'                             => 'taxOrder',
            'tax_show_count'                        => 'taxShowCount',
            'tax_hide_empty'                        => 'taxHideEmpty',
            'tax_hide_out_of_stock'                 => 'taxHideOutOfStock',
            'tax_hierarchical'                      => 'taxHierarchical',
            'tax_number'                            => 'taxNumber',
            'tax_depth'                             => 'taxDepth',
            'tax_show_icon'                         => 'taxShowIcon',
            'tax_show_posts'                        => 'taxShowPosts',
            'only_active_child'                     => 'taxOnlyActiveChild',
            'only_current_post_categories'          => 'taxOnlyCurrentPostCategories',
            'show_active_parents'                   => 'taxShowActiveParents',
            'show_active_siblings'                  => 'taxShowActiveSiblings',
            'show_active_parents_back_icon'         => 'taxShowActiveParentsBackIcon',
            'show_included_childs'                  => 'taxShowIncludedChilds',
            'hierarchical_post_type'                => 'postsPostType',
            'hierarchical_post_depth'               => 'postsDepth',
            'hierarchical_post_orderby'             => 'postsOrderby',
            'hierarchical_post_only_active_child'   => 'postsOnlyActiveChild',
            'keyboard_accessibility'                => 'keyboardAccessibility',
            'esc_close'                             => 'escClose',
            'depth_spacing'                         => 'depthSpacing',
            'collapse_previous'                     => 'collapsePrevious',
            'expand_all'                            => 'expandAll',
            'save_expanded'                         => 'saveExpanded',
            'accordion_duration'                    => 'accordionDuration',
            'hover_trigger'                         => 'hoverTrigger',
            'hover_trigger_delay'                   => 'hoverTriggerDelay',
            'css_class'                             => 'cssClass',
            'skin'                                  => 'skin',
            'hamburger'                             => 'hamburger',
            'hamburger_mobile_only'                 => 'hamburgerMobileOnly',
            'hamburger_type'                        => 'hamburgerType',
            'hamburger_animation'                   => 'hamburgerAnimation',
            'hamburger_position'                    => 'hamburgerPosition',
            'hamburger_default_state'               => 'hamburgerDefaultState',
            'hamburger_default_state_mobile_screen' => 'hamburgerDefaultStateMobileScreen',
            'hamburger_btn_type'                    => 'hamburgerBtnType',
            'hamburger_title'                       => 'hamburgerTitle',
            'hamburger_speed'                       => 'hamburgerSpeed',
            'off_canvas'                            => 'offCanvas',
            'off_canvas_type'                       => 'offCanvasType',
            'off_canvas_fullwidth_inner_width'      => 'offCanvasFullwidthInnerWidth',
            'off_canvas_inner_width'                => 'offCanvasInnerWidth',
            'off_canvas_sidebar_width'              => 'offCanvasSidebarWidth',
            'off_canvas_sidebar_spacing'            => 'offCanvasSidebarSpacing',
            'off_canvas_bg'                         => 'offCanvasBg',
            'off_canvas_header'                     => 'offCanvasHeader',
            'off_canvas_btn_visibility'             => 'offCanvasBtnVisibility',
            'off_canvas_btn_type'                   => 'offCanvasBtnType',
            'off_canvas_btn_title'                  => 'offCanvasBtnTitle',
            'off_canvas_btn_bg'                     => 'offCanvasBtnBg',
            'off_canvas_btn_color'                  => 'offCanvasBtnColor',
            'off_canvas_btn_spacing'                => 'offCanvasBtnSpacing',
            'off_canvas_btn_height'                 => 'offCanvasBtnHeight',
            'off_canvas_need_hook_settings'         => 'offCanvasNeedHookSettings',
            'off_canvas_btn_hook_settings'          => 'offCanvasBtnHookSettings',
            'off_canvas_add_custom_content'         => 'offCanvasAddCustomContent',
            'control_max_height'                    => 'controlMaxHeight',
            'accordion_max_height'                  => 'accordionMaxHeight',
            'accordion_full_height_expand_text'     => 'accordionFullHeightExpandText',
            'accordion_full_height_less_text'       => 'accordionFullHeightLessText',
            'accordion_full_height_expand_icon'     => 'accordionFullHeightExpandIcon',
            'before_accordion'                      => 'beforeAccordion',
            'after_accordion'                       => 'afterAccordion',
        ];

        $config = ['version' => 1];

        foreach ($key_map as $old => $new) {
            if (array_key_exists($old, $raw)) {
                $config[$new] = $raw[$old];
            }
        }

        // ── 2. Flatten tax_show_posts_options ─────────────────────────────────
        if (is_array($raw['tax_show_posts_options'] ?? null)) {
            $opts     = $raw['tax_show_posts_options'];
            $opts_map = [
                'wpb_wmca_tax_post_type'           => 'taxPostType',
                'wpb_wmca_tax_numberposts'          => 'taxNumberposts',
                'wpb_wmca_tax_post_orderby'         => 'taxPostOrderby',
                'wpb_wmca_tax_post_order'           => 'taxPostOrder',
                'wpb_wmca_show_wc_price'            => 'taxShowWcPrice',
                'wpb_wmca_only_top_cats_with_posts' => 'taxOnlyTopCatsWithPosts',
            ];
            foreach ($opts_map as $old => $new) {
                if (array_key_exists($old, $opts)) {
                    $config[$new] = $opts[$old];
                }
            }
        }

        // ── 3. Flatten skin_customizer ────────────────────────────────────────
        if (is_array($raw['skin_customizer'] ?? null)) {
            $sc = $raw['skin_customizer'];
            if (isset($sc['wpb_wmca_bg_colors'])) {
                $config['bgColors'] = $sc['wpb_wmca_bg_colors'];
            }
            if (isset($sc['wpb_wmca_text_colors'])) {
                $config['textColors'] = $sc['wpb_wmca_text_colors'];
            }
            if (isset($sc['wpb_wmca_border_colors'])) {
                $config['borderColors'] = $sc['wpb_wmca_border_colors'];
            }
        }

        // ── 4. Flatten typography_customizer ──────────────────────────────────
        if (is_array($raw['typography_customizer'] ?? null)) {
            $tc      = $raw['typography_customizer'];
            $tc_map  = [
                'wpb_wmca_text_transform' => 'textTransform',
                'wpb_wmca_font_size'      => 'fontSize',
                'wpb_wmca_line_height'    => 'lineHeight',
                'wpb_wmca_font_weight'    => 'fontWeight',
                'wpb_wmca_letter_spacing' => 'letterSpacing',
                'wpb_wmca_word_spacing'   => 'wordSpacing',
                'wpb_wmca_icon_font_size' => 'iconFontSize',
            ];
            foreach ($tc_map as $old => $new) {
                if (array_key_exists($old, $tc)) {
                    $config[$new] = $tc[$old];
                }
            }
        }

        // ── 5. Flatten spacing_customizer ─────────────────────────────────────
        if (is_array($raw['spacing_customizer'] ?? null)) {
            $spc = $raw['spacing_customizer'];
            if (array_key_exists('wpb_wmca_need_spacing_customizer', $spc)) {
                $config['needSpacingCustomizer'] = $spc['wpb_wmca_need_spacing_customizer'];
            }
            if (isset($spc['wpb_wmca_spacing'])) {
                $config['spacing'] = $spc['wpb_wmca_spacing'];
            }
            if (isset($spc['wpb_wmca_child_spacing'])) {
                $config['childSpacing'] = $spc['wpb_wmca_child_spacing'];
            }
        }

        // ── 6. Flatten hamburger_style ────────────────────────────────────────
        if (is_array($raw['hamburger_style'] ?? null)) {
            $hs     = $raw['hamburger_style'];
            $hs_map = [
                'wpb_wmca_hamburger_slide_width'      => 'hamburgerSlideWidth',
                'wpb_wmca_hamburger_btn_bg'           => 'hamburgerBtnBg',
                'wpb_wmca_hamburger_btn_color'        => 'hamburgerBtnColor',
                'wpb_wmca_hamburger_btn_spacing'      => 'hamburgerBtnSpacing',
                'wpb_wmca_hamburger_btn_margin'       => 'hamburgerBtnMargin',
                'wpb_wmca_hamburger_btn_zindex'       => 'hamburgerBtnZindex',
                'wpb_wmca_hamburger_slide_bg'         => 'hamburgerSlideBg',
                'wpb_wmca_hamburger_slide_close_icon' => 'hamburgerSlideCloseIcon',
                'wpb_wmca_hamburger_slide_spacing'    => 'hamburgerSlideSpacing',
                'wpb_wmca_hamburger_slide_zindex'     => 'hamburgerSlideZindex',
            ];
            foreach ($hs_map as $old => $new) {
                if (array_key_exists($old, $hs)) {
                    $config[$new] = $hs[$old];
                }
            }
        }

        // ── 7. Flatten off_canvas_header_settings ────────────────────────────
        if (is_array($raw['off_canvas_header_settings'] ?? null)) {
            $ohs     = $raw['off_canvas_header_settings'];
            $ohs_map = [
                'wpb_wmca_off_canvas_header_logo_type' => 'offCanvasHeaderLogoType',
                'wpb_wmca_off_canvas_header_sitelogo'  => 'offCanvasHeaderSitelogo',
                'wpb_wmca_off_canvas_header_text'      => 'offCanvasHeaderText',
                'wpb_wmca_off_canvas_header_spacing'   => 'offCanvasHeaderSpacing',
            ];
            foreach ($ohs_map as $old => $new) {
                if (array_key_exists($old, $ohs)) {
                    $config[$new] = $ohs[$old];
                }
            }
        }

        // ── 8. Flatten off_canvas_custom_content_settings ────────────────────
        if (is_array($raw['off_canvas_custom_content_settings'] ?? null)) {
            $ocs = $raw['off_canvas_custom_content_settings'];
            if (array_key_exists('wpb_wmca_off_canvas_custom_content_before', $ocs)) {
                $config['offCanvasCustomContentBefore'] = $ocs['wpb_wmca_off_canvas_custom_content_before'];
            }
            if (array_key_exists('wpb_wmca_off_canvas_custom_content_after', $ocs)) {
                $config['offCanvasCustomContentAfter'] = $ocs['wpb_wmca_off_canvas_custom_content_after'];
            }
        }

        // ── 9. Collapse per-taxonomy filter keys → generic taxExclude/taxInclude/taxChildOf
        // The old system stored separate exclude/include/child_of for each taxonomy slug.
        // Pick the set that matches the taxonomy the user had selected.
        $active_tax    = $raw['taxonomy'] ?? '';
        $tax_filter_map = [
            'category'      => ['tax_category_exclude',      'tax_category_include',      'tax_category_child_of'],
            'post_tag'      => ['tax_post_tag_exclude',      'tax_post_tag_include',      'tax_post_tag_child_of'],
            'product_brand' => ['tax_product_brand_exclude', 'tax_product_brand_include', 'tax_product_brand_child_of'],
            'product_cat'   => ['tax_product_cat_exclude',   'tax_product_cat_include',   'tax_product_cat_child_of'],
            'product_tag'   => ['tax_product_tag_exclude',   'tax_product_tag_include',   'tax_product_tag_child_of'],
        ];
        if (isset($tax_filter_map[$active_tax])) {
            [$ex, $in, $co]      = $tax_filter_map[$active_tax];
            $config['taxExclude'] = $raw[$ex] ?? '';
            $config['taxInclude'] = $raw[$in] ?? '';
            $config['taxChildOf'] = $raw[$co] ?? '';
        }

        // ── 10. Collapse per-post-type filter keys → generic postsExclude/postsInclude/postsChildOf
        $active_pt       = $raw['hierarchical_post_type'] ?? '';
        $posts_filter_map = [
            'post'    => ['hierarchical_post_post_exclude',    'hierarchical_post_post_include',    'hierarchical_post_post_child_of'],
            'page'    => ['hierarchical_post_page_exclude',    'hierarchical_post_page_include',    'hierarchical_post_page_child_of'],
            'product' => ['hierarchical_post_product_exclude', 'hierarchical_post_product_include', 'hierarchical_post_product_child_of'],
        ];
        if (isset($posts_filter_map[$active_pt])) {
            [$ex, $in, $co]        = $posts_filter_map[$active_pt];
            $config['postsExclude'] = $raw[$ex] ?? '';
            $config['postsInclude'] = $raw[$in] ?? '';
            $config['postsChildOf'] = $raw[$co] ?? '';
        } elseif ($active_pt) {
            // Unlisted hierarchical post type — attempt dynamic key lookup.
            $config['postsExclude'] = $raw["hierarchical_post_{$active_pt}_exclude"]  ?? '';
            $config['postsInclude'] = $raw["hierarchical_post_{$active_pt}_include"]  ?? '';
            $config['postsChildOf'] = $raw["hierarchical_post_{$active_pt}_child_of"] ?? '';
        }

        // ── 11. Free-plugin accordions ───────────────────────────────────────
        // The free plugin stored fewer keys, checkboxes as "on"/"", and the
        // skin under `accordion_skin` (Pro: `skin`). It always rendered
        // taxonomies hierarchically and always remembered open items, with
        // a 400ms slide — options Pro made configurable. Without these the
        // new templates' defaults would flatten free category trees.
        if (self::is_free_format($raw)) {
            $config['skin']              = ! empty($raw['accordion_skin']) ? (string) $raw['accordion_skin'] : 'dark';
            $config['taxHierarchical']   = true;
            $config['saveExpanded']      = true;
            $config['accordionDuration'] = 400;
            $config['legacyEdition']     = 'free';
        }

        // ── 12. Cast types ────────────────────────────────────────────────────
        // Old meta stores booleans as "1"/"" (Pro, Codestar) or "on"/"" (free),
        // and all numbers as strings. Cast to match the JS defaultSettings types.
        $bool_keys = [
            'taxShowCount',
            'taxHideEmpty',
            'taxHideOutOfStock',
            'taxHierarchical',
            'taxShowIcon',
            'taxShowPosts',
            'taxOnlyActiveChild',
            'taxOnlyCurrentPostCategories',
            'taxShowActiveParents',
            'taxShowActiveSiblings',
            'taxShowActiveParentsBackIcon',
            'taxShowIncludedChilds',
            'taxShowWcPrice',
            'taxOnlyTopCatsWithPosts',
            'postsOnlyActiveChild',
            'jcSubmenu',
            'keyboardAccessibility',
            'escClose',
            'depthSpacing',
            'collapsePrevious',
            'expandAll',
            'saveExpanded',
            'hoverTrigger',
            'hamburger',
            'hamburgerMobileOnly',
            'offCanvas',
            'offCanvasHeader',
            'offCanvasNeedHookSettings',
            'offCanvasAddCustomContent',
            'controlMaxHeight',
            'needSpacingCustomizer',
        ];

        $int_keys = [
            'menuDepth',
            'taxNumber',
            'taxDepth',
            'taxNumberposts',
            'postsDepth',
            'accordionDuration',
            'hoverTriggerDelay',
            'hamburgerSpeed',
            'hamburgerBtnZindex',
            'hamburgerSlideZindex',
            'accordionMaxHeight',
        ];

        foreach ($bool_keys as $key) {
            if (array_key_exists($key, $config)) {
                $config[$key] = self::to_bool($config[$key]);
            }
        }

        foreach ($int_keys as $key) {
            if (array_key_exists($key, $config)) {
                $config[$key] = (int) $config[$key];
            }
        }

        return $config;
    }

    /**
     * Free-plugin accordions have no Pro `skin` key; they have the free
     * plugin's `accordion_skin` key and/or "on" checkbox values.
     */
    private static function is_free_format(array $raw): bool
    {
        if (array_key_exists('skin', $raw)) {
            return false;
        }
        if (array_key_exists('accordion_skin', $raw)) {
            return true;
        }
        foreach ($raw as $value) {
            if ('on' === $value) {
                return true;
            }
        }
        return false;
    }

    /**
     * Legacy switch values → bool: "1"/"on"/"yes"/"true" are on; "", "0",
     * "off", "no", "false" and empty arrays are off. A plain (bool) cast
     * would turn "off"/"false" into true.
     */
    private static function to_bool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return 0 != $value; // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
        }
        if (is_string($value)) {
            $value = strtolower(trim($value));
            if (is_numeric($value)) {
                return 0 != (float) $value; // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
            }
            return in_array($value, ['on', 'yes', 'true'], true);
        }
        return ! empty($value);
    }

    /**
     * Map WordPress post statuses to the custom table's status values.
     */
    private static function map_status(string $post_status): string
    {
        $map = [
            'publish' => 'publish',
            'draft'   => 'draft',
            'trash'   => 'trash',
            'pending' => 'draft',
            'private' => 'draft',
            'future'  => 'draft',
        ];

        return $map[$post_status] ?? 'draft';
    }
}
