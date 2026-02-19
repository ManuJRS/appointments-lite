<?php
if (!defined('ABSPATH')) exit;

function apl_maybe_create_woo_product(): int {
  if (!class_exists('WooCommerce')) return 0;

  $saved = (int) apl_opt('woo_product_id', 0);
  if ($saved && get_post($saved)) return $saved;

  $product = new WC_Product_Simple();
  $product->set_name('Reserva de cita');
  $product->set_status('publish');
  $product->set_catalog_visibility('hidden');
  $product->set_virtual(true);
  $product->set_price('100');
  $product->set_regular_price('100');
  $id = $product->save();

  if ($id) {
    $opts = get_option('apl_settings', []);
    $opts['woo_product_id'] = $id;
    update_option('apl_settings', $opts);
    return (int)$id;
  }

  return 0;
}

function apl_maybe_create_woo_package_product() {
  if (!class_exists('WC_Product_Simple')) return 0;

  // Si ya lo guardaste antes en option simple, úsalo
  $existing = (int) get_option('apl_woo_package_product_id', 0);
  if ($existing && get_post_status($existing)) {
    return $existing;
  }

  // Crear producto simple
  $product = new WC_Product_Simple();
  $product->set_name('Paquete 4 clases');
  $product->set_status('publish');
  $product->set_catalog_visibility('hidden'); // o 'visible' si quieres
  $product->set_price('350');
  $product->set_regular_price('350');
  $product->set_virtual(true);
  $product->set_sold_individually(true);

  $product_id = $product->save();

  if ($product_id) {
    update_option('apl_woo_package_product_id', $product_id);
  }

  return (int) $product_id;
}


add_filter('woocommerce_get_item_data', function($item_data, $cart_item) {
  if (empty($cart_item['apl_mode'])) return $item_data;

  $mode = $cart_item['apl_mode'];

  // Formateo simple (ya viene como "Y-m-d H:i")
  $starts = !empty($cart_item['apl_starts']) && is_array($cart_item['apl_starts'])
    ? array_values($cart_item['apl_starts'])
    : [];

  if ($mode === 'single') {
    if (!empty($starts[0])) {
      $item_data[] = [
        'key' => 'Fecha',
        'value' => esc_html($starts[0]),
      ];
    }
    return $item_data;
  }

  if ($mode === 'package') {
    if (!empty($starts)) {
      $lines = array_map(fn($s) => '• ' . esc_html($s), $starts);

      $item_data[] = [
        'key' => 'Clases (4)',
        'value' => wp_kses_post(implode('<br>', $lines)),
      ];
    }
  }

  return $item_data;
}, 10, 2);

add_action('woocommerce_checkout_create_order_line_item', function($item, $cart_item_key, $values, $order) {

  // Nuevo flujo (package/single con arrays)
  if (!empty($values['apl_appointment_ids']) && is_array($values['apl_appointment_ids'])) {
    $ids = array_map('intval', $values['apl_appointment_ids']);

    // ✅ meta técnica (array) -> para poder actualizar las citas luego
    $item->add_meta_data('_apl_appointment_ids', $ids, true);

    // (opcional) visible
    if (!empty($values['apl_mode'])) {
      $item->add_meta_data('Tipo', $values['apl_mode'] === 'package' ? 'Paquete (4 clases)' : 'Clase individual', true);
    }
    if (!empty($values['apl_starts']) && is_array($values['apl_starts'])) {
      $item->add_meta_data('Fechas', implode("\n", $values['apl_starts']), true);
    }

    return;
  }

  // Flujo viejo (si algún día vuelve a pasar)
  if (!empty($values['apl_appointment_id'])) {
    $item->add_meta_data('_apl_appointment_ids', [(int)$values['apl_appointment_id']], true);
  }

}, 10, 4);

function apl_fill_appointments_from_order($order_id) {
  $order = wc_get_order($order_id);
  if (!$order) return;

  $email = $order->get_billing_email();
  $name  = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
  $phone = $order->get_billing_phone();
  $state = $order->get_billing_state();
  $total_html = $order->get_formatted_order_total();
  $payment_title = $order->get_payment_method_title();

  foreach ($order->get_items() as $item) {
    $ids = $item->get_meta('_apl_appointment_ids', true);

    // tolerar si viene como string "12, 13"
    if (is_string($ids) && $ids !== '') {
      $ids = array_map('intval', array_filter(array_map('trim', explode(',', $ids))));
    } elseif (!is_array($ids)) {
      $ids = is_string($ids) ? maybe_unserialize($ids) : $ids;
    }
    if (!is_array($ids) || empty($ids)) continue;

    $mode = $item->get_meta('_apl_mode', true); // si lo guardas
$dates_text = '';

$starts = $item->get_meta('Fechas', true); // en tu hook guardas "Fechas" como texto con \n
if (is_string($starts) && $starts !== '') {
  $dates_text = $starts;
}

// Si NO tienes _apl_mode guardado, puedes inferir por cantidad:
$is_package = false;
$ids_tmp = $item->get_meta('_apl_appointment_ids', true);
if (is_array($ids_tmp) && count($ids_tmp) === 4) $is_package = true;
if ($mode === 'package') $is_package = true;

    foreach ($ids as $post_id) {
      if ($is_package && $dates_text) {
  update_post_meta($post_id, 'package_dates', $dates_text);
} else {
  update_post_meta($post_id, 'package_dates', 'N/A');
}

      $post_id = (int) $post_id;
      if (!$post_id || get_post_type($post_id) !== 'apl_appointment') continue;

      update_post_meta($post_id, 'order_id', (string) $order_id);
      update_post_meta($post_id, 'customer_email', (string) $email);
      update_post_meta($post_id, 'customer_name', (string) $name);
      update_post_meta($post_id, 'customer_phone', (string) $phone);
      update_post_meta($post_id, 'customer_state', (string) $state);
      update_post_meta($post_id, 'order_total_html', (string) $total_html);
      update_post_meta($post_id, 'payment_method_title', (string) $payment_title);

      update_post_meta($post_id, 'status', 'confirmed');
      delete_post_meta($post_id, 'expires_at');
    }
  }
}

add_action('woocommerce_payment_complete', 'apl_fill_appointments_from_order', 10, 1);
add_action('woocommerce_order_status_processing', 'apl_fill_appointments_from_order', 10, 1);
add_action('woocommerce_order_status_completed', 'apl_fill_appointments_from_order', 10, 1);
add_action('woocommerce_order_status_on-hold', 'apl_fill_appointments_from_order', 10, 1);



add_action('woocommerce_payment_complete', function($order_id) {
  $order = wc_get_order($order_id);
  if (!$order) return;

  $email = $order->get_billing_email();
  $name  = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
  $phone = $order->get_billing_phone();
  $state = $order->get_billing_state();
  $total_html = $order->get_formatted_order_total();
  $payment_title = $order->get_payment_method_title();

  foreach ($order->get_items() as $item) {
    $ids = $item->get_meta('_apl_appointment_ids', true);
    if (!$ids) continue;

    if (!is_array($ids)) {
      $ids = is_string($ids) ? maybe_unserialize($ids) : $ids;
    }
    if (!is_array($ids)) continue;

    foreach ($ids as $post_id) {
      $post_id = (int) $post_id;
      if (!$post_id || get_post_type($post_id) !== 'apl_appointment') continue;

      update_post_meta($post_id, 'order_id', (string) $order_id);
      update_post_meta($post_id, 'customer_email', (string) $email);
      update_post_meta($post_id, 'customer_name', (string) $name);
      update_post_meta($post_id, 'customer_phone', (string) $phone);
      update_post_meta($post_id, 'customer_state', (string) $state);
      update_post_meta($post_id, 'order_total_html', (string) $total_html);
      update_post_meta($post_id, 'payment_method_title', (string) $payment_title);

      update_post_meta($post_id, 'status', 'confirmed');
      delete_post_meta($post_id, 'expires_at');
    }
  }
});



add_action('woocommerce_order_status_changed', function ($order_id, $old, $new) {
  if (!in_array($new, ['processing', 'completed'], true)) return;

  $order = wc_get_order($order_id);
  if (!$order) return;

  foreach ($order->get_items() as $item) {
    $appointment_id = (int) $item->get_meta('apl_appointment_id');
    if (!$appointment_id) continue;

    $status = (string)get_post_meta($appointment_id, 'status', true);
    if ($status !== 'pending') continue;

    $expires = (string)get_post_meta($appointment_id, 'expires_at', true);
    if ($expires && apl_now()->format('Y-m-d H:i:s') > $expires) {
      update_post_meta($appointment_id, 'status', 'expired');
      continue;
    }

    update_post_meta($appointment_id, 'status', 'confirmed');
    $start_local = (string) get_post_meta($appointment_id, 'start_local', true);
    $tz = new DateTimeZone(apl_get_timezone_string());
    $start_dt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $start_local, $tz);
    if ($start_dt) {
  update_post_meta($appointment_id, 'slot_key', apl_slot_key($start_dt));
}

    update_post_meta($appointment_id, 'order_id', (int)$order_id);

    update_post_meta($appointment_id, 'customer_email', $order->get_billing_email());
    update_post_meta($appointment_id, 'customer_name', trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()));
  }
}, 10, 3);

add_action('woocommerce_order_status_changed', function ($order_id, $old, $new) {
  if (!in_array($new, ['cancelled', 'failed', 'refunded'], true)) return;
  $order = wc_get_order($order_id);
  if (!$order) return;

  foreach ($order->get_items() as $item) {
    $appointment_id = (int) $item->get_meta('apl_appointment_id');
    if (!$appointment_id) continue;

    $status = (string)get_post_meta($appointment_id, 'status', true);
    if ($status === 'pending') {
      update_post_meta($appointment_id, 'status', 'cancelled');
      update_post_meta($appointment_id, 'order_id', (int)$order_id);
    }
  }
}, 10, 3);


add_action('woocommerce_thankyou', function($order_id) {
  if (!$order_id) return;

  $order = wc_get_order($order_id);
  if (!$order) return;

  foreach ($order->get_items() as $item) {
    $appointment_id = (int) $item->get_meta('apl_appointment_id', true);
    if (!$appointment_id) continue;

    $customer_name  = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
    $state_code = $order->get_billing_state();   // ej: "YUC"
    $country = $order->get_billing_country(); // ej: "MX"
    $phone = $order->get_billing_phone();   // ej: "9991234567"
    $customer_email = $order->get_billing_email();
    $total = $order->get_total();           // número (string/float)
    $currency = $order->get_currency();        // ej: "MXN"
    $total_html = $order->get_formatted_order_total(); // ej: "$499.00"
    $payment_method = $order->get_payment_method();        // ej: "stripe", "cod"
    $payment_method_title = $order->get_payment_method_title(); // ej: "Tarjeta (Stripe)", "Pago contra entrega"

    $state_name = $state_code;
if (function_exists('WC') && $country && $state_code) {
  $states = WC()->countries->get_states($country);
  if (!empty($states[$state_code])) {
    $state_name = $states[$state_code]; // ej: "Yucatán"
  }
}

    update_post_meta($appointment_id, 'customer_phone', $phone);
    update_post_meta($appointment_id, 'customer_state_code', $state_code);
    update_post_meta($appointment_id, 'customer_state', $state_name);
    update_post_meta($appointment_id, 'customer_country', $country);
    update_post_meta($appointment_id, 'order_total', $total);
    update_post_meta($appointment_id, 'order_currency', $currency);
    update_post_meta($appointment_id, 'order_total_html', wp_strip_all_tags($total_html));

    // Fallback por si no hay nombre
    if (!$customer_name) $customer_name = 'Cliente';

    update_post_meta($appointment_id, 'order_id', $order_id);
    update_post_meta($appointment_id, 'customer_name', $customer_name);
    update_post_meta($appointment_id, 'customer_email', $customer_email);

    // Marca como confirmada (ajusta el valor si usas otro status)
    update_post_meta($appointment_id, 'status', 'confirmed');

    // Actualiza título
    $start_local = get_post_meta($appointment_id, 'start_local', true);
    $start_fmt   = apl_format_local_datetime($start_local, 'd/m/Y H:i');
    wp_update_post([
      'ID' => $appointment_id,
      'post_title' => 'Cita ' . $customer_name . ' ' . $start_fmt,
    ]);
  }
});
