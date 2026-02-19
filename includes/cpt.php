<?php
if (!defined('ABSPATH')) exit;

add_action('add_meta_boxes', function () {
  // Oculta el metabox nativo de "Campos personalizados"
  remove_meta_box('postcustom', 'apl_appointment', 'normal');
  remove_meta_box('postcustom', 'apl_appointment', 'advanced');
}, 99);

function apl_register_cpt() {
  register_post_type('apl_appointment', [
    'labels' => [
      'name' => 'Citas',
      'singular_name' => 'Cita',
    ],
    'public' => false,
    'show_ui' => true,
    'menu_icon' => 'dashicons-calendar-alt',
    'supports' => ['title', 'custom-fields'],
  ]);
}
add_action('init', 'apl_register_cpt');
