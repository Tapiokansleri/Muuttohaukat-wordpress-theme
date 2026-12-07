<?php
/**
 * Muuttovinkit: the section of how-to articles ("Muuttohaukkojen muuttovinkit").
 *
 * The tips are ordinary posts in the category "Muuttovinkit" (slug muuttovinkit); its child categories are the groups on the
 * hub page /muuttovinkit/ (created in that order: the creation order is the display order). The tips are not news, so the
 * news feeds leave them out: /ajankohtaista/ (the PostListing block with no category chosen), the [artikkelit] shortcode
 * without a category, and "Lue myös" under a news article. A tip gets its own "Lue myös" from the same section, and the
 * article header and breadcrumbs say "Muuttovinkit".
 *
 * Password-protected posts (private previews before publication) are never listed in the feeds, so a preview does not
 * appear on the hub or under other articles.
 *
 *   [muuttovinkit]                          the hub: every group with its articles as cards
 *   [artikkelit kategoria="muuttovinkit"]   the latest tips as plain cards (kategoria = a category slug, children included)
 *
 * @package Muuttohaukat
 */
namespace Muuttohaukat;

if (!defined('ABSPATH')) {
  exit;
}

const VINKIT_SLUG = 'muuttovinkit';

/**
 * The Muuttovinkit category and its children as term IDs, parent first; [] when the category does not exist (in this language).
 *
 * @return int[]
 */
function vinkit_term_ids(): array {
  static $cache = [];

  $lang = function_exists('pll_current_language') ? (string) pll_current_language() : '';
  if (isset($cache[$lang])) {
    return $cache[$lang];
  }

  // Finnish is the source language; other languages use the translation of that term when there is one.
  $found = get_terms(['taxonomy' => 'category', 'slug' => VINKIT_SLUG, 'hide_empty' => false, 'number' => 1, 'fields' => 'ids', 'lang' => '']);
  $id    = is_array($found) && $found ? (int) $found[0] : 0;
  if ($id && $lang !== '' && function_exists('pll_get_term')) {
    $id = (int) pll_get_term($id, $lang);
  }
  if (!$id) {
    return $cache[$lang] = [];
  }

  $children = get_term_children($id, 'category');

  return $cache[$lang] = array_merge([$id], is_array($children) ? array_map('intval', $children) : []);
}

function is_vinkit_post(\WP_Post $post): bool {
  $ids = vinkit_term_ids();

  return $ids !== [] && $post->post_type === 'post' && has_category($ids, $post);
}

/** The hub page /muuttovinkit/ in the current language; null when it is missing. */
function vinkit_hub(): ?\WP_Post {
  $page = get_page_by_path(VINKIT_SLUG);
  if (!$page instanceof \WP_Post) {
    return null;
  }
  if (function_exists('pll_get_post') && function_exists('pll_current_language')) {
    $translated = (int) pll_get_post($page->ID, (string) pll_current_language());
    $page       = $translated ? (get_post($translated) ?: $page) : $page;
  }

  return $page;
}

/** What an article's header and "Lue myös" call its section: label, and the page that lists it. */
function article_section(\WP_Post $post): array {
  if (is_vinkit_post($post) && ($hub = vinkit_hub())) {
    return ['label' => 'Muuttovinkit', 'url' => get_permalink($hub), 'all' => 'Kaikki muuttovinkit'];
  }
  $news = get_page_by_path('ajankohtaista');

  return ['label' => 'Ajankohtaista', 'url' => $news ? get_permalink($news) : '', 'all' => 'Kaikki artikkelit'];
}

/**
 * Posts for a feed. News feeds pass no category and leave the tips out; a feed of tips passes the category slugs.
 *
 * @param string[] $slugs category slugs (children included); [] = news, i.e. everything except the tips
 */
function feed_posts(int $count, array $slugs = [], array $exclude = []): array {
  $args = [
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'has_password'   => false,
    'posts_per_page' => max(1, $count),
    'post__not_in'   => $exclude,
    'orderby'        => 'date',
    'order'          => 'DESC',
  ];
  if ($slugs) {
    $args['tax_query'] = [['taxonomy' => 'category', 'field' => 'slug', 'terms' => $slugs, 'include_children' => true]];
  } elseif ($ids = vinkit_term_ids()) {
    $args['category__not_in'] = $ids;
  }

  return get_posts($args);
}

/**
 * [muuttovinkit]: the hub. Every group (a child category with articles) as a heading, its description and its articles as cards;
 * articles that sit in the parent category only come last.
 */
add_shortcode('muuttovinkit', function () {
  $ids = vinkit_term_ids();
  if (!$ids) {
    return '';
  }
  $parent = $ids[0];
  $groups = get_terms(['taxonomy' => 'category', 'parent' => $parent, 'hide_empty' => false, 'orderby' => 'term_id', 'order' => 'ASC']);
  $groups = is_array($groups) ? $groups : [];

  $query = function (array $tax): array {
    return get_posts([
      'post_type'      => 'post',
      'post_status'    => 'publish',
      'has_password'   => false,
      'posts_per_page' => -1,
      'orderby'        => 'date',
      'order'          => 'DESC',
      'tax_query'      => [array_merge(['taxonomy' => 'category', 'field' => 'term_id'], $tax)],
    ]);
  };

  $sections = [];
  $placed   = [];
  foreach ($groups as $group) {
    $posts = $query(['terms' => [$group->term_id], 'include_children' => true]);
    if (!$posts) {
      continue;
    }
    $placed   = array_merge($placed, wp_list_pluck($posts, 'ID'));
    $sections[] = [$group->name, (string) $group->description, $posts];
  }
  $rest = array_values(array_filter($query(['terms' => [$parent], 'include_children' => false]), fn($p) => !in_array($p->ID, $placed, true)));
  if ($rest) {
    $sections[] = [$sections ? 'Muut vinkit' : '', '', $rest];
  }
  if (!$sections) {
    return '';
  }

  $out = '';
  foreach ($sections as [$title, $text, $posts]) {
    $out .= '<section class="mh-vinkit-group">'
      . ($title !== '' ? '<h2 class="mh-vinkit-group__title">' . esc_html($title) . '</h2>' : '')
      . ($text !== '' ? '<p class="mh-vinkit-group__text">' . esc_html($text) . '</p>' : '')
      . '<div class="mh-article-cards not-prose">' . implode('', array_map(fn($p) => article_card_html($p, 'h3'), $posts)) . '</div>'
      . '</section>';
  }

  return '<div class="mh-vinkit-groups">' . $out . '</div>';
});

/** The tips breadcrumb: Etusivu › Muuttovinkit › article, not the news index. */
add_filter('mh_breadcrumb_posts_index', function ($index, $post) {
  if ($post instanceof \WP_Post && is_vinkit_post($post) && ($hub = vinkit_hub())) {
    return ['label' => get_the_title($hub), 'url' => get_permalink($hub)];
  }

  return $index;
}, 10, 2);
