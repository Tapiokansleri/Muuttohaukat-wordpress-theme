<?php
/**
 * Guide articles as ordinary Gutenberg blocks, so the editor shows the article as the site does.
 *
 * Layout (all core blocks, styled by assets/css/guide.css both on the site and in the editor):
 *   Group <header> .mh-guide-hero     > Group .mh-guide-wrap.mh-guide-hero__grid > Group .mh-guide-hero__text
 *     (crumbs paragraph, Post title, standfirst paragraph, facts block, Painikkeet .mh-guide-actions) + Image .mh-guide-hero__media
 *   Group <section> .mh-guide-sec     > Group .mh-guide-wrap.mh-guide-sec__grid > Group __head (H2, .is-lead) + Group __body
 *     background: block style "Opas: keltainen / valkoinen tausta"; full-width body: extra class mh-guide-sec--wide
 *   Group <section> .mh-guide-sec.mh-guide-cta, Group <section> .mh-guide-sec.mh-guide-related
 *   Components: .mh-cards (Groups), .mh-panel (List, items with class "mh-ico mh-ico-<name>"), .mh-steps (Groups .mh-step),
 *   .mh-faq (Details blocks), Table with class mh-stack, and the blocks below for the things that are made by code.
 *
 * template-guide.php draws this layout as it is; an article still in the old format (H2 sections + post meta) is drawn
 * by the template as before. inc/GuideConvert.php turns the old format into these blocks.
 *
 * @package Muuttohaukat
 */
namespace Muuttohaukat;

if (!defined('ABSPATH')) {
  exit;
}

/** Is the article built with the block layout? */
function guide_is_block_layout(\WP_Post $post): bool {
  return strpos($post->post_content, 'mh-guide-hero__grid') !== false;
}

/** The block layout as HTML (the same steps as the_content for block content, without filters that add things to articles). */
function guide_blocks_html(\WP_Post $post): string {
  $html = do_blocks($post->post_content);
  $html = do_shortcode(shortcode_unautop($html));

  return wp_filter_content_tags($html, 'the_content');
}

/** The sections' visible text without their H2 headings: what the reading time is counted from. */
function guide_blocks_reading_html(\WP_Post $post): string {
  $html = '';
  foreach (parse_blocks($post->post_content) as $block) {
    $classes = preg_split('/\s+/', (string) ($block['attrs']['className'] ?? ''));
    if (($block['blockName'] ?? '') === 'core/group' && in_array('mh-guide-sec', $classes, true)
      && !array_intersect($classes, ['mh-guide-cta', 'mh-guide-related'])) {
      $html .= render_block($block) . ' ';
    }
  }

  return (string) preg_replace('#<h2\b.*?</h2>#s', ' ', do_shortcode($html));
}

/** The hero facts (reading time, update date; meta _mh_guide_facts can replace them). */
function guide_facts_block_html($attributes = [], $content = '', $block = null): string {
  $post = get_post($block->context['postId'] ?? null);
  if (!$post instanceof \WP_Post) {
    return '';
  }
  $items = '';
  foreach (guide_facts($post, guide_blocks_reading_html($post)) as $fact) {
    $items .= '<li>' . guide_icon((string) ($fact['icon'] ?? 'check')) . '<strong>' . esc_html((string) ($fact['value'] ?? ''))
      . '</strong><span>' . esc_html((string) ($fact['label'] ?? '')) . '</span></li>';
  }

  return $items === '' ? '' : '<ul class="mh-guide-facts">' . $items . '</ul>';
}

/** The move-notice date calculator: the days are counted by assets/js/move-notice.js. */
function guide_move_notice_html(): string {
  guide_enqueue_script('muuttohaukat-move-notice', 'move-notice.js');
  $row = fn(string $label, string $id) => '<div class="mh-result__row"><span>' . $label . '</span><span class="mh-result__value" id="' . $id . '">–</span></div>';

  return '<div class="mh-tool" id="mi-laskuri">'
    . '<div class="mh-field" style="max-width:22rem"><label for="mi-paiva">Muuttopäiväsi</label><input type="date" id="mi-paiva"></div>'
    . '<div class="mh-result" aria-live="polite">'
    . $row('Ilmoituksen voi tehdä aikaisintaan', 'mi-alku')
    . $row('Ilmoitus on tehtävä viimeistään', 'mi-loppu')
    . '<div class="mh-result__row"><strong id="mi-tila">Valitse muuttopäivä, niin näet päivät.</strong></div>'
    . '</div></div>';
}

function guide_enqueue_script(string $handle, string $file): void {
  $path = get_stylesheet_directory() . '/assets/js/' . $file;
  wp_enqueue_script($handle, get_stylesheet_directory_uri() . '/assets/js/' . $file, [], file_exists($path) ? (string) filemtime($path) : null, true);
}

add_action('init', function () {
  $file = '/assets/js/guide-blocks.js';
  $path = get_template_directory() . $file;
  wp_register_script('muuttohaukat-guide-blocks', get_template_directory_uri() . $file, ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render'], file_exists($path) ? (string) filemtime($path) : null, true);

  $blocks = [
    'muuttohaukat/guide-facts'            => ['title' => 'Opas: lukuaika ja päivitys', 'icon' => 'clock', 'uses_context' => ['postId'], 'render_callback' => __NAMESPACE__ . '\\guide_facts_block_html'],
    'muuttohaukat/box-estimator'          => ['title' => 'Muuttolaatikkolaskuri', 'icon' => 'calculator', 'render_callback' => fn() => do_shortcode('[laatikkoarvio]')],
    'muuttohaukat/move-notice-calculator' => ['title' => 'Muuttoilmoituksen päivälaskuri', 'icon' => 'calendar-alt', 'render_callback' => fn() => guide_move_notice_html()],
  ];
  foreach ($blocks as $name => $args) {
    register_block_type($name, $args + [
      'api_version'           => 3,
      'category'              => 'muuttohaukat',
      'supports'              => ['html' => false, 'customClassName' => true],
      'editor_script_handles' => ['muuttohaukat-guide-blocks'],
    ]);
  }

  register_block_style('core/group', ['name' => 'mh-bg-yellow', 'label' => 'Opas: keltainen tausta']);
  register_block_style('core/group', ['name' => 'mh-bg-white', 'label' => 'Opas: valkoinen tausta']);
}, 20);

/** Tables that turn into cards on phones (class mh-stack): each cell gets its column's name. */
add_filter('render_block_core/table', function ($html, $block) {
  if (strpos((string) ($block['attrs']['className'] ?? ''), 'mh-stack') === false || !preg_match('#<thead>.*?</thead>#s', $html, $head)) {
    return $html;
  }
  preg_match_all('#<th\b[^>]*>(.*?)</th>#s', $head[0], $m);
  $labels = array_map(fn($cell) => trim(wp_strip_all_tags($cell)), $m[1]);

  return preg_replace_callback('#<tbody>.*?</tbody>#s', function ($body) use ($labels) {
    return preg_replace_callback('#<tr>(.*?)</tr>#s', function ($row) use ($labels) {
      $i = 0;

      return '<tr>' . preg_replace_callback('#<td(?=[\s>])#', function () use (&$i, $labels) {
        return '<td data-label="' . esc_attr($labels[$i++] ?? '') . '"';
      }, $row[1]) . '</tr>';
    }, $body[0]);
  }, $html);
}, 10, 2);

/** The guide's photos: the width they are shown at (so phones load a small file), and one link per card for keyboards. */
add_filter('render_block_core/image', function ($html, $block) {
  $classes = preg_split('/\s+/', (string) ($block['attrs']['className'] ?? ''));
  $sizes   = [
    'mh-guide-hero__media' => '(max-width: 1023px) 92vw, 600px',
    'mh-guide-cta__media'  => '(max-width: 1023px) 92vw, 540px',
    'mh-card__media'       => '(max-width: 640px) 92vw, (max-width: 1100px) 45vw, 380px',
    'mh-guide-card__media' => '(max-width: 640px) 100vw, (max-width: 1100px) 50vw, 400px',
  ];
  foreach ($sizes as $class => $value) {
    if (in_array($class, $classes, true)) {
      $html = preg_replace('#<img(?![^>]*\ssizes=)\s#', '<img sizes="' . esc_attr($value) . '" ', $html, 1);
    }
  }
  if (in_array('mh-guide-card__media', $classes, true)) {
    $html = preg_replace('#<a\s#', '<a tabindex="-1" aria-hidden="true" ', $html, 1);
  }

  return $html;
}, 10, 2);
