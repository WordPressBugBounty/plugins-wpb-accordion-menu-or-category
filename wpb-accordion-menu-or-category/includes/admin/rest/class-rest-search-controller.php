<?php
defined('ABSPATH') || exit;

/**
 * Cross-feature typeahead search endpoint, powering the admin editor's
 * AsyncSelect component (search-as-you-type pickers for posts, terms, etc.).
 * Lives outside features/ because AsyncSelect is shared across admin screens.
 */
class WPBean_ME_REST_Search_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'search';

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'search_items'],
            'permission_callback' => [$this, 'permissions_check'],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    public function search_items(WP_REST_Request $request)
    {
        $type         = sanitize_key($request->get_param('type') ?: 'post');
        $subtype      = sanitize_key($request->get_param('subtype') ?: '');
        $search       = sanitize_text_field($request->get_param('search') ?: '');
        $include      = $this->parse_ids($request->get_param('include'));
        $exclude      = $this->parse_ids($request->get_param('exclude'));
        $has_children = rest_sanitize_boolean($request->get_param('has_children'));
        $offset       = max(0, absint($request->get_param('offset')));
        $per_page     = $request->get_param('per_page') ? min(50, max(1, absint($request->get_param('per_page')))) : 20;

        if ($type === 'term') {
            return rest_ensure_response($this->search_terms($subtype, $search, $include, $exclude, $has_children, $offset, $per_page));
        }

        if ($type === 'user') {
            return rest_ensure_response($this->search_users($search, $include, $exclude, $offset, $per_page));
        }

        return rest_ensure_response($this->search_posts($subtype, $search, $include, $exclude, $has_children, $offset, $per_page));
    }

    /**
     * @param string $search  Search term (empty returns a default alphabetical page).
     * @param array  $include If non-empty, resolves labels for these exact user IDs
     *                        (used to hydrate already-selected pills) instead of searching.
     * @param array  $exclude User IDs to omit from search results.
     */
    private function search_users(string $search, array $include, array $exclude, int $offset = 0, int $per_page = 20): array
    {
        $args = [
            'number'  => $per_page,
            'offset'  => $offset,
            'orderby' => 'display_name',
            'order'   => 'ASC',
        ];

        if (! empty($include)) {
            // Hydrating known IDs (e.g. already-selected pills) — return all of
            // them, not just one page's worth.
            $args['include'] = $include;
            $args['number']  = count($include);
            unset($args['offset']);
        } elseif (! empty($search)) {
            $args['search']         = '*' . $search . '*';
            $args['search_columns'] = ['user_login', 'user_email', 'display_name'];
        }

        if (! empty($exclude)) {
            $args['exclude'] = $exclude;
        }

        $users = get_users($args);

        $out = [];
        foreach ($users as $user) {
            $out[] = ['value' => $user->ID, 'label' => self::decode_label($user->display_name ?: $user->user_login)];
        }
        return $out;
    }

    private function parse_ids($raw): array
    {
        if (empty($raw)) {
            return [];
        }
        $parts = is_array($raw) ? $raw : explode(',', (string) $raw);
        return array_values(array_filter(array_map('absint', $parts)));
    }

    /**
     * @param string $post_type Post type slug to search within.
     * @param string $search    Search term (empty returns a default alphabetical page).
     * @param array  $include   If non-empty, resolves labels for these exact IDs
     *                          (used to hydrate already-selected pills) instead of searching.
     * @param array  $exclude   IDs to omit from search results (already-selected items).
     * @param bool   $has_children Restrict results to posts that have at least one published child.
     * @param int    $offset    Number of matching posts to skip (pagination).
     * @param int    $per_page  Max posts to return.
     */
    private function search_posts(string $post_type, string $search, array $include, array $exclude, bool $has_children = false, int $offset = 0, int $per_page = 20): array
    {
        if (! empty($include)) {
            $posts = get_posts([
                'post_type'      => 'any',
                'post__in'       => $include,
                'posts_per_page' => count($include),
                'orderby'        => 'post__in',
                'post_status'    => 'any',
            ]);

            $by_id = [];
            foreach ($posts as $p) {
                $by_id[$p->ID] = $p;
            }

            $out = [];
            foreach ($include as $id) {
                if (isset($by_id[$id])) {
                    $out[] = ['value' => $id, 'label' => self::decode_label($by_id[$id]->post_title) ?: '(no title)'];
                }
            }
            return $out;
        }

        $args = [
            'post_type'      => $post_type ?: 'post',
            's'              => $search,
            'posts_per_page' => $per_page,
            'offset'         => $offset,
            'post_status'    => 'publish',
            'orderby'        => $search ? 'relevance' : 'title',
            'order'          => 'ASC',
        ];

        if (! empty($exclude)) {
            $args['post__not_in'] = $exclude;
        }

        if ($has_children) {
            $parent_ids = $this->get_post_ids_with_children($post_type ?: 'post');
            if (empty($parent_ids)) {
                return [];
            }
            $args['post__in'] = $parent_ids;
        }

        $posts = get_posts($args);

        $out = [];
        foreach ($posts as $p) {
            $out[] = ['value' => $p->ID, 'label' => self::decode_label($p->post_title) ?: '(no title)'];
        }
        return $out;
    }

    /**
     * IDs of published posts of $post_type that have at least one published child.
     */
    private function get_post_ids_with_children(string $post_type): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-only search lookup, no core API for this.
        $parent_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_parent > 0",
            $post_type,
            'publish'
        ));

        return array_map('absint', $parent_ids);
    }

    /**
     * @param string $taxonomy Taxonomy slug to search within.
     * @param string $search   Search term (empty returns a default alphabetical page).
     * @param array  $include  If non-empty, resolves labels for these exact term IDs.
     * @param array  $exclude  Term IDs to omit from search results.
     * @param bool   $has_children Restrict results to terms that have at least one child term.
     * @param int    $offset    Number of matching terms to skip (pagination).
     * @param int    $per_page  Max terms to return.
     */
    private function search_terms(string $taxonomy, string $search, array $include, array $exclude, bool $has_children = false, int $offset = 0, int $per_page = 20): array
    {
        $taxonomy = $taxonomy ?: 'category';

        if (! empty($include)) {
            $terms = get_terms([
                'taxonomy'   => $taxonomy,
                'include'    => $include,
                'hide_empty' => false,
            ]);

            if (is_wp_error($terms)) {
                return [];
            }

            $by_id = [];
            foreach ($terms as $t) {
                $by_id[$t->term_id] = $t;
            }

            $out = [];
            foreach ($include as $id) {
                if (isset($by_id[$id])) {
                    $out[] = ['value' => $id, 'label' => self::decode_label($by_id[$id]->name)];
                }
            }
            return $out;
        }

        $args = [
            'taxonomy'   => $taxonomy,
            'search'     => $search,
            'number'     => $per_page,
            'offset'     => $offset,
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        ];

        if (! empty($exclude)) {
            $args['exclude'] = $exclude;
        }

        if ($has_children) {
            $parent_ids = $this->get_term_ids_with_children($taxonomy);
            if (empty($parent_ids)) {
                return [];
            }
            $args['include'] = $parent_ids;
        }

        $terms = get_terms($args);

        if (is_wp_error($terms)) {
            return [];
        }

        $out = [];
        foreach ($terms as $t) {
            $out[] = ['value' => $t->term_id, 'label' => self::decode_label($t->name)];
        }
        return $out;
    }

    /**
     * IDs of terms in $taxonomy that have at least one child term.
     */
    private function get_term_ids_with_children(string $taxonomy): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-only search lookup, no core API for this.
        $parent_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT parent FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND parent > 0",
            $taxonomy
        ));

        return array_map('absint', $parent_ids);
    }

    /**
     * WordPress stores term names (and sometimes titles) HTML-encoded, e.g.
     * "Bags &amp; Accessories". React renders labels as plain text, so decode
     * them here or the raw entity shows up in the picker.
     */
    private static function decode_label($label)
    {
        return html_entity_decode((string) $label, ENT_QUOTES | ENT_HTML5, get_bloginfo('charset') ?: 'UTF-8');
    }
}
