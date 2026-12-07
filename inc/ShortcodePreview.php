<?php
/**
 * The block editor draws a Shortcode block as the site does, not as the bracket text.
 *
 * The saved content is not touched: the block stays core/shortcode, so the front end gives exactly what it gave before. Only the
 * block's editor view changes (assets/js/shortcode-preview.js): the shortcode is run by the server here and the result is drawn
 * in the editor canvas, with the stylesheets the shortcode itself enqueues.
 *
 * Route: POST /wp-json/muuttohaukat/v1/shortcode-preview {code, post_id}. Needs the right to edit the post. The shortcode runs the
 * way the front end runs it, with the edited post as the current post and the post's own language (Polylang).
 *
 * @package Muuttohaukat
 */
namespace Muuttohaukat;

if (!defined('ABSPATH')) {
  exit;
}

/**
 * Shortcodes the preview does not run: a form that is displayed counts a view (Gravity Forms) or sets up a submission, so opening
 * the editor must not display one. The block shows a note instead.
 */
function shortcode_preview_skipped(string $code): bool {
  return (bool) preg_match('/\[\s*(gravityforms?|libreform|acfe_form|acf_form)[\s\]\/]/i', $code);
}

/**
 * Run a shortcode for the preview.
 *
 * @return array{html: string, styles: string, skipped?: bool}
 */
function shortcode_preview_run(string $code, int $post_id): array {
  global $wp_query, $post;

  if (shortcode_preview_skipped($code)) {
    return ['html' => '', 'styles' => '', 'skipped' => true];
  }

  $saved_query  = $wp_query;
  $saved_post   = $post;
  $target       = $post_id > 0 ? get_post($post_id) : null;
  $switched     = false;
  $saved_lang   = null;
  $lang_changed = false;
  $lang_slug    = '';

  try {
    if ($target instanceof \WP_Post) {
      // The edited post is the current post: shortcodes that read the queried object or the post meta get what the front end gives.
      $query = new \WP_Query();
      $query->init();
      $query->posts            = [$target];
      $query->post             = $target;
      $query->post_count       = 1;
      $query->found_posts      = 1;
      $query->queried_object   = $target;
      $query->queried_object_id = $target->ID;
      $query->is_404           = false;
      $query->is_home          = false;
      $query->is_singular      = true;
      $query->is_page          = $target->post_type === 'page';
      $query->is_single        = $target->post_type !== 'page';
      $wp_query = $query;
      $post     = $target;
      setup_postdata($target);

      // The post's own language, so the interface strings in the output are in that language.
      if (function_exists('pll_get_post_language') && function_exists('PLL') && PLL() && isset(PLL()->model)) {
        $slug = pll_get_post_language($target->ID);
        $lang = $slug ? PLL()->model->get_language($slug) : null;
        if ($lang) {
          $lang_slug    = (string) $slug;
          $saved_lang   = property_exists(PLL(), 'curlang') ? PLL()->curlang : null;
          PLL()->curlang = $lang;
          $lang_changed = true;
          if (!empty($lang->locale)) {
            $switched = switch_to_locale($lang->locale);
          }
        }
      }
    }

    $styles = wp_styles();
    $before = is_array($styles->queue) ? $styles->queue : [];

    ob_start();
    $out  = do_shortcode($code);
    $echo = (string) ob_get_clean();
    $html = $echo . $out;
    // On English and Swedish pages the site translates the texts that come from PHP templates when it sends the page (the
    // kansleri-i18n-ui mu-plugin); the preview gets the same translation.
    if (($lang_slug === 'en' || $lang_slug === 'sv') && function_exists('mh_i18n_ui_translate_html')) {
      $html = (string) mh_i18n_ui_translate_html($html, $lang_slug);
    }
    // The preview shows the markup only; scripts are not run in the editor.
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);

    $new = array_values(array_diff(is_array($styles->queue) ? $styles->queue : [], $before));
    $css = '';
    if ($new) {
      ob_start();
      $styles->do_items($new);
      $css = (string) ob_get_clean();
    }

    return ['html' => $html, 'styles' => $css];
  } finally {
    if ($switched) {
      restore_previous_locale();
    }
    if ($lang_changed && function_exists('PLL') && PLL()) {
      PLL()->curlang = $saved_lang;
    }
    $wp_query = $saved_query;
    $post     = $saved_post;
    if ($saved_post instanceof \WP_Post) {
      setup_postdata($saved_post);
    } else {
      wp_reset_postdata();
    }
  }
}

add_action('rest_api_init', function () {
  register_rest_route('muuttohaukat/v1', '/shortcode-preview', [
    'methods'             => 'POST',
    'permission_callback' => function (\WP_REST_Request $request) {
      $id = (int) $request->get_param('post_id');

      return $id > 0 ? current_user_can('edit_post', $id) : current_user_can('edit_posts');
    },
    'args'                => [
      'code'    => ['required' => true, 'type' => 'string'],
      'post_id' => ['type' => 'integer', 'default' => 0],
    ],
    'callback'            => function (\WP_REST_Request $request) {
      $code = trim((string) $request->get_param('code'));
      if ($code === '' || strlen($code) > 2000 || strpos($code, '[') === false) {
        return new \WP_Error('mh_preview_code', 'Not a shortcode.', ['status' => 400]);
      }
      try {
        return rest_ensure_response(shortcode_preview_run($code, (int) $request->get_param('post_id')));
      } catch (\Throwable $e) {
        return new \WP_Error('mh_preview_failed', 'The shortcode could not be run.', ['status' => 500]);
      }
    },
  ]);
});

add_action('enqueue_block_editor_assets', function () {
  $file = '/assets/js/shortcode-preview.js';
  $path = get_template_directory() . $file;
  wp_enqueue_script(
    'muuttohaukat-shortcode-preview',
    get_template_directory_uri() . $file,
    ['wp-hooks', 'wp-element', 'wp-block-editor', 'wp-api-fetch', 'wp-data'],
    file_exists($path) ? (string) filemtime($path) : null,
    true
  );
});
