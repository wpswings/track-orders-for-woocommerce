<?php
/**
 * Track order page: shown when the requested order does not exist.
 *
 * Included (and followed by a `return`) by the track order templates when the order
 * number in the URL or the submitted form is numeric but no order with that id exists,
 * so the templates never try to load a missing order (which throws a fatal error).
 *
 * @version  1.2.9
 * @package  Woocommece_Order_Tracker/template
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( get_current_user_id() > 0 ) {
	$wps_tofw_not_found_back_url = get_permalink( get_option( 'woocommerce_myaccount_page_id' ) );
} else {
	$wps_tofw_not_found_pages    = get_option( 'wps_tofw_tracking_page' );
	$wps_tofw_not_found_back_url = isset( $wps_tofw_not_found_pages['pages']['wps_guest_track_order_page'] ) ? get_permalink( $wps_tofw_not_found_pages['pages']['wps_guest_track_order_page'] ) : '';
}

$wps_tofw_not_found_message = esc_html__( 'Order not found. Please check the order number and try again.', 'track-orders-for-woocommerce' );
if ( ! empty( $wps_tofw_not_found_back_url ) ) {
	$wps_tofw_not_found_message .= ' <a href="' . esc_url( $wps_tofw_not_found_back_url ) . '">' . esc_html__( 'Click Here', 'track-orders-for-woocommerce' ) . '</a>';
}

/**
 * Filter the message shown on the track order page when the order does not exist.
 *
 * @since 1.2.9
 * @param string $wps_tofw_not_found_message Message HTML.
 */
$wps_tofw_not_found_message = apply_filters( 'wps_tofw_track_order_not_found_message', $wps_tofw_not_found_message );

Wps_Tofw_Theme_Compat::header( 'shop' );

/**
 * Add content.
 *
 * @since 1.0.0
 */
do_action( 'woocommerce_before_main_content' );
?>
<div class="wps-tofw-order-tracking-section wps-tofw-order-not-found">
	<div class="woocommerce-info wps_tofw_order_not_found" role="alert"><?php echo wp_kses_post( $wps_tofw_not_found_message ); ?></div>
</div>
<?php
/**
 * Add content.
 *
 * @since 1.0.0
 */
do_action( 'woocommerce_after_main_content' );
Wps_Tofw_Theme_Compat::footer( 'shop' );
