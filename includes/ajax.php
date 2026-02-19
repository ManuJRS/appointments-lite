<?php
if (!defined('ABSPATH')) exit;

add_action('wp_ajax_apl_get_month', 'apl_ajax_get_month');
add_action('wp_ajax_nopriv_apl_get_month', 'apl_ajax_get_month');

add_action('wp_ajax_apl_get_day_slots', 'apl_ajax_get_day_slots');
add_action('wp_ajax_nopriv_apl_get_day_slots', 'apl_ajax_get_day_slots');

add_action('wp_ajax_apl_hold_and_checkout', 'apl_ajax_hold_and_checkout');
add_action('wp_ajax_nopriv_apl_hold_and_checkout', 'apl_ajax_hold_and_checkout');

function apl_ajax_get_month() {
  check_ajax_referer('apl_nonce', 'nonce');

  $ym = sanitize_text_field($_POST['ym'] ?? '');
  if (!preg_match('/^\d{4}\-\d{2}$/', $ym)) {
    wp_send_json_error(['message' => 'Mes inválido.']);
  }

  $tz = new DateTimeZone(apl_get_timezone_string());
  $first = DateTimeImmutable::createFromFormat('Y-m-d', $ym . '-01', $tz);
  if (!$first) wp_send_json_error(['message' => 'Fecha inválida.']);

  $daysInMonth = (int)$first->format('t');

  $days = [];
  for ($i = 1; $i <= $daysInMonth; $i++) {
    $day = $first->setDate((int)$first->format('Y'), (int)$first->format('m'), $i);
    $slots = apl_get_day_slots($day);
    $days[] = [
      'date' => $day->format('Y-m-d'),
      'isWorking' => apl_is_working_day($day),
      'availableCount' => count($slots),
    ];
  }

  wp_send_json_success(['days' => $days]);
}

function apl_ajax_get_day_slots() {
  check_ajax_referer('apl_nonce', 'nonce');

  $date = sanitize_text_field($_POST['date'] ?? '');
  if (!preg_match('/^\d{4}\-\d{2}\-\d{2}$/', $date)) {
    wp_send_json_error(['message' => 'Fecha inválida.']);
  }

  $tz = new DateTimeZone(apl_get_timezone_string());
  $day = DateTimeImmutable::createFromFormat('Y-m-d', $date, $tz);
  if (!$day) wp_send_json_error(['message' => 'Fecha inválida.']);

  $slots = apl_get_day_slots($day);
  wp_send_json_success(['slots' => $slots]);
}

function apl_ajax_hold_and_checkout() {
  check_ajax_referer('apl_nonce', 'nonce');

  if (!class_exists('WooCommerce')) {
    wp_send_json_error(['message' => 'WooCommerce no está activo.']);
  }

  $tz = new DateTimeZone(apl_get_timezone_string());

  // 1) Nuevo formato: slots (JSON)
  $is_package = !empty($_POST['is_package']);

  $slots_json = isset($_POST['slots']) ? wp_unslash($_POST['slots']) : '';
  $slots = $slots_json ? json_decode($slots_json, true) : null;

  // 2) Fallback al formato viejo (start_local/end_local)
  if (!is_array($slots) || empty($slots)) {
    $start_local = sanitize_text_field($_POST['start_local'] ?? '');
    $end_local   = sanitize_text_field($_POST['end_local'] ?? '');

    if (!$start_local || !$end_local) {
      wp_send_json_error(['message' => 'Datos incompletos.']);
    }

    $slots = [[
      'startLocal' => $start_local,
      'endLocal'   => $end_local,
    ]];

    $is_package = false;
  }

  // Normalizar slots
  $norm = [];
  if (defined('WP_DEBUG') && WP_DEBUG) {
  error_log('APL slots raw: ' . print_r($slots, true));
}
  foreach ($slots as $s) {
  $start_local = sanitize_text_field($s['startLocal'] ?? ($s['start_local'] ?? ''));
  $end_local   = sanitize_text_field($s['endLocal'] ?? ($s['end_local'] ?? ''));


    if (!$start_local || !$end_local) {
      wp_send_json_error(['message' => 'Datos incompletos.'], 400);
    }
$start_dt = DateTimeImmutable::createFromFormat('Y-m-d H:i', $start_local, $tz);

if (!$start_dt) {
  $start_dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $start_local, $tz);
}

if (!$start_dt) {
  try { $start_dt = new DateTimeImmutable($start_local, $tz); }
  catch (Exception $e) { $start_dt = false; }
}

if (!$start_dt) {
  wp_send_json_error(['message' => 'Fecha/hora inválida.'], 400);
}


    $slot_key = apl_slot_key($start_dt);

    $norm[] = [
      'slot_key'    => $slot_key,
      'start_local' => $start_local,
      'end_local'   => $end_local,
      'start_dt'    => $start_dt,
    ];
  }

  // Verificar disponibilidad
  foreach ($norm as $n) {
    $existing = apl_find_existing_slot($n['slot_key']);
    if ($existing) {
      wp_send_json_error(['message' => 'Uno de los horarios ya fue tomado. Elige otros.'], 400);
    }
  }

  // Crear holds (1 o 4)
  $hold_minutes = (int) apl_opt('hold_minutes', 15);
  $expires_at = apl_now()->modify("+{$hold_minutes} minutes")->format('Y-m-d H:i:s');

  $appointment_ids = [];

  foreach ($norm as $n) {
    $post_id = wp_insert_post([
      'post_type' => 'apl_appointment',
      'post_status' => 'publish',
      'post_title' => 'Cita ' . $n['start_local'],
    ]);

    if (is_wp_error($post_id) || !$post_id) {
      wp_send_json_error(['message' => 'No se pudo crear la reserva.'], 500);
    }

    update_post_meta($post_id, 'slot_key', $n['slot_key']);
    update_post_meta($post_id, 'start_local', $n['start_local']);
    update_post_meta($post_id, 'end_local', $n['end_local']);
    update_post_meta($post_id, 'status', 'pending');
    update_post_meta($post_id, 'expires_at', $expires_at);

    $appointment_ids[] = (int)$post_id;
  }

  // Producto: individual vs paquete (UN SOLO BLOQUE)
if ($is_package) {
  $product_id = (int) get_option('apl_woo_package_product_id', 0);

  if (!$product_id) {
    $product_id = apl_maybe_create_woo_package_product();
    if ($product_id) {
      update_option('apl_woo_package_product_id', $product_id);
    }
  }
} else {
  $product_id = (int) apl_opt('woo_product_id', 0);
  if (!$product_id) $product_id = apl_maybe_create_woo_product();
}

if (!$product_id) {
  wp_send_json_error(['message' => 'No hay producto de WooCommerce configurado.']);
}

// Asegurar sesión + carrito en admin-ajax
if (null === WC()->session) {
  WC()->initialize_session();
}
if (null === WC()->cart) {
  WC()->initialize_cart();
}

  WC()->cart->empty_cart();

  $cart_item_data = [
    'apl_mode'            => $is_package ? 'package' : 'single',
    'apl_appointment_ids' => $appointment_ids,
    'apl_slot_keys'       => array_map(fn($n) => $n['slot_key'], $norm),
    'apl_starts'          => array_map(fn($n) => $n['start_local'], $norm),
    'apl_ends'            => array_map(fn($n) => $n['end_local'], $norm),
  ];

  $added = WC()->cart->add_to_cart($product_id, 1, 0, [], $cart_item_data);
  if (!$added) {
    wp_send_json_error(['message' => 'No se pudo agregar al carrito.'], 500);
  }

  wp_send_json_success([
    'checkoutUrl' => wc_get_checkout_url(),
  ]);
}

if (!defined('ABSPATH')) exit;

function apl_render_calendar_shortcode() {
  $now = apl_now();
  $ym = $now->format('Y-m');
  $preview_count = (int) apl_opt('preview_count', 6);

  ob_start(); ?>
  <div class="apl-wrap" data-ym="<?php echo esc_attr($ym); ?>" data-preview="<?php echo esc_attr($preview_count); ?>">
    <div class="apl-header">
      <div class="apl-title">
        <h3>Reserva tu cita</h3>
        <p>Selecciona un horario disponible y paga para confirmar.</p>
              <label class="apl-package-toggle">
        <input type="checkbox" class="apl-package-mode" />
          Reservar paquete (4 clases)
      </label>
      <div class="apl-selected-wrap" hidden>
  <p class="apl-selected-title"><strong>Horarios seleccionados</strong> <span class="apl-selected-count"></span></p>
  <ul class="apl-selected-list"></ul>
</div>

      </div>

      <button class="apl-toggle" type="button" aria-expanded="false">Ver calendario</button>
    </div>

  <!--Lo oculte para que no salga las proximas fehcas disponibles en el front-->
    <!-- <div class="apl-collapsed">
      <div class="apl-preview">
        <div class="apl-preview-title">Próximos horarios disponibles</div>
        <div class="apl-preview-list" data-preview-list>
          <div class="apl-loading">Cargando...</div>
        </div>
      </div>
    </div> -->

    <div class="apl-expanded" hidden>
      <div class="apl-controls">
        <button class="apl-month-prev" type="button">◀</button>
        <div class="apl-month-label" data-month-label><?php echo esc_html($now->format('F Y')); ?></div>
        <button class="apl-month-next" type="button">▶</button>
      </div>

      <div class="apl-calendar" data-calendar></div>

    <div class="apl-slots">
      <div class="apl-slots-title" data-slots-title>Selecciona un día</div>
      <div class="apl-slots-list" data-slots-list></div>

      <div class="apl-actions" hidden>
        <button type="button" class="apl-reserve-btn" disabled>
          Reservar sesión
        </button>
      </div>
    </div>

    </div>

    <div class="apl-toast" data-toast hidden></div>
  </div>
  <?php
  return ob_get_clean();
}
