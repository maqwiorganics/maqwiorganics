<?php
// Preview-only safeguards, never deploy to production.
add_filter('option_active_plugins', static function ($plugins) {
    return array_values(array_intersect((array) $plugins, ['woocommerce/woocommerce.php','maqwi-store-core/maqwi-store-core.php']));
}, PHP_INT_MAX);
add_filter('pre_wp_mail', '__return_false', PHP_INT_MAX);
add_filter('pre_http_request', static function () { return new WP_Error('preview_offline', 'Network requests disabled in preview'); }, PHP_INT_MAX);
add_filter('woocommerce_available_payment_gateways', '__return_empty_array', PHP_INT_MAX);
add_filter('action_scheduler_allow_async_request_runner', '__return_false', PHP_INT_MAX);
add_filter('woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX);
