<?php
/**
 * Plugin Name: Maqwi transactional mail relay
 * Description: Routes authorized WooCommerce mail through the private, fixed-destination Resend relay.
 */
defined( 'ABSPATH' ) || exit;

add_filter( 'pre_wp_mail', static function ( $previous, $mail ) {
    $test = defined( 'WP_CLI' ) && WP_CLI && getenv( 'MAQWI_RESEND_SIMULATOR' ) === '1';
    if ( ! $test && ! is_file( '/etc/maqwi-mail-live' ) ) {
        return $previous;
    }

    $to = is_array( $mail['to'] ) ? $mail['to'] : explode( ',', $mail['to'] );
    $to = array_map( 'trim', $to );
    if ( ( $test && [ 'delivered@resend.dev' ] !== $to ) || ! empty( $mail['attachments'] ) ) {
        return false;
    }

    $format = 'text';
    $reply_to = '';
    foreach ( (array) $mail['headers'] as $headers ) {
        foreach ( preg_split( '/\r?\n/', $headers, -1, PREG_SPLIT_NO_EMPTY ) as $header ) {
            if ( preg_match( '/^Content-Type:\s*text\/html\b/i', $header ) ) {
                $format = 'html';
            }
            if ( preg_match( '/^Reply-To:\s*(?:[^<>]*<)?([^<>\s]+@[^<>\s]+)>?\s*$/i', $header, $match ) ) {
                $reply_to = $match[1];
            }
            if ( preg_match( '/^(?:Cc|Bcc):/i', $header ) ) {
                return false;
            }
        }
    }
    $payload = wp_json_encode( [
        'test' => $test,
        'to' => $to,
        'subject' => $mail['subject'],
        'body' => $mail['message'],
        'format' => $format,
        'reply_to' => $reply_to,
    ] );
    if ( ! $payload || strlen( $payload ) >= 512 * 1024 ) {
        return false;
    }

    $socket = @stream_socket_client( 'unix:///run/maqwi-resend.sock', $error, $description, 2 );
    if ( ! $socket ) {
        return false;
    }

    stream_set_timeout( $socket, 15 );
    $frame = $payload . "\n";
    $offset = 0;
    while ( $offset < strlen( $frame ) ) {
        $written = fwrite( $socket, substr( $frame, $offset ) );
        if ( ! $written ) {
            fclose( $socket );
            return false;
        }
        $offset += $written;
    }
    $reply = json_decode( (string) fgets( $socket, 1024 ), true );
    fclose( $socket );
    return true === ( $reply['accepted'] ?? false );
}, PHP_INT_MAX, 2 );
