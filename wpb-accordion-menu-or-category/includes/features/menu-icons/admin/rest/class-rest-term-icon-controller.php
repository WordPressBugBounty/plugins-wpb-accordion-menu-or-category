<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Saves an edited (recolored/resized) SVG produced by the term icon editor
 * as a brand-new media library attachment, so the original upload is left
 * untouched and re-editing later always starts from the original colors.
 */
class WPBean_ME_REST_Term_Icon_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'term-icon';

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/svg', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'save_svg'),
            'permission_callback' => array($this, 'permissions_check'),
            'args'                => array(
                'svg'      => array(
                    'required' => true,
                    'type'     => 'string',
                ),
                'filename' => array(
                    'required' => false,
                    'type'     => 'string',
                ),
            ),
        ));
    }

    public function permissions_check()
    {
        return current_user_can('upload_files');
    }

    public function save_svg(WP_REST_Request $request)
    {
        // Editing (recolor/resize) an SVG icon is Pro-only; free users can
        // still upload and use an SVG icon as is.
        if (! wpbean_me_is_pro()) {
            return new WP_Error('wpbean_me_pro_only', __('Editing SVG icons is available in the Pro version.', 'wpb-accordion-menu-or-category'), array('status' => 403));
        }

        $svg      = (string) $request->get_param('svg');
        $filename = sanitize_file_name((string) $request->get_param('filename'));

        if ($filename === '') {
            $filename = 'icon.svg';
        }

        if (! preg_match('/\.svg$/i', $filename)) {
            $filename .= '.svg';
        }

        $clean_svg = WPBean_ME_Svg_Sanitizer::sanitize($svg);

        if (is_wp_error($clean_svg)) {
            return new WP_Error($clean_svg->get_error_code(), $clean_svg->get_error_message(), array('status' => 400));
        }

        if (strlen($clean_svg) > 5 * MB_IN_BYTES) {
            return new WP_Error('wpbean_me_svg_too_large', __('The edited SVG is too large to save.', 'wpb-accordion-menu-or-category'), array('status' => 400));
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $upload = wp_upload_bits($filename, null, $clean_svg);

        if (! empty($upload['error'])) {
            return new WP_Error('wpbean_me_svg_upload_failed', $upload['error'], array('status' => 500));
        }

        $attachment_id = wp_insert_attachment(array(
            'post_mime_type' => 'image/svg+xml',
            'post_title'     => sanitize_text_field(pathinfo($filename, PATHINFO_FILENAME)),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ), $upload['file']);

        if (! $attachment_id || is_wp_error($attachment_id)) {
            return new WP_Error('wpbean_me_svg_attachment_failed', __('Could not save the edited icon to the media library.', 'wpb-accordion-menu-or-category'), array('status' => 500));
        }

        // Core doesn't generate real metadata/sizes for SVGs; this just
        // records the attached file path so the media library recognizes it.
        wp_update_attachment_metadata($attachment_id, array());

        return rest_ensure_response(array(
            'id'  => $attachment_id,
            'url' => wp_get_attachment_url($attachment_id),
        ));
    }
}
