<?php
add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
add_filter('pre_http_request', static function () { return new WP_Error('release_locked', 'Outbound requests disabled'); }, PHP_INT_MAX);
add_filter('woocommerce_available_payment_gateways', '__return_empty_array', PHP_INT_MAX);
add_filter('action_scheduler_allow_async_request_runner', '__return_false', PHP_INT_MAX);
add_filter('woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX);
add_action('woocommerce_after_checkout_validation', static function ($data, $errors) { $errors->add('release_locked', 'Ordering is not open yet.'); }, PHP_INT_MAX, 2);
add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
    if (!in_array($request->get_method(), ['GET','HEAD','OPTIONS'], true) && preg_match('~^/wc/(?:store(?:/v[0-9]+)?/checkout|v[0-9]+/orders)(?:/|$)~', $request->get_route())) return new WP_Error('release_locked','Ordering is not open yet.',['status'=>403]);
    return $result;
}, PHP_INT_MAX, 3);
