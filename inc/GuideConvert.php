<?php
/**
 * Turns a guide article of the older format (H2 sections, html blocks, hero and closing parts in post meta) into the
 * block layout of inc/GuideBlocks.php. The text, links and photos stay as they were.
 *
 *   wp mh-guide-blocks <id>          shows the blocks
 *   wp mh-guide-blocks <id> --apply  writes them; the old content is kept in the post meta _mh_guide_content_before_blocks,
 *                                    and the "updated" date is not changed (only the format changes)
 *
 * It stops with an error at anything it does not know, so nothing is lost silently.
 *
 * @package Muuttohaukat
 */
namespace Muuttohaukat;

if (!defined('ABSPATH')) {
  exit;
}

/** The new content for the article, or an error naming what cannot be converted. */
function guide_to_blocks(\WP_Post $post) {
  if (guide_is_block_layout($post)) {
    return new \WP_Error('guide_blocks', 'Already in the block layout.');
  }
  if (guide_meta_json($post->ID, '_mh_guide_trust')) {
    return new \WP_Error('guide_blocks', 'The trust bar (_mh_guide_trust) is not converted.');
  }

  $sections = guide_source_sections($post);
  if (is_wp_error($sections)) {
    return $sections;
  }

  $out   = [guide_block_hero($post)];
  $color = 'white';
  foreach ($sections as $section) {
    $color = $color === 'yellow' ? 'white' : 'yellow';
    $head  = '';
    if ($section['title'] !== '') {
      $head .= "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . $section['title'] . "</h2>\n<!-- /wp:heading -->";
    }
    $head .= "\n\n" . implode("\n\n", $section['lead']);
    $classes = array_merge(['mh-guide-sec', 'is-style-mh-bg-' . $color], $section['classes']);
    if (in_array('sec-wide', $section['classes'], true)) {
      $classes[] = 'mh-guide-sec--wide';
    }
    $inner = guide_block_group('mh-guide-wrap mh-guide-sec__grid',
      guide_block_group('mh-guide-sec__head', trim($head))
      . "\n\n" . guide_block_group('mh-guide-sec__body', implode("\n\n", $section['body'])));
    $out[] = guide_block_group(implode(' ', $classes), $inner, 'section', $section['id']);
  }

  $color = $color === 'yellow' ? 'white' : 'yellow';
  $out[] = guide_block_cta($post, $color);
  $related = guide_block_related($post, $color === 'yellow' ? 'white' : 'yellow');
  if ($related !== '') {
    $out[] = $related;
  }

  return implode("\n\n", $out) . "\n";
}

/** The H2 sections of the old content, each block already converted. */
function guide_source_sections(\WP_Post $post) {
  $sections = [];
  $current  = null;
  $blank    = ['title' => '', 'id' => '', 'classes' => [], 'lead' => [], 'body' => []];

  foreach (parse_blocks($post->post_content) as $block) {
    if ($block['blockName'] === null) {
      if (trim((string) $block['innerHTML']) !== '') {
        return new \WP_Error('guide_blocks', 'Text outside blocks: ' . mb_substr(trim((string) $block['innerHTML']), 0, 80));
      }
      continue;
    }
    if ($block['blockName'] === 'core/heading' && (int) ($block['attrs']['level'] ?? 2) === 2) {
      if ($current !== null) {
        $sections[] = $current;
      }
      $title = preg_match('#<h2\b[^>]*>(.*)</h2>#s', (string) $block['innerHTML'], $m) ? trim($m[1]) : '';
      $id    = (string) ($block['attrs']['anchor'] ?? '');
      if ($id === '' && preg_match('#<h2\b[^>]*\bid="([^"]+)"#', (string) $block['innerHTML'], $a)) {
        $id = $a[1];
      }
      $current            = $blank;
      $current['title']   = $title;
      $current['id']      = $id !== '' ? $id : sanitize_title(wp_strip_all_tags($title));
      $current['classes'] = array_values(array_filter(preg_split('/\s+/', (string) ($block['attrs']['className'] ?? ''))));
      if (array_intersect($current['classes'], ['sec-toc'])) {
        return new \WP_Error('guide_blocks', 'The automatic table of contents (sec-toc) is not converted.');
      }
      continue;
    }
    $current ??= $blank;
    $converted = guide_convert_block($block);
    if (is_wp_error($converted)) {
      return $converted;
    }
    $is_panel = strpos($converted, 'mh-panel') !== false && strpos($converted, '<!-- wp:list ') === 0;
    $is_lead  = $block['blockName'] === 'core/paragraph' && strpos((string) ($block['attrs']['className'] ?? ''), 'is-lead') !== false;
    if (in_array('sec-panel', $current['classes'], true)) {
      $current[$is_panel ? 'body' : 'lead'][] = $converted;
    } elseif ($is_lead && !$current['body']) {
      $current['lead'][] = $converted;
    } else {
      $current['body'][] = $converted;
    }
  }
  if ($current !== null) {
    $sections[] = $current;
  }

  return $sections;
}

/** One block of the old content as block markup. */
function guide_convert_block(array $block) {
  $html = trim((string) $block['innerHTML']);
  if ($block['blockName'] === 'core/shortcode') {
    if (preg_match('#^\[laatikkoarvio\]$#', $html)) {
      return '<!-- wp:muuttohaukat/box-estimator /-->';
    }
    return new \WP_Error('guide_blocks', 'Shortcode not converted: ' . $html);
  }
  if ($block['blockName'] !== 'core/html') {
    return trim(serialize_block($block));
  }
  if (preg_match('#^<figure class="wp-block-table([^"]*)">\s*(<table>.*</table>)\s*</figure>$#s', $html, $m)) {
    return guide_block_table($m[2], trim($m[1]));
  }
  if (strpos($html, '<div class="mh-cards">') === 0) {
    return guide_block_cards($html);
  }
  if (strpos($html, '<ul class="mh-panel">') === 0) {
    return guide_block_panel($html);
  }
  if (strpos($html, '<ol class="mh-steps">') === 0) {
    return guide_block_steps($html);
  }
  if (strpos($html, '<div class="mh-faq">') === 0) {
    return guide_block_faq($html);
  }
  if (strpos($html, '<div class="mh-tool" id="mi-laskuri">') === 0) {
    return '<!-- wp:muuttohaukat/move-notice-calculator /-->';
  }

  return new \WP_Error('guide_blocks', 'HTML block not converted: ' . mb_substr($html, 0, 80));
}

/** The element's children as HTML. */
function guide_inner_html(\DOMNode $node): string {
  $html = '';
  foreach ($node->childNodes as $child) {
    $html .= $node->ownerDocument->saveHTML($child);
  }

  return trim($html);
}

/** The first element of an HTML fragment (UTF-8). */
function guide_dom(string $html): ?\DOMElement {
  $doc      = new \DOMDocument();
  $previous = libxml_use_internal_errors(true);
  $doc->loadHTML('<?xml encoding="UTF-8"><div id="mh-root">' . $html . '</div>');
  libxml_clear_errors();
  libxml_use_internal_errors($previous);
  $root = $doc->getElementById('mh-root');
  foreach ($root ? $root->childNodes : [] as $child) {
    if ($child instanceof \DOMElement) {
      return $child;
    }
  }

  return null;
}

/** Direct element children. */
function guide_elements(?\DOMNode $node): array {
  $out = [];
  foreach ($node ? $node->childNodes : [] as $child) {
    if ($child instanceof \DOMElement) {
      $out[] = $child;
    }
  }

  return $out;
}

function guide_block_comment(array $attrs): string {
  return $attrs ? ' ' . serialize_block_attributes($attrs) : '';
}

function guide_block_group(string $class, string $inner, string $tag = 'div', string $anchor = ''): string {
  $attrs = ['className' => $class, 'layout' => ['type' => 'default']];
  if ($tag !== 'div') {
    $attrs = ['tagName' => $tag] + $attrs;
  }

  return '<!-- wp:group' . guide_block_comment($attrs) . " -->\n<" . $tag . ' class="wp-block-group ' . esc_attr($class) . '"'
    . ($anchor !== '' ? ' id="' . esc_attr($anchor) . '"' : '') . '>' . $inner . '</' . $tag . ">\n<!-- /wp:group -->";
}

function guide_block_paragraph(string $inner, string $class = ''): string {
  return '<!-- wp:paragraph' . guide_block_comment($class !== '' ? ['className' => $class] : []) . " -->\n<p"
    . ($class !== '' ? ' class="' . esc_attr($class) . '"' : '') . '>' . $inner . "</p>\n<!-- /wp:paragraph -->";
}

function guide_block_heading(string $inner, int $level, string $class = ''): string {
  $attrs = $level !== 2 ? ['level' => $level] : [];
  if ($class !== '') {
    $attrs['className'] = $class;
  }

  return '<!-- wp:heading' . guide_block_comment($attrs) . " -->\n<h" . $level . ' class="wp-block-heading' . ($class !== '' ? ' ' . esc_attr($class) : '') . '">'
    . $inner . '</h' . $level . ">\n<!-- /wp:heading -->";
}

/** An Image block for a library photo ($href makes it a link). */
function guide_block_image(int $id, string $alt, string $class, string $href = ''): string {
  $src = wp_get_attachment_image_src($id, 'large');
  if (!$src) {
    return '';
  }
  $attrs = ['id' => $id, 'sizeSlug' => 'large', 'linkDestination' => $href !== '' ? 'custom' : 'none', 'className' => $class];
  $img   = '<img src="' . esc_url($src[0]) . '" alt="' . esc_attr($alt) . '" class="wp-image-' . $id . '"/>';
  if ($href !== '') {
    $img = '<a href="' . esc_url($href) . '">' . $img . '</a>';
  }

  return '<!-- wp:image' . guide_block_comment($attrs) . " -->\n<figure class=\"wp-block-image size-large " . esc_attr($class) . '">' . $img . "</figure>\n<!-- /wp:image -->";
}

/** The theme's Painikkeet block: up to two buttons. */
function guide_block_buttons(array $buttons, string $class): string {
  $buttons = array_values(array_filter($buttons, fn($b) => trim((string) ($b['label'] ?? '')) !== '' && trim((string) ($b['href'] ?? '')) !== ''));
  $attrs   = [];
  $links   = '';
  foreach ([1, 2] as $n) {
    $button = $buttons[$n - 1] ?? null;
    $href   = $button ? trim((string) $button['href']) : '';
    $href   = $href !== '' && $href[0] === '/' ? home_url($href) : $href;
    $style  = $button && in_array($button['style'] ?? '', ['yellow', 'black', 'outline'], true) ? $button['style'] : 'black';
    $attrs['button' . $n . 'Text']   = $button ? trim((string) $button['label']) : '';
    $attrs['button' . $n . 'Url']    = $href;
    $attrs['button' . $n . 'Target'] = '_self';
    $attrs['button' . $n . 'Color']  = $style;
    if ($button) {
      $links .= '<a class="mh-painike mh-painike--' . $style . '" href="' . esc_url($href) . '" target="_self">' . esc_html($attrs['button' . $n . 'Text']) . '</a>';
    }
  }
  $attrs['className'] = $class;

  return '<!-- wp:muuttohaukat/buttons' . guide_block_comment($attrs) . " -->\n<div class=\"wp-block-muuttohaukat-buttons mh-painike-wrap " . esc_attr($class) . '">'
    . $links . "</div>\n<!-- /wp:muuttohaukat/buttons -->";
}

function guide_block_table(string $table, string $extra): string {
  $table = preg_replace('#\sdata-label="[^"]*"#', '', $table);
  $class = trim($extra);

  return '<!-- wp:table' . guide_block_comment(['hasFixedLayout' => false, 'className' => $class]) . " -->\n<figure class=\"wp-block-table " . esc_attr($class) . '">'
    . $table . "</figure>\n<!-- /wp:table -->";
}

function guide_block_cards(string $html) {
  $cards = [];
  foreach (guide_elements(guide_dom($html)) as $card) {
    $inner = [];
    foreach (guide_elements($card) as $el) {
      if ($el->tagName === 'figure') {
        $inner[] = guide_block_image((int) $el->getAttribute('data-attachment'), $el->getAttribute('data-alt'), 'mh-card__media');
      } elseif ($el->tagName === 'h3') {
        $inner[] = guide_block_heading(guide_inner_html($el), 3);
      } elseif ($el->tagName === 'p') {
        $inner[] = guide_block_paragraph(guide_inner_html($el));
      } else {
        return new \WP_Error('guide_blocks', 'Unknown part in a card: ' . $el->tagName);
      }
    }
    $cards[] = guide_block_group($card->getAttribute('class'), implode("\n\n", array_filter($inner)), 'article');
  }

  return guide_block_group('mh-cards', implode("\n\n", $cards));
}

function guide_block_panel(string $html) {
  $items = [];
  foreach (guide_elements(guide_dom($html)) as $li) {
    $icon  = $li->getAttribute('data-icon') ?: 'check';
    $parts = guide_elements($li);
    if (count($parts) !== 2 || $parts[0]->tagName !== 'strong' || $parts[1]->tagName !== 'span') {
      return new \WP_Error('guide_blocks', 'A panel item is not title + text.');
    }
    $class   = 'mh-ico mh-ico-' . sanitize_html_class($icon);
    $items[] = '<!-- wp:list-item' . guide_block_comment(['className' => $class]) . " -->\n<li class=\"" . $class . '"><strong>' . guide_inner_html($parts[0])
      . '</strong> <span class="mh-panel__desc">' . guide_inner_html($parts[1]) . "</span></li>\n<!-- /wp:list-item -->";
  }

  return '<!-- wp:list' . guide_block_comment(['className' => 'mh-panel']) . " -->\n<ul class=\"wp-block-list mh-panel\">" . implode("\n\n", $items) . "</ul>\n<!-- /wp:list -->";
}

function guide_block_steps(string $html) {
  $steps = [];
  foreach (guide_elements(guide_dom($html)) as $li) {
    $inner = [];
    foreach (guide_elements($li) as $el) {
      if ($el->tagName === 'h3') {
        $inner[] = guide_block_heading(guide_inner_html($el), 3);
      } elseif ($el->tagName === 'p') {
        $inner[] = guide_block_paragraph(guide_inner_html($el));
      } else {
        return new \WP_Error('guide_blocks', 'Unknown part in a step: ' . $el->tagName);
      }
    }
    $steps[] = guide_block_group('mh-step', implode("\n\n", $inner));
  }

  return guide_block_group('mh-steps', implode("\n\n", $steps));
}

function guide_block_faq(string $html) {
  $items = [];
  foreach (guide_elements(guide_dom($html)) as $details) {
    $parts = guide_elements($details);
    if ($details->tagName !== 'details' || count($parts) !== 2 || $parts[0]->tagName !== 'summary') {
      return new \WP_Error('guide_blocks', 'A question is not summary + answer.');
    }
    $answer = [];
    foreach (guide_elements($parts[1]) as $p) {
      if ($p->tagName !== 'p') {
        return new \WP_Error('guide_blocks', 'An answer holds something else than paragraphs.');
      }
      $answer[] = guide_block_paragraph(guide_inner_html($p));
    }
    $items[] = "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>" . guide_inner_html($parts[0]) . '</summary>'
      . implode("\n\n", $answer) . "</details>\n<!-- /wp:details -->";
  }

  return guide_block_group('mh-faq', implode("\n\n", $items));
}

/** Hero: crumbs, title, lead, facts, buttons and photo, with the same defaults as the old template. */
function guide_block_hero(\WP_Post $post): string {
  $blog   = get_page_by_path('muuttovinkit');
  $crumbs = ($blog ? '<a href="' . esc_url(get_permalink($blog)) . '">Muuttovinkit</a><span class="mh-sep">/</span>' : '') . 'Opas';
  $text   = [guide_block_paragraph($crumbs, 'mh-guide-crumbs'), '<!-- wp:post-title {"level":1,"className":"mh-guide-title"} /-->'];
  $lead   = (string) get_post_meta($post->ID, '_mh_guide_standfirst', true);
  if ($lead !== '') {
    $text[] = guide_block_paragraph(esc_html($lead), 'mh-guide-standfirst');
  }
  $text[]    = '<!-- wp:muuttohaukat/guide-facts /-->';
  $price_url = home_url('/kotimuutto/muuttopalvelun-hinta/#hintalaskuri');
  $text[]    = guide_block_buttons(guide_meta_json($post->ID, '_mh_guide_actions') ?: [
    ['label' => 'Laske hinta-arvio', 'href' => $price_url, 'style' => 'yellow'],
    ['label' => 'Pyydä tarjous', 'href' => home_url('/tarjouspyynto/kotimuutto/'), 'style' => 'black'],
  ], 'mh-guide-actions');

  $image = guide_block_image((int) (get_post_meta($post->ID, '_mh_guide_image', true) ?: get_post_thumbnail_id($post)),
    (string) get_post_meta($post->ID, '_mh_guide_image_alt', true), 'mh-guide-hero__media');
  $grid  = guide_block_group('mh-guide-hero__text', implode("\n\n", $text)) . ($image !== '' ? "\n\n" . $image : '');

  return guide_block_group('mh-guide-hero', guide_block_group('mh-guide-wrap mh-guide-hero__grid', $grid), 'header');
}

function guide_block_cta(\WP_Post $post, string $color): string {
  $cta  = guide_meta_json($post->ID, '_mh_guide_cta');
  $text = [
    guide_block_heading(esc_html((string) ($cta['title'] ?? 'Pyydä tarjous Muuttohaukoilta')), 2),
    guide_block_paragraph(wp_kses_post((string) ($cta['text'] ?? 'Kerro muuttosi tiedot, niin saat henkilökohtaisen tarjouksen.')), 'is-lead'),
    guide_block_buttons((array) ($cta['buttons'] ?? []) ?: [
      ['label' => 'Pyydä tarjous', 'href' => home_url('/tarjouspyynto/kotimuutto/'), 'style' => 'black'],
      ['label' => 'Laske hinta-arvio', 'href' => home_url('/kotimuutto/muuttopalvelun-hinta/#hintalaskuri'), 'style' => 'outline'],
    ], 'mh-guide-actions'),
  ];
  $image = guide_block_image((int) ($cta['image'] ?? 0), (string) ($cta['alt'] ?? ''), 'mh-guide-cta__media');
  $grid  = guide_block_group('mh-guide-cta__text', implode("\n\n", $text)) . ($image !== '' ? "\n\n" . $image : '');

  return guide_block_group('mh-guide-sec is-style-mh-bg-' . $color . ' mh-guide-cta', guide_block_group('mh-guide-wrap mh-guide-cta__grid', $grid), 'section');
}

function guide_block_related(\WP_Post $post, string $color): string {
  $cards = [];
  foreach (guide_meta_json($post->ID, '_mh_guide_related') as $item) {
    $target = get_post((int) ($item['id'] ?? 0));
    if (!$target instanceof \WP_Post) {
      continue;
    }
    $link  = get_permalink($target);
    $title = (string) ($item['title'] ?? '') !== '' ? (string) $item['title'] : $target->post_title;
    $inner = [
      guide_block_image((int) ($item['image'] ?? 0), '', 'mh-guide-card__media', $link),
      guide_block_heading('<a href="' . esc_url($link) . '">' . esc_html($title) . '</a>', 3, 'mh-guide-card__title'),
    ];
    if ((string) ($item['text'] ?? '') !== '') {
      $inner[] = guide_block_paragraph(esc_html((string) $item['text']), 'mh-guide-card__text');
    }
    $cards[] = guide_block_group('mh-guide-card', implode("\n\n", array_filter($inner)));
  }
  if (!$cards) {
    return '';
  }
  $inner = guide_block_group('mh-guide-related__head', guide_block_heading('Lue myös', 2))
    . "\n\n" . guide_block_group('mh-guide-cards', implode("\n\n", $cards));

  return guide_block_group('mh-guide-sec is-style-mh-bg-' . $color . ' mh-guide-related', guide_block_group('mh-guide-wrap', $inner), 'section');
}

/** Converts and (with $apply) writes one article. Returns the new content or an error. */
function guide_convert_post(int $post_id, bool $apply) {
  $post = get_post($post_id);
  if (!$post instanceof \WP_Post || get_page_template_slug($post) !== GUIDE_TEMPLATE) {
    return new \WP_Error('guide_blocks', 'Not a guide article.');
  }
  $content = guide_to_blocks($post);
  if (is_wp_error($content) || !$apply) {
    return $content;
  }

  global $wpdb;
  add_post_meta($post_id, '_mh_guide_content_before_blocks', wp_slash($post->post_content), true);
  kses_remove_filters();
  $result = wp_update_post(['ID' => $post_id, 'post_content' => wp_slash($content)], true);
  kses_init();
  if (is_wp_error($result)) {
    return $result;
  }
  // Only the format changed: the date the reader sees as "updated" stays.
  $wpdb->update($wpdb->posts, ['post_modified' => $post->post_modified, 'post_modified_gmt' => $post->post_modified_gmt], ['ID' => $post_id]);
  clean_post_cache($post_id);

  return $content;
}

if (defined('WP_CLI') && WP_CLI) {
  \WP_CLI::add_command('mh-guide-blocks', function ($args, $assoc) {
    $result = guide_convert_post((int) ($args[0] ?? 0), !empty($assoc['apply']));
    if (is_wp_error($result)) {
      \WP_CLI::error($result->get_error_message());
    }
    if (empty($assoc['apply'])) {
      echo $result;
    } else {
      \WP_CLI::success('Article ' . (int) $args[0] . ' is now built with blocks.');
    }
  });
}
