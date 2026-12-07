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

/**
 * The tips live in a subfolder: /muuttovinkit/<slug>/ (asked by Tapio 7.12.2026), next to the hub page /muuttovinkit/.
 *
 * A Finnish post in the Muuttovinkit category tree gets that address (post_link) and a rewrite rule answers it. The old
 * address /<slug>/ and a wrong subfolder address both redirect (301) to the right one, query string kept. Tips that were
 * published before the subfolder existed keep their root address while the post meta `_mh_vinkit_root` is "1"; delete the
 * meta to move such a tip (its old address then redirects).
 */
function vinkit_in_subfolder(\WP_Post $post): bool {
  if (!is_vinkit_post($post) || get_post_meta($post->ID, '_mh_vinkit_root', true) === '1') {
    return false;
  }
  if (function_exists('pll_get_post_language') && function_exists('pll_default_language')) {
    $lang = (string) pll_get_post_language($post->ID);
    if ($lang !== '' && $lang !== pll_default_language()) {
      return false;
    }
  }

  return true;
}

add_action('init', function () {
  add_rewrite_rule('^' . VINKIT_SLUG . '/([^/]+)/?$', 'index.php?name=$matches[1]', 'top');
});

add_filter('post_link', function ($url, $post) {
  if (!$post instanceof \WP_Post || $post->post_name === '' || !vinkit_in_subfolder($post)) {
    return $url;
  }
  $home = untrailingslashit(home_url());
  $path = '/' . $post->post_name . '/';

  return $url === $home . $path ? $home . '/' . VINKIT_SLUG . $path : $url;
}, 99, 2);

add_action('template_redirect', function () {
  if (!is_singular('post') || is_preview() || isset($_GET['p'])) {
    return;
  }
  $post = get_queried_object();
  if (!$post instanceof \WP_Post) {
    return;
  }
  $path = trim((string) wp_parse_url((string) wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
  $in   = strpos($path, VINKIT_SLUG . '/') === 0;
  if (vinkit_in_subfolder($post) === $in) {
    return;
  }
  $target = get_permalink($post);
  $query  = (string) ($_SERVER['QUERY_STRING'] ?? '');
  if ($target) {
    wp_safe_redirect($target . ($query !== '' ? '?' . $query : ''), 301);
    exit;
  }
}, 1);


/**
 * Password-protected posts (private article previews) stay out of category archives, the posts page and feeds.
 * Their own address still works with the password.
 */
add_action('pre_get_posts', function (\WP_Query $query) {
  if (is_admin() || !$query->is_main_query()) {
    return;
  }
  if ($query->is_category() || $query->is_tag() || $query->is_tax() || $query->is_date() || $query->is_author() || $query->is_home() || $query->is_feed()) {
    $query->set('has_password', false);
  }
});
