<?php
/**
 * The block editor draws an article like the site does: the same stylesheets, in the same order, and the same wrapper
 * classes around the text. Covers posts (all three article templates), pages that use the guide template and every post or
 * page built of landing blocks (city, company, box and cleaning pages); other pages keep the general editor styles (inc/Theme.php).
 *
 *  - styles: block_editor_settings_all replaces the approximate assets/css/editor.css with the front-end files. They load
 *    into the editor's canvas frame only; the guide's wrapper .mh-guide is renamed to the canvas's block list.
 *  - classes: assets/js/editor-canvas.js adds the article's wrapper classes to the canvas.
 *  - scripts: the calculators run in the canvas too, so their previews show the same numbers.
 *
 * @package Muuttohaukat
 */
namespace Muuttohaukat;

if (!defined('ABSPATH')) {
  exit;
}

/** 'guide' (guide template), 'blocks' (blocks template), 'article' (default text article), 'landing' (page or custom post type built of landing blocks) or '' (not handled). */
function editor_canvas_kind($post): string {
  if (!$post instanceof \WP_Post) {
    return '';
  }
  if (get_page_template_slug($post) === GUIDE_TEMPLATE) {
    return 'guide';
  }
  if ($post->post_type !== 'post') {
    return post_has_landing_blocks($post) ? 'landing' : '';
  }

  return article_uses_blocks($post) ? 'blocks' : 'article';
}

add_filter('block_editor_settings_all', function ($settings, $context) {
  $post = $context->post ?? null;
  $kind = editor_canvas_kind($post);
  if ($kind === '') {
    return $settings;
  }

  $files = ['00-tokens.css', 'client.css', 'tailwind.css', '02-base.css', 'content.css', 'painike.css'];
  if (post_has_landing_blocks($post)) {
    $files[] = 'landing.css';
  }
  if ($kind === 'landing') {
    // The stylesheets the front end loads on every page for the shortcodes (Shortcodes.php).
    $files[] = 'paikkakunnat.css';
    $files[] = 'muuttopaivat.css';
  }
  $files[] = '03-button-chevron.css';
  $files[] = 'article.css';
  if ($kind === 'guide') {
    $files[] = 'guide.css';
  }
  $files[] = 'editor-canvas.css';

  $styles = array_values(array_filter((array) ($settings['styles'] ?? []), function ($style) {
    return !preg_match('#/assets/css/editor\.css(\?|$)#', (string) ($style['baseURL'] ?? ''));
  }));
  foreach ($files as $file) {
    $path = get_template_directory() . '/assets/css/' . $file;
    if (!is_readable($path)) {
      continue;
    }
    $css = (string) file_get_contents($path);
    if ($file === 'guide.css') {
      // .mh-guide (the template's <main>) is the block list in the canvas: one class for one class, so the same rules win.
      $css = preg_replace('#\.mh-guide(?![\w-])#', '.is-root-container', $css);
    }
    $styles[] = ['css' => $css, 'baseURL' => get_template_directory_uri() . '/assets/css/' . $file, '__unstableType' => 'theme', 'isGlobalStyles' => false];
  }
  $settings['styles'] = $styles;

  return $settings;
}, 20, 2);

/** The post edited on this admin screen, if the editor canvas is drawn like the site for it. */
function editor_canvas_screen_kind(): string {
  $screen = function_exists('get_current_screen') ? get_current_screen() : null;
  if (!$screen || !$screen->is_block_editor() || $screen->base !== 'post') {
    return '';
  }

  return editor_canvas_kind(get_post());
}

add_action('enqueue_block_editor_assets', function () {
  $kind = editor_canvas_screen_kind();
  if ($kind === '') {
    return;
  }
  guide_enqueue_script('muuttohaukat-editor-canvas', 'editor-canvas.js');
  wp_localize_script('muuttohaukat-editor-canvas', 'mhCanvas', [
    'body' => $kind === 'guide' ? ['mh-canvas', 'mh-canvas--guide']
      : ($kind === 'landing' ? ['mh-canvas', 'mh-canvas--landing'] : ['mh-canvas', 'mh-canvas--article', 'mh-article', $kind === 'blocks' ? 'mh-article--blocks' : 'mh-article--text']),
    // On the site a landing page's <main> carries .mh-landing: the canvas's block list takes its place.
    'root' => $kind === 'article' ? ['mh-gutenberg', 'prose', 'prose-lg', 'mh-article__prose'] : ($kind === 'blocks' ? ['mh-gutenberg'] : ($kind === 'landing' ? ['mh-landing'] : [])),
  ]);
});

/** Inside the canvas: the calculators of the guide articles, so their previews work like on the site. */
add_action('enqueue_block_assets', function () {
  if (!is_admin() || editor_canvas_screen_kind() !== 'guide') {
    return;
  }
  guide_enqueue_script('muuttohaukat-box-estimator', 'box-estimator.js');
  guide_enqueue_script('muuttohaukat-move-notice', 'move-notice.js');
  wp_add_inline_script('muuttohaukat-box-estimator', 'window.mhEditorPreview = true;', 'before');
  wp_add_inline_script('muuttohaukat-move-notice', 'window.mhEditorPreview = true;', 'before');
});
