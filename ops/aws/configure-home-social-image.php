<?php
/** Reuse the existing Maqwi collection banner as the Rank Math homepage share image. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'RANK_MATH_VERSION' ) ) {
    exit( 1 );
}

$attachment_id = (int) get_option( 'maqwi_collection_banner' );
$image = wp_get_attachment_image_src( $attachment_id, 'full' );
if ( ! $image || get_post_type( $attachment_id ) !== 'attachment' ||
    'maqwiorganics.com' !== wp_parse_url( $image[0], PHP_URL_HOST ) ||
    'https' !== wp_parse_url( $image[0], PHP_URL_SCHEME ) ) {
    WP_CLI::error( 'The existing collection banner is unavailable on the official HTTPS domain.' );
}

$options = (array) get_option( 'rank-math-options-titles', [] );
$options['homepage_facebook_image_id'] = $attachment_id;
$options['homepage_facebook_image'] = $image[0];
update_option( 'rank-math-options-titles', $options );
WP_CLI::success( 'Rank Math homepage share image uses the existing collection banner.' );
