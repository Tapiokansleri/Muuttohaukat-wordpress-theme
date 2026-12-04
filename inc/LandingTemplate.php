<?php
/**
 * Register native Gutenberg blocks under blocks/<slug>/block.json
 * (route-calculator + the seven landing-* section blocks).
 *
 * @package Muuttohaukat
 */
namespace Muuttohaukat;

/*
 * The theme blocks' scripts and styles are versioned by the change time of the editor script, so a browser fetches them
 * again after a theme update. Without a version the address stays ?ver=<WordPress version> and an editor keeps the old
 * script, which then marks saved blocks as invalid.
 */
add_filter('block_type_metadata', function ($metadata) {
  $file = (string) ($metadata['file'] ?? '');
  $root = wp_normalize_path((string) realpath(get_template_directory() . '/blocks'));
  if ($file !== '' && $root !== '' && strpos($file, $root . '/') === 0 && is_readable(dirname($file) . '/index.js')) {
    $metadata['version'] = (string) filemtime(dirname($file) . '/index.js');
  }

  return $metadata;
});

add_action('init', function () {
  foreach (glob(get_template_directory() . '/blocks/*/block.json') as $manifest) {
    register_block_type(dirname($manifest));
  }
}, 20);
