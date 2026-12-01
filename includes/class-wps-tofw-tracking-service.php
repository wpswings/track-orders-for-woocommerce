<?php
/**
 * Shared tracking save routine.
 *
 * Used by the manual "Shipping Services" order metabox and by the
 * shipping-plugin auto import integrations, so both follow the same path
 * (order meta + tracking email + action hook).
 *
 * @link       https://wpswings.com/
 * @since      1.3.0
 *
 * @package    Track_Orders_For_Woocommerce
 * @subpackage Track_Orders_For_Woocommerce/includes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPS_TOFW_Tracking_Service' ) ) {

	/**
	 * Saves a shipping service + tracking number on an order.
	 *
	 * @since 1.3.0
	 */
	class WPS_TOFW_Tracking_Service {

		/**
		 * Save the shipping service and tracking number on an order.
		 *
		 * When a shipping service is given the tracking email is sent (once per
		 * order, same as the manual flow).
		 *
		 * @since 1.3.0
		 * @param WC_Order|int $order           Order object or ID.
		 * @param string       $service         Shipping service key (e.g. fedex, usps).
		 * @param string       $tracking_number Tracking number.
		 * @param array        $args            Extra context. Keys: source (manual|integration id).
		 * @return bool True when saved.
		 */
		public static function save_tracking( $order, $service, $tracking_number, $args = array() ) {
			$order = ( $order instanceof WC_Order ) ? $order : wc_get_order( $order );
			if ( ! $order ) {
				return false;
			}

			$service         = sanitize_text_field( (string) $service );
			$tracking_number = sanitize_text_field( (string) $tracking_number );
			$args            = wp_parse_args( $args, array( 'source' => 'manual' ) );

			if ( '' === $tracking_number ) {
				return false;
			}

			if ( '' !== $service ) {
				$order->update_meta_data( 'wps_tofw_selected_shipping_service', $service );
				// Carrier display name (e.g. unknown carriers from shipping plugins); empty for manual saves.
				if ( ! empty( $args['carrier_name'] ) ) {
					$order->update_meta_data( 'wps_tofw_selected_shipping_service_label', sanitize_text_field( (string) $args['carrier_name'] ) );
				} else {
					$order->delete_meta_data( 'wps_tofw_selected_shipping_service_label' );
				}
			}
			$order->update_meta_data( 'wps_tofw_package_tracking_number', $tracking_number );
			$order->save();

			if ( '' !== $service ) {
				self::maybe_send_tracking_email( $order );
			}

			/**
			 * Fires after a tracking number has been saved on an order.
			 *
			 * @since 1.3.0
			 * @param WC_Order $order           Order.
			 * @param string   $service         Shipping service key.
			 * @param string   $tracking_number Tracking number.
			 * @param array    $args            Context (source etc.).
			 */
			do_action( 'wps_tofw_tracking_saved', $order, $service, $tracking_number, $args );

			return true;
		}

		/**
		 * Send the tracking email to the customer if it has not been sent yet.
		 *
		 * Moved from Track_Orders_For_Woocommerce_Admin::wps_tofw_save_shipping_services_meta().
		 *
		 * @since 1.3.0
		 * @param WC_Order $order Order.
		 * @return void
		 */
		public static function maybe_send_tracking_email( $order ) {
			if ( 1 === (int) $order->get_meta( 'wps_tofw_tracking_id_sent', true ) ) {
				return;
			}

			$headers = array( 'Content-Type: text/html; charset=UTF-8' );
			$to      = $order->get_billing_email();

			if ( class_exists( 'Track_Orders_For_Woocommerce_Tracking_Service' ) ) {
				// Same e-mail as the CSV import / REST API: "Your order #N has shipped" with carrier and tracking link.
				$shipment = Track_Orders_For_Woocommerce_Tracking_Service::get_current_shipment( $order );
				$subject  = Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_email_subject( $order, $shipment );

				/** This filter is documented in includes/class-track-orders-for-woocommerce-tracking-service.php */
				$message = apply_filters( 'wps_tofw_tracking_added_email_body', Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_email_html( $order, $shipment ), $order, $shipment );
			} else {
				$subject = sprintf(
					/* translators: %s: order number */
					__( 'Your order #%s has shipped', 'track-orders-for-woocommerce' ),
					$order->get_order_number()
				);
				$message = '<html><body><p>' . esc_html( $subject ) . '</p><p>' . esc_html__( 'Tracking number', 'track-orders-for-woocommerce' ) . ': ' . esc_html( $order->get_meta( 'wps_tofw_package_tracking_number', true ) ) . '</p></body></html>';
			}

			wc_mail( $to, $subject, $message, $headers );

			$order->update_meta_data( 'wps_tofw_tracking_id_sent', 1 );
			$order->save();
		}
	}
}
