
// Sales readiness is a native administrator-only screen. No changes on page load.
add_action( 'admin_menu', function () {
    add_submenu_page( 'woocommerce', 'Maqwi sales readiness', 'Maqwi sales readiness', 'manage_options', 'maqwi-sales-readiness', 'maqwi_sales_readiness_screen' );
}, 90 );

function maqwi_sales_site_matches() {
    return 'https://maqwiorganics.com' === untrailingslashit( home_url() );
}

function maqwi_sales_readiness_screen() {
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Access denied.' ); }
    echo '<div class="wrap"><h1>Maqwi sales readiness</h1><p>Configuration evidence only. Public ordering and payments are not approved by this screen.</p>';
    $rows = array(
        'Order guard' => maqwi_brand_launch_mode() ? 'ACTIVE' : 'NOT ACTIVE — stop release',
        'Business setup revision' => get_option( 'maqwi_business_setup_release', 'not applied' ),
        'Prior attempt lock' => get_option( 'maqwi_business_setup_lock' ) ? 'LOCKED — review required' : 'none',
        'Currency' => get_option( 'woocommerce_currency' ),
        'Taxes enabled' => get_option( 'woocommerce_calc_taxes' ),
        'Selling countries' => implode( ', ', (array) get_option( 'woocommerce_specific_allowed_countries', array() ) ),
        'Shipping countries' => implode( ', ', (array) get_option( 'woocommerce_specific_ship_to_countries', array() ) ),
        'Global stock management' => get_option( 'woocommerce_manage_stock' ),
        'COD enabled in settings' => get_option( 'woocommerce_cod_settings', array() )['enabled'] ?? 'no',
        'Transactional sender configuration' => function_exists( 'maqwi_transactional_mail_status' ) ? maqwi_transactional_mail_status() : 'Verify active mail transport and inbox delivery',
    );
    echo '<table class="widefat striped"><tbody>';
    foreach ( $rows as $name => $value ) { echo '<tr><th>' . esc_html( $name ) . '</th><td>' . esc_html( (string) $value ) . '</td></tr>'; }
    echo '</tbody></table><h2>Current catalogue</h2><table class="widefat striped"><thead><tr><th>Product / variant</th><th>Regular price (PKR)</th><th>Managed stock ID</th><th>Quantity</th><th>Status / backorders</th></tr></thead><tbody>';
    foreach ( maqwi_approved_business_catalogue() as $slug => $expected ) {
        $p = wc_get_product( $expected['id'] );
        if ( ! $p || $p->get_slug() !== $slug ) { echo '<tr><td colspan="5">' . esc_html( $slug . ': identity mismatch' ) . '</td></tr>'; continue; }
        $products = array( $p );
        foreach ( $p->get_children() as $id ) { $v = wc_get_product( $id ); if ( $v && 'publish' === $v->get_status() ) { $products[] = $v; } }
        foreach ( $products as $v ) {
            $stock_id = $v->get_stock_managed_by_id();
            $stock = wc_get_product( $stock_id );
            $cells = array( $v->get_name() . ' (#' . $v->get_id() . ')', $v->get_regular_price(), $stock_id, $stock ? $stock->get_stock_quantity() : '', $v->get_stock_status() . ' / ' . $v->get_backorders() );
            echo '<tr>'; foreach ( $cells as $cell ) { echo '<td>' . esc_html( (string) $cell ) . '</td>'; } echo '</tr>';
        }
    }
    echo '</tbody></table><h2>Shipping zones</h2><table class="widefat striped"><thead><tr><th>Zone / ID</th><th>Locations</th><th>Method / instance</th><th>Enabled</th><th>Cost</th></tr></thead><tbody>';
    $zones = WC_Shipping_Zones::get_zones();
    $zones[] = array( 'zone_id' => 0 );
    foreach ( $zones as $entry ) {
        $zone = new WC_Shipping_Zone( $entry['zone_id'] );
        $locations = array_map( function ( $loc ) { return $loc->type . ':' . $loc->code; }, $zone->get_zone_locations() );
        foreach ( $zone->get_shipping_methods() as $method ) {
            echo '<tr>'; foreach ( array( $zone->get_zone_name() . ' (#' . $zone->get_id() . ')', implode( ', ', $locations ), $method->id . ' (#' . $method->get_instance_id() . ')', $method->enabled, $method->get_option( 'cost', '' ) ) as $cell ) { echo '<td>' . esc_html( (string) $cell ) . '</td>'; } echo '</tr>';
        }
    }
    echo '</tbody></table><h2>One-time approved setup</h2>';
    if ( MAQWI_BUSINESS_RELEASE === get_option( 'maqwi_business_setup_release' ) ) {
        echo '<p>Already applied. Opening quantities must not be reset.</p>';
    } elseif ( get_option( 'maqwi_business_setup_lock' ) ) {
        echo '<p>Prior attempt locked. Review backup and records; do not replay.</p>';
    } else {
        try {
            if ( ! maqwi_sales_site_matches() ) { throw new RuntimeException( 'Expected the official HTTPS storefront at maqwiorganics.com.' ); }
            maqwi_business_setup_preflight();
            echo '<p>Preflight passed. Take and verify a fresh full backup before applying. This uses the existing fixed business setup and keeps orders closed.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="maqwi_apply_sales_readiness">';
            wp_nonce_field( 'maqwi_apply_sales_readiness' );
            echo '<label><input type="checkbox" name="backup_verified" value="yes" required> I have verified the fresh full backup and reviewed the opening inventory.</label>';
            submit_button( 'Apply approved catalogue and shipping — keep orders closed' );
            echo '</form>';
        } catch ( Throwable $e ) { echo '<p>Preflight did not pass: ' . esc_html( $e->getMessage() ) . '</p>'; }
    }
    if ( isset( $_GET['maqwi_result'] ) ) { echo '<p>Setup request returned. Review the current catalogue and release status above.</p>'; }
    echo '<p>Checkout, stock concurrency, backup restoration, email delivery and launch approval require separate evidence.</p></div>';
}

add_action( 'admin_post_maqwi_apply_sales_readiness', function () {
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Access denied.' ); }
    check_admin_referer( 'maqwi_apply_sales_readiness' );
    if ( 'yes' !== ( $_POST['backup_verified'] ?? '' ) || ! maqwi_sales_site_matches() || ! maqwi_brand_launch_mode() ) { wp_die( 'Launch guard, site or backup confirmation missing.' ); }
    try { maqwi_apply_approved_business_setup(); }
    catch ( Throwable $e ) { wp_die( esc_html( 'Setup stopped: ' . $e->getMessage() ) ); }
    wp_safe_redirect( admin_url( 'admin.php?page=maqwi-sales-readiness&maqwi_result=1' ) );
    exit;
} );
