<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Cross-feature admin notices: a Pro-upgrade discount nudge and a WordPress.org
 * review request. Both are timed off the `wpbean_me_installed` timestamp that
 * WPBean_ME_Plugin::activate() sets on activation.
 */
class WPBean_ME_Admin_Notices
{
    /**
     * Flip to true locally to always show both notices — bypasses the
     * pro-version check, the dismissed/"already reviewed"/snooze options, and
     * the day-count gates, so they render on every admin page load regardless
     * of site or plugin state. Always false in a shipped build.
     */
    const DEBUG_MODE = false;

    const DISCOUNT_DISMISSED_OPTION = 'wpbean_me_discount_notice_dismissed';
    const REVIEW_DONE_OPTION        = 'wpbean_me_review_notice_done';
    const REVIEW_SNOOZED_OPTION     = 'wpbean_me_review_notice_snoozed_until';

    const DISCOUNT_DELAY = WEEK_IN_SECONDS;
    const REVIEW_DELAY   = 30 * DAY_IN_SECONDS;

    const NONCE_ACTION = 'wpbean_me_notice_dismiss';

    public static function init()
    {
        add_action('admin_notices', [__CLASS__, 'render_discount_notice']);
        add_action('admin_notices', [__CLASS__, 'render_review_notice']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_ajax_wpbean_me_dismiss_discount_notice', [__CLASS__, 'ajax_dismiss_discount']);
        add_action('wp_ajax_wpbean_me_review_notice_action', [__CLASS__, 'ajax_review_notice_action']);
    }

    // ── Timing helpers ──────────────────────────────────────────────────────

    private static function seconds_since_install(): int
    {
        $installed = (int) get_option('wpbean_me_installed');
        return time() - ($installed ?: time());
    }

    // ── Discount notice ─────────────────────────────────────────────────────

    private static function should_show_discount_notice(): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }

        // Debug mode previews every notice as-is, bypassing the pro-version,
        // dismissed, and day-count gates below — see the constant's docblock.
        if (self::DEBUG_MODE) {
            return true;
        }

        if (wpbean_me_is_pro() || get_option(self::DISCOUNT_DISMISSED_OPTION)) {
            return false;
        }

        return self::seconds_since_install() >= self::DISCOUNT_DELAY;
    }

    public static function render_discount_notice()
    {
        if (! self::should_show_discount_notice()) {
            return;
        }

        $code = defined('WPBean_ME_DISCOUNT_CODE') ? WPBean_ME_DISCOUNT_CODE : '';
        $upgrade_url = add_query_arg(
            ['coupon' => $code],
            'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=discount10&utm_medium=admin-notice&utm_source=FreeVersion'
        );
        ?>
        <div class="notice notice-info is-dismissible wpbean-me-notice wpbean-me-discount-notice" data-notice="discount">
            <div class="wpbean-me-notice__body">
                <p class="wpbean-me-notice__title"><?php esc_html_e('Unlock the full power of WPBean Menu Extender', 'wpb-accordion-menu-or-category'); ?></p>
                <p><?php esc_html_e('Upgrade to Pro for more options, features, and customization on top of every free feature you already use — plus a 10% discount, just for you.', 'wpb-accordion-menu-or-category'); ?></p>
                <p class="wpbean-me-notice__coupon">
                    <?php esc_html_e('Use code', 'wpb-accordion-menu-or-category'); ?>
                    <code><?php echo esc_html($code); ?></code>
                    <?php esc_html_e('at checkout.', 'wpb-accordion-menu-or-category'); ?>
                </p>
                <p class="wpbean-me-notice__actions">
                    <a href="<?php echo esc_url($upgrade_url); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('Upgrade to Pro & Save 10%', 'wpb-accordion-menu-or-category'); ?>
                    </a>
                </p>
            </div>
        </div>
        <?php
    }

    public static function ajax_dismiss_discount()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }

        update_option(self::DISCOUNT_DISMISSED_OPTION, 1);
        wp_send_json_success();
    }

    // ── WordPress.org review notice ─────────────────────────────────────────

    private static function should_show_review_notice(): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }

        if (self::DEBUG_MODE) {
            return true;
        }

        if (get_option(self::REVIEW_DONE_OPTION)) {
            return false;
        }

        if (self::seconds_since_install() < self::REVIEW_DELAY) {
            return false;
        }

        $snoozed_until = (int) get_option(self::REVIEW_SNOOZED_OPTION);

        return ! $snoozed_until || time() >= $snoozed_until;
    }

    public static function render_review_notice()
    {
        if (! self::should_show_review_notice()) {
            return;
        }

        $review_url = 'https://wordpress.org/support/plugin/wpb-menu-extender/reviews/?rate=5#new-post';
        ?>
        <div class="notice notice-success is-dismissible wpbean-me-notice wpbean-me-review-notice" data-notice="review">
            <div class="wpbean-me-notice__body">
                <p class="wpbean-me-notice__title"><?php esc_html_e('Enjoying WPBean Menu Extender?', 'wpb-accordion-menu-or-category'); ?></p>
                <p><?php esc_html_e('A quick rating helps other users find this plugin. Would you mind leaving us a review on WordPress.org?', 'wpb-accordion-menu-or-category'); ?></p>
                <p class="wpbean-me-notice__actions">
                    <a href="<?php echo esc_url($review_url); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('★ Sure, I\'d love to!', 'wpb-accordion-menu-or-category'); ?>
                    </a>
                    <a href="#" class="button" data-wpbean-me-review-action="done">
                        <?php esc_html_e('I already did it', 'wpb-accordion-menu-or-category'); ?>
                    </a>
                    <a href="#" class="wpbean-me-notice__link" data-wpbean-me-review-action="later">
                        <?php esc_html_e('Maybe later', 'wpb-accordion-menu-or-category'); ?>
                    </a>
                </p>
            </div>
        </div>
        <?php
    }

    public static function ajax_review_notice_action()
    {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(null, 403);
        }

        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : '';

        if ('done' === $type) {
            update_option(self::REVIEW_DONE_OPTION, 1);
        } else {
            // Covers both the explicit "Maybe later" link and the notice's own
            // dismiss (×) button — either one just snoozes for another cycle.
            update_option(self::REVIEW_SNOOZED_OPTION, time() + self::REVIEW_DELAY);
        }

        wp_send_json_success();
    }

    // ── Shared assets ────────────────────────────────────────────────────────

    public static function enqueue_assets()
    {
        if (self::should_show_discount_notice() || self::should_show_review_notice()) {
            self::enqueue_notice_assets();
        }
    }

    /**
     * Registers the shared `.wpbean-me-notice` styles + dismiss-AJAX script.
     * Public so other feature-level admin notices (e.g. Conditional Menus'
     * nav-menus.php Pro upsell) can reuse the same look and dismiss plumbing
     * instead of duplicating the CSS/JS.
     */
    public static function enqueue_notice_assets()
    {
        $css_path = WPBean_ME_PATH . '/includes/admin/assets/css/admin-notices.css';
        $js_path  = WPBean_ME_PATH . '/includes/admin/assets/js/admin-notices.js';

        wp_enqueue_style(
            'wpbean-me-admin-notices',
            WPBean_ME_URL . '/includes/admin/assets/css/admin-notices.css',
            [],
            file_exists($css_path) ? filemtime($css_path) : WPBean_ME_VERSION
        );

        wp_enqueue_script(
            'wpbean-me-admin-notices',
            WPBean_ME_URL . '/includes/admin/assets/js/admin-notices.js',
            [],
            file_exists($js_path) ? filemtime($js_path) : WPBean_ME_VERSION,
            true
        );

        wp_localize_script('wpbean-me-admin-notices', 'WPBeanMENotices', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE_ACTION),
        ]);
    }
}
