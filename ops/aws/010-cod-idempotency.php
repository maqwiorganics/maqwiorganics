<?php
/**
 * Plugin Name: Maqwi COD checkout idempotency
 * Description: Serializes classic COD checkout for each WooCommerce session and rejects replayed checkout submissions.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'woocommerce_review_order_before_submit', static function () {
    printf( '<input type="hidden" name="maqwi_cod_attempt" value="%s">', esc_attr( wp_generate_uuid4() ) );
} );

add_action( 'woocommerce_after_checkout_validation', static function ( $data, $errors ) {
    if ( 'cod' !== ( $data['payment_method'] ?? '' ) || $errors->has_errors() ) {
        return;
    }

    $raw_attempt = $_POST['maqwi_cod_attempt'] ?? null;
    $attempt = is_string( $raw_attempt ) ? wp_unslash( $raw_attempt ) : '';
    $session = WC()->session;
    if ( ! wp_is_uuid( $attempt, 4 ) || ! $session || ! $session->get_customer_id() ) {
        $errors->add( 'maqwi_checkout_refresh', 'Refresh checkout and try again.' );
        return;
    }

    global $wpdb;
    $session_hash = hash( 'sha256', DB_NAME . '|' . $wpdb->prefix . '|' . $session->get_customer_id() );
    $lock = 'maqwi_cod_' . substr( $session_hash, 0, 48 );
    $acquired = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
    if ( '1' !== (string) $acquired ) {
        $errors->add( 'maqwi_checkout_pending', 'Another checkout submission is being processed. Check for your order confirmation before retrying.' );
        return;
    }

    // WooCommerce writes its emptied cart during shutdown, so keep the lock until after that write.
    add_action( 'shutdown', static function () use ( $wpdb, $lock ) {
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }, PHP_INT_MAX );

    $key = 'mq_cod_' . hash( 'sha256', $session_hash . '|' . strtolower( $attempt ) );
    if ( get_transient( $key ) ) {
        $errors->add( 'maqwi_checkout_duplicate', 'This checkout was already submitted. Check your order confirmation before retrying.' );
        return;
    }
    if ( ! set_transient( $key, 1, DAY_IN_SECONDS ) ) {
        $errors->add( 'maqwi_checkout_unavailable', 'Checkout is temporarily unavailable. Please try again.' );
        return;
    }

    $created = false;
    add_action( 'woocommerce_checkout_order_created', static function () use ( &$created ) {
        $created = true;
    }, 0 );
    add_action( 'shutdown', static function () use ( &$created, $key ) {
        if ( ! $created ) {
            delete_transient( $key );
        }
    }, PHP_INT_MAX - 1 );
}, PHP_INT_MAX, 2 );
