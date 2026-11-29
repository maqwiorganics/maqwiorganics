<?php
/** Optional Resend SMTP transport using WordPress's bundled PHPMailer. */
defined( 'ABSPATH' ) || exit;

function maqwi_legacy_smtp_configured() {
    return defined( 'MAQWI_RESEND_API_KEY' ) && is_string( MAQWI_RESEND_API_KEY ) && str_starts_with( MAQWI_RESEND_API_KEY, 're_' ) && strlen( MAQWI_RESEND_API_KEY ) > 15
        && defined( 'MAQWI_TRANSACTIONAL_FROM' ) && is_email( MAQWI_TRANSACTIONAL_FROM );
}

/** Report the active wp_mail transport without exposing settings or claiming delivery. */
function maqwi_transactional_mail_status() {
    if ( ! function_exists( 'wp_mail' ) ) { return 'Transport unavailable'; }
    $source = ( new ReflectionFunction( 'wp_mail' ) )->getFileName();
    if ( $source && wp_normalize_path( $source ) === wp_normalize_path( WP_PLUGIN_DIR . '/resend/wp-mail.php' )
        && is_callable( array( 'Resend', 'get_api_key' ) ) && is_callable( array( 'Resend', 'get_from_address' ) ) ) {
        $key = Resend::get_api_key();
        return is_string( $key ) && strlen( $key ) > 3 && str_starts_with( $key, 're_' ) && is_email( Resend::get_from_address() )
            ? 'Resend API configured; verify inbox delivery'
            : 'Resend API settings incomplete; check Settings → Resend';
    }
    if ( $source && wp_normalize_path( $source ) === wp_normalize_path( ABSPATH . WPINC . '/pluggable.php' )
        && maqwi_legacy_smtp_configured() ) {
        return 'Store Core SMTP configured; verify inbox delivery';
    }
    return 'Mail transport requires verification; check the active integration and inbox delivery';
}

function maqwi_transactional_mail_configured() {
    return in_array( maqwi_transactional_mail_status(), array(
        'Resend API configured; verify inbox delivery',
        'Store Core SMTP configured; verify inbox delivery',
    ), true );
}

add_action( 'phpmailer_init', function ( $mailer ) {
    if ( ! maqwi_legacy_smtp_configured() ) { return; }
    $mailer->isSMTP();
    $mailer->Host = 'smtp.resend.com';
    $mailer->Port = 587;
    $mailer->SMTPSecure = 'tls';
    $mailer->SMTPAutoTLS = true;
    $mailer->SMTPAuth = true;
    $mailer->Username = 'resend';
    $mailer->Password = MAQWI_RESEND_API_KEY;
    $mailer->SMTPDebug = 0;
    $mailer->Timeout = 15;
    // Certificate validation uses PHPMailer's secure defaults; never override SMTPOptions.
    $mailer->setFrom( MAQWI_TRANSACTIONAL_FROM, 'Maqwi Organics', false );
}, 20 );

add_filter( 'wp_mail_from', function ( $address ) { return maqwi_legacy_smtp_configured() ? MAQWI_TRANSACTIONAL_FROM : $address; } );
add_filter( 'wp_mail_from_name', function ( $name ) { return maqwi_legacy_smtp_configured() ? 'Maqwi Organics' : $name; } );

add_action( 'admin_notices', function () {
    if ( ! current_user_can( 'manage_woocommerce' ) || maqwi_transactional_mail_configured() ) { return; }
    echo '<div class="notice notice-warning"><p><strong>Maqwi email setup:</strong> ' . esc_html( maqwi_transactional_mail_status() ) . '.</p></div>';
} );
