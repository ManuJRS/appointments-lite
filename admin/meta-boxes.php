<?php

add_action('add_meta_boxes', 'apl_add_meta_box');

function apl_add_meta_box() {
    add_meta_box(
        'apl_appointment_details',
        'Detalles de la cita',
        'apl_render_meta_box',
        'apl_appointment',
        'normal',
        'high'
    );
}

function apl_render_meta_box($post) {
    $email = get_post_meta($post->ID, 'customer_email', true);
    $name  = get_post_meta($post->ID, 'customer_name', true);
    $date  = get_post_meta($post->ID, 'start_local', true);
    $id  = get_post_meta($post->ID, 'order_id', true);
    $date_end  = get_post_meta($post->ID, 'end_local', true);
    $status  = get_post_meta($post->ID, 'status', true);
    $phone = get_post_meta($post->ID, 'customer_phone', true);
    $state = get_post_meta($post->ID, 'customer_state', true);
    $total = get_post_meta($post->ID, 'order_total_html', true);
    $start_fmt = apl_format_local_datetime($date, 'd/m/Y H:i');
    $package_dates = get_post_meta($post->ID, 'package_dates', true);
    if (empty($package_dates)) $package_dates = 'N/A';
    $end_fmt   = apl_format_local_datetime($date_end, 'd/m/Y H:i');
    $payment_title = get_post_meta($post->ID, 'payment_method_title', true);
    $payment_slug  = get_post_meta($post->ID, 'payment_method', true);
    if (empty($payment_title)) {
        $order_id = (int) get_post_meta($post->ID, 'order_id', true);
        if ($order_id > 0 && function_exists('wc_get_order')) {
            $order = wc_get_order($order_id);
            if ($order) {
                $payment_title = $order->get_payment_method_title();
                if (empty($payment_title)) {
                    $payment_title = $order->get_payment_method();
                }
            }
        }
    }
    if (empty($payment_title) && !empty($payment_slug)) {
        $payment_title = $payment_slug;
    }
    if (empty($payment_title)) {
        $payment_title = '—';
    }

    ?>

    <p>
        <strong>Id de la orden:</strong><br>
        <input type="text" value="<?php echo esc_attr($id); ?>" readonly style="width:100%;">
    </p>

    <p>
        <strong>Email del cliente:</strong><br>
        <input type="text" value="<?php echo esc_attr($email); ?>" readonly style="width:100%;">
    </p>

    <p>
        <strong>Nombre del cliente:</strong><br>
        <input type="text" value="<?php echo esc_attr($name); ?>" readonly style="width:100%;">
    </p>

    <p>
        <strong>Inicio:</strong><br>
        <input type="text" value="<?php echo esc_attr($start_fmt); ?>" readonly style="width:100%;">
    </p>

    <p>
        <strong>Fin:</strong><br>
        <input type="text" value="<?php echo esc_attr($end_fmt); ?>" readonly style="width:100%;">
    </p>

    <p>
        <strong>Teléfono del cliente:</strong><br>
        <input type="text" value="<?php echo esc_attr($phone); ?>" readonly style="width:100%;">
     </p>

    <p>
        <strong>Estado / Región:</strong><br>
        <input type="text" value="<?php echo esc_attr($state); ?>" readonly style="width:100%;">
    </p>

    <p>
        <strong>Método de pago:</strong><br>
        <input type="text" value="<?php echo esc_attr($payment_title); ?>" readonly style="width:100%;">
    </p>


    <p>
        <strong>Total:</strong><br>
        <input type="text" value="<?php echo esc_attr($total); ?>" readonly style="width:100%;">
    </p>


    <p>
        <strong>status:</strong><br>
        <input type="text" value="<?php echo esc_attr($status); ?>" readonly style="width:100%;">
    </p>

    <p>
  <strong>Fechas del paquete:</strong><br>
  <textarea readonly style="width:100%; min-height:110px;"><?php echo esc_textarea($package_dates); ?></textarea>
</p>


    <?php
}
