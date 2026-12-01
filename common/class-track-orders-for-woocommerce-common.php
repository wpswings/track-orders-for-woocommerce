<?php
/**
 * The common functionality of the plugin.
 *
 * @link       https://wpswings.com/
 * @since      1.0.0
 *
 * @package    Track_Orders_For_Woocommerce
 * @subpackage Track_Orders_For_Woocommerce/common
 */

use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * The common functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the common stylesheet and JavaScript.
 * namespace track_orders_for_woocommerce_common.
 *
 * @package    Track_Orders_For_Woocommerce
 * @subpackage Track_Orders_For_Woocommerce/common
 */
class Track_Orders_For_Woocommerce_Common {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string $plugin_name       The name of the plugin.
	 * @param      string $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
	}

	/**
	 * Register the stylesheets for the common side of the site.
	 *
	 * @since    1.0.0
	 */
	public function tofw_common_enqueue_styles() {
		wp_enqueue_style( $this->plugin_name . 'common', TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL . 'common/css/track-orders-for-woocommerce-common.css', array(), $this->version, 'all' );
	}

	/**
	 * Register the JavaScript for the common side of the site.
	 *
	 * @since    1.0.0
	 */
	public function tofw_common_enqueue_scripts() {
		 wp_register_script( $this->plugin_name . 'common', TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL . 'common/js/track-orders-for-woocommerce-common.js', array( 'jquery' ), $this->version, false );
		wp_localize_script(
			$this->plugin_name . 'common',
			'tofw_common_param',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( 'tofw_common_param_nonce' ),
				'order_mismatch_message' => __( 'The order id and email you provided do not match. Please try again.', 'track-orders-for-woocommerce' ),
			)
		);
		wp_enqueue_script( $this->plugin_name . 'common' );
	}

	/**
	 * Function to return template.
	 *
	 * @param string $template is a path.
	 * @return string
	 */
	public function wps_tofw_include_track_order_page( $template ) {
		$selected_template = get_option( 'wps_tofw_activated_template' );
		$wps_tofw_google_map_setting = get_option( 'wps_tofw_trackorder_with_google_map', false );
		$wps_tofw_enable_track_order_feature = get_option( 'tofw_enable_track_order', 'no' );
		$status_name = '';
		$template_paths = array(
			'template1' => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-track-order-myaccount-page-template1.php',
			'template2' => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-track-order-myaccount-page-template2.php',
			'template3' => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-track-order-myaccount-page-template3.php',
		);

		if ( defined( 'TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_DIR_PATH' ) ) {
			$template_paths['template4'] = TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_DIR_PATH . 'template/wps-track-order-myaccount-page-template4.php';
			$template_paths['newtemplate1'] = TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_DIR_PATH . 'template/wps-track-order-myaccount-page-newtemplate1.php';
			$template_paths['newtemplate2'] = TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_DIR_PATH . 'template/wps-track-order-myaccount-page-newtemplate2.php';
			$template_paths['newtemplate3'] = TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_DIR_PATH . 'template/wps-track-order-myaccount-page-newtemplate3.php';
			$template_paths['template8'] = TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_DIR_PATH . 'template/wps-track-order-myaccount-page-template8.php';
		}

		if ( 'on' != $wps_tofw_enable_track_order_feature ) {
			return $template;
		}
		if ( 'on' == $wps_tofw_enable_track_order_feature && 'on' == $wps_tofw_google_map_setting ) {
			$wps_tofw_pages = get_option( 'wps_tofw_tracking_page' );
			$page_id = $wps_tofw_pages['pages']['wps_track_order_page'];
			if ( is_page( $page_id ) ) {
				$new_template = TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-map-new-template.php';
				$template = $new_template;
			}
		} else {

			$wps_tofw_pages = get_option( 'wps_tofw_tracking_page', false );
			$page_id = $wps_tofw_pages['pages']['wps_track_order_page'];
			if ( is_page( $page_id ) ) {
				if ( ' ' != $selected_template && null != $selected_template ) {

					$path = '';
					$link_array = explode( '?', isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
					if ( empty( $link_array[ count( $link_array ) - 1 ] ) ) {
						$order_id = $link_array[ count( $link_array ) - 2 ];
					} else {
						$order_id = $link_array[ count( $link_array ) - 1 ];
					}
					$order = wc_get_order( $order_id );

					if ( ! $order ) {
						// A numeric order number that does not exist gets a friendly "Order not found" page.
						if ( is_numeric( $order_id ) ) {
							return TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-tofw-order-not-found.php';
						}
						return $template;
					}
					// Retrieve the order status.
					$status_slug = $order->get_status();
					$order_statuses = wc_get_order_statuses();
					if ( isset( $order_statuses[ 'wc-' . $status_slug ] ) ) {
						$status_name = $order_statuses[ 'wc-' . $status_slug ];
					}

					// Retrieve the mapping from the options table.
					$status_template_mapping = get_option( 'wps_tofw_new_custom_template', array() );

					// Check if the retrieved data is valid.
					if ( is_array( $status_template_mapping ) ) {
						$current_order_status = $status_name; // Replace this with your dynamic order status.
						$template1 = false; // Initialize the template variable.

						// Loop through the mapping to find the matching template.
						foreach ( $status_template_mapping as $mapping ) {
							if ( isset( $mapping[ $current_order_status ] ) ) {
								$template1 = $mapping[ $current_order_status ]; // Assign the matched template.
								break; // Exit the loop after finding the match.
							}
						}
					}

					$found = false;
					foreach ( $status_template_mapping as $sub_array ) {
						if ( array_key_exists( $status_name, $sub_array ) ) {
							$found = true;
							break; // Exit loop once the key is found.
						}
					}

					if ( $found ) {
						if ( ! isset( $template_paths[ $template1 ] ) ) {
							$template1 = 'template1';
						}
						$template = $template_paths[ $template1 ];
					} else {
						if ( ! isset( $template_paths[ $selected_template ] ) ) {
							$selected_template = 'template1';
						}

						$template = $template_paths[ $selected_template ];
					}
				} else {
					$template = $template_paths['template1'];
				}
			}
		}

		return $template;
	}


	/**
	 * Function to set timing if order status.
	 *
	 * @param int    $order_id is id of order.
	 * @param string $old_status is old status.
	 * @param string $new_status is  current status.
	 * @return void
	 */
	public function wps_tofw_track_order_status( $order_id, $old_status, $new_status ) {

		$old_status = 'wc-' . $old_status;
		$new_status = 'wc-' . $new_status;
		$wps_tofw_email_notifier = get_option( 'wps_tofw_email_notifier', 'no' );
		$order = new WC_Order( $order_id );
		if ( version_compare( WC()->version, '3.0.0', '<' ) ) {
			$wps_date_on_order_change = $order->modified_date;
		} else {
			$change_order_status = $order->get_data()['status'];

			$date_on_order_change = $order->get_data();

			$wps_date_on_order_change = $date_on_order_change['date_modified']->format( 'd F, Y H:i' );
		}
		$wps_modified_date = $wps_date_on_order_change;

		$wps_status_change_time = array();
		$wps_status_change_time_temp = array();

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			// HPOS usage is enabled.
			$wps_status_change_time = $order->get_meta( 'wps_track_order_onchange_time', true );
			$wps_status_change_time_temp = $order->get_meta( 'wps_track_order_onchange_time_temp', true );
			$wps_status_change_time_template2 = $order->get_meta( 'wps_track_order_onchange_time_template', true );
		} else {
			$wps_status_change_time = get_post_meta( $order_id, 'wps_track_order_onchange_time', true );
			$wps_status_change_time_temp = get_post_meta( $order_id, 'wps_track_order_onchange_time_temp', true );
			$wps_status_change_time_template2 = get_post_meta( $order_id, 'wps_track_order_onchange_time_template', true );
		}

		$order_index = 'wc-' . $change_order_status;
		if ( is_array( $wps_status_change_time_temp ) && ! empty( $wps_status_change_time_temp ) ) {
			if ( is_array( $wps_status_change_time_temp ) ) {

				$wps_status_change_time[ $order_index ] = $wps_modified_date;
			}
		} else {
			$wps_status_change_time = array();
			if ( is_array( $wps_status_change_time ) ) {

				$wps_status_change_time[ $order_index ] = $wps_modified_date;
			}
		}
		if ( is_array( $wps_status_change_time_temp ) && ! empty( $wps_status_change_time_temp ) ) {

			$wps_status_change_time_temp[ $order_index ] = $wps_modified_date;
		} else {
			$wps_status_change_time_temp = array();
			if ( is_array( $wps_status_change_time_temp ) ) {

				$wps_status_change_time_temp[ $order_index ] = $wps_modified_date;
			}
		}
		if ( is_array( $wps_status_change_time_template2 ) && ! empty( $wps_status_change_time_template2 ) ) {

			$wps_status_change_time_template2[][ $order_index ] = $wps_modified_date;
		} else {
			$wps_status_change_time_template2 = array();
			$wps_status_change_time_template2[][ $order_index ] = $wps_modified_date;
		}
		$statuses = wc_get_order_statuses();

		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			// HPOS usage is enabled.
			$wps_track_order_status = $order->get_meta( 'wps_track_order_status', true );
		} else {
			$wps_track_order_status = get_post_meta( $order_id, 'wps_track_order_status', true );
		}

		if ( is_array( $wps_track_order_status ) && ! empty( $wps_track_order_status ) ) {
			$c = count( $wps_track_order_status );
			if ( $wps_track_order_status[ $c - 1 ] === $old_status ) {

				if ( in_array( $new_status, $wps_track_order_status ) ) {

					$key = array_search( $new_status, $wps_track_order_status );
					unset( $wps_track_order_status[ $key ] );
					$wps_track_order_status = array_values( $wps_track_order_status );
				}

				$wps_track_order_status[] = $new_status;

				if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
					// HPOS usage is enabled.
					$order->update_meta_data( 'wps_track_order_status', $wps_track_order_status );
					$order->update_meta_data( 'wps_track_order_onchange_time', $wps_status_change_time );
					$order->update_meta_data( 'wps_track_order_onchange_time_temp', $wps_status_change_time_temp );
					$order->update_meta_data( 'wps_track_order_onchange_time_template', $wps_status_change_time_template2 );
					$order->save();
				} else {
					update_post_meta( $order_id, 'wps_track_order_status', $wps_track_order_status );
					update_post_meta( $order_id, 'wps_track_order_onchange_time', $wps_status_change_time );
					update_post_meta( $order_id, 'wps_track_order_onchange_time_temp', $wps_status_change_time_temp );
					update_post_meta( $order_id, 'wps_track_order_onchange_time_template', $wps_status_change_time_template2 );
				}
			} else {

				$wps_track_order_status[] = $old_status;
				$wps_track_order_status[] = $new_status;

				if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
					// HPOS usage is enabled.
					$order->update_meta_data( 'wps_track_order_status', $wps_track_order_status );
					$order->update_meta_data( 'wps_track_order_onchange_time', $wps_status_change_time );
					$order->update_meta_data( 'wps_track_order_onchange_time_temp', $wps_status_change_time_temp );
					$order->update_meta_data( 'wps_track_order_onchange_time_template', $wps_status_change_time_template2 );
					$order->save();
				} else {
					update_post_meta( $order_id, 'wps_track_order_status', $wps_track_order_status );
					update_post_meta( $order_id, 'wps_track_order_onchange_time', $wps_status_change_time );
					update_post_meta( $order_id, 'wps_track_order_onchange_time_temp', $wps_status_change_time_temp );
					update_post_meta( $order_id, 'wps_track_order_onchange_time_template', $wps_status_change_time_template2 );
				}
			}
		} else {

			$wps_status_change_time = array();
			$wps_status_change_time_temp = array();
			$wps_status_change_time_template2 = array();
			$wps_track_order_status = array();
			$wps_track_order_status[] = $old_status;
			$wps_track_order_status[] = $new_status;

			if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
				// HPOS usage is enabled.
				$order->update_meta_data( 'wps_track_order_status', $wps_track_order_status );
				$order->update_meta_data( 'wps_track_order_onchange_time', $wps_status_change_time );
				$order->update_meta_data( 'wps_track_order_onchange_time_temp', $wps_status_change_time_temp );
				$order->update_meta_data( 'wps_track_order_onchange_time_template', $wps_status_change_time_template2 );
				$order->save();
			} else {
				update_post_meta( $order_id, 'wps_track_order_status', $wps_track_order_status );
				update_post_meta( $order_id, 'wps_track_order_onchange_time', $wps_status_change_time );
				update_post_meta( $order_id, 'wps_track_order_onchange_time_temp', $wps_status_change_time_temp );
				update_post_meta( $order_id, 'wps_track_order_onchange_time_template', $wps_status_change_time_template2 );
			}
		}

		$wps_pro_is_active = true;
		if ( 'on' == $wps_tofw_email_notifier && 'wc-completed' != $new_status ) {
			if ( version_compare( WC()->version, '3.0.0', '<' ) ) {
				$order_id = $order->id;
				$headers = array();
				$headers[] = 'Content-Type: text/html; charset=UTF-8';
				if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
					// HPOS usage is enabled.
					$fname = $order->get_meta( '_billing_first_name', true );
					$lname = $order->get_meta( '_billing_last_name', true );
					$to = $order->get_meta( '_billing_email', true );
				} else {
					$fname = get_post_meta( $order_id, '_billing_first_name', true );
					$lname = get_post_meta( $order_id, '_billing_last_name', true );
					$to = get_post_meta( $order_id, '_billing_email', true );
				}

				$subject = __( 'Your Order Status for Order #', 'track-orders-for-woocommerce' ) . $order_id;
				$message = __( 'Your Order Status is ', 'track-orders-for-woocommerce' ) . $statuses[ $new_status ];
				$mail_header = __( 'Current Order Status is ', 'track-orders-for-woocommerce' ) . $statuses[ $new_status ];
				$mail_footer = '';
			} else {
				$headers = array();
				$headers[] = 'Content-Type: text/html; charset=UTF-8';
				$wps_all_data = $order->get_data();
				$billing_address = $wps_all_data['billing'];
				$shipping_address = $wps_all_data['shipping'];
				$to = $billing_address['email'];
				$subject = __( 'Your Order Status for Order #', 'track-orders-for-woocommerce' ) . $order_id;
				$message = __( 'Your Order Status is ', 'track-orders-for-woocommerce' ) . $statuses[ $new_status ];
				$mail_header = __( 'Current Order Status is ', 'track-orders-for-woocommerce' ) . $statuses[ $new_status ];
				$mail_footer = '';
			}
			if ( $wps_pro_is_active ) {
				$wps_mail_template = get_option( 'tofw_invoice_template' );
				if ( 'template_1' == $wps_mail_template ) {
					$message = '<html>
					<body>
					<style>
						body {
							box-shadow: 2px 2px 10px #ccc;
							color: #333;
							font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
							margin: 40px auto;
							max-width: 700px;
							padding: 30px;
							width: 100%;
							background-color: #f8f9fa;
						}
					
						h2 {
							font-size: 28px;
							margin-top: 0;
							color: #fff;
							padding: 20px;
							background-color: #343a40;
							text-align: center;
						}
					
						h4 {
							color: #343a40;
							font-size: 18px;
							margin-bottom: 10px;
						}
					
						.content {
							padding: 0 20px;
						}
					
						.Customer-detail ul li p {
							margin: 0;
						}
					
						.details .Shipping-detail,
						.details .Billing-detail {
							display: inline-block;
							width: 48%;
							vertical-align: top;
						}
					
						.details .Shipping-detail ul li,
						.details .Billing-detail ul li {
							list-style-type: none;
							margin: 0;
							padding: 5px 0;
						}
					
						table, td, th {
							border: 1px solid #ccc;
							padding: 10px;
							text-align: left;
						}
					
						table {
							border-collapse: collapse;
							width: 100%;
							margin-bottom: 20px;
						}
					
						.info {
							display: inline-block;
						}
					
						.bold {
							font-weight: bold;
						}
					
						.footer {
							margin-top: 30px;
							text-align: center;
							color: #6c757d;
							font-size: 12px;
						}
					
						dl.variation dd {
							font-size: 12px;
							margin: 0;
						}
					</style>
					
					<div style="padding: 20px; background-color:#343a40;color: #fff; font-size: 24px; font-weight: 300; text-align: center;" class="header">
						' . $mail_header . '
					</div>       
					
					<div class="content">
						<h4>' . sprintf( /* translators: %s: order ID. */ esc_html__( 'Order #%s', 'track-orders-for-woocommerce' ), $order_id ) . '</h4>
						<table>
							<thead>
								<tr>
									<th>' . __( 'Product', 'track-orders-for-woocommerce' ) . '</th>
									<th>' . __( 'Quantity', 'track-orders-for-woocommerce' ) . '</th>
									<th>' . __( 'Price', 'track-orders-for-woocommerce' ) . '</th>
								</tr>
							</thead>
							<tbody>';

					$order = new WC_Order( $order_id );
					$total = 0;
					foreach ( $order->get_items() as $item_id => $item ) {
						$product = apply_filters( 'woocommerce_order_item_product', $item->get_product(), $item );
						$item_meta = new WC_Order_Item_Meta( $item, $product );
						$item_meta_html = $item_meta->display( true, true );
						$wps_billing_phone = OrderUtil::custom_orders_table_usage_is_enabled() ? $order->get_meta( '_billing_phone', true ) : get_post_meta( $order->id, '_billing_phone', true );

						$taxes = $item->get_taxes();

						// Loop through each tax class.
						foreach ( $taxes as $tax_class => $tax ) {
							// Add tax amount to total tax.
							$total_tax += array_sum( $tax );
						}

						$message .= '<tr>
							<td>' . $item['name'] . '<br><small>' . $item_meta_html . '</small></td>
							<td>' . $item['qty'] . '</td>
							<td>' . wc_price( $product->get_price() ) . '</td>
						</tr>';

						$total += $product->get_price() * $item['qty'];
					}

					foreach ( $order->get_order_item_totals() as $key => $total ) {

						$message .= '<tr>
						<th colspan = "2">' . esc_html( $total['label'] ) . '</th><td>' . wp_kses_post( $total['value'] ) . '</td></tr>';
					}

					$message .= '
					</tbody>
					</table>
					</div>';

					$message .= '<div class="footer">
						&copy; ' . gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) . ' Your Company. All rights reserved.
					</div>
					</body>
					</html>';
				} elseif ( 'template_2' == $wps_mail_template ) {
					// 2nd Email notification template.
					$message = '<html>
						<body>
						<style>
							body {
								font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
								background-color: #f4f4f4;
								margin: 0;
								padding: 0;
								width: 100%;
							}

							.container {
								max-width: 700px;
								margin: 40px auto;
								background-color: #fff;
								box-shadow: 0 4px 8px rgba(0,0,0,0.1);
								overflow: hidden;
								border-radius: 8px;
							}

							.header {
								background-color: #4a90e2;
								color: #fff;
								text-align: center;
								padding: 20px 0;
								font-size: 24px;
								font-weight: bold;
							}

							.content {
								padding: 20px;
							}

							.content h4 {
								color: #333;
								font-size: 20px;
								margin-bottom: 20px;
							}

							.order-details {
								background-color: #f9f9f9;
								padding: 20px;
								border-radius: 8px;
							}

							.order-details table {
								width: 100%;
								border-collapse: collapse;
								margin-bottom: 20px;
							}

							.order-details th, .order-details td {
								padding: 12px;
								text-align: left;
								border-bottom: 1px solid #ddd;
							}

							.order-details th {
								background-color: #e9ecef;
								font-weight: bold;
							}

							.order-details .total {
								font-size: 18px;
								font-weight: bold;
								text-align: right;
							}

							.qr-code {
								text-align: center;
								margin: 20px 0;
							}

							.qr-code img {
								width: 150px;
								height: 150px;
							}

							.footer {
								background-color: #4a90e2;
								color: #fff;
								text-align: center;
								padding: 10px 0;
								font-size: 12px;
							}
						</style>

						<div class="container">
							<div class="header">
								' . $mail_header . '
							</div>
							<div class="content">
								<h4>' . sprintf( /* translators: %s: order ID. */ esc_html__( 'Order #%s', 'track-orders-for-woocommerce' ), $order_id ) . '</h4>
								<div class="order-details">
									<table>
										<thead>
											<tr>
												<th>' . __( 'Product', 'track-orders-for-woocommerce' ) . '</th>
												<th>' . __( 'Quantity', 'track-orders-for-woocommerce' ) . '</th>
												<th>' . __( 'Price', 'track-orders-for-woocommerce' ) . '</th>
											</tr>
										</thead>
										<tbody>';

					$order = new WC_Order( $order_id );
					$total = 0;
					foreach ( $order->get_items() as $item_id => $item ) {
						$product = apply_filters( 'woocommerce_order_item_product', $item->get_product(), $item );
						$item_meta = new WC_Order_Item_Meta( $item, $product );
						$item_meta_html = $item_meta->display( true, true );

						$taxes = $item->get_taxes();

						// Loop through each tax class.
						foreach ( $taxes as $tax_class => $tax ) {
							// Add tax amount to total tax.
							$total_tax += array_sum( $tax );
						}

						$message .= '<tr>
								<td>' . $item['name'] . '<br><small>' . $item_meta_html . '</small></td>
								<td>' . $item['qty'] . '</td>
								<td>' . wc_price( $product->get_price() ) . '</td>
							</tr>';

						$total += $product->get_price() * $item['qty'];
					}

					foreach ( $order->get_order_item_totals() as $key => $total ) {

						$message .= '<tr>
								<th colspan = "2">' . esc_html( $total['label'] ) . '</th><td>' . wp_kses_post( $total['value'] ) . '</td></tr>';
					}

					$message .= '
						</tbody>
						</table>
						</div>';

					$site_name = get_bloginfo( 'name' );
					$message .= '<div class="footer">
							&copy; ' . gmdate( 'Y' ) . ' ' . $site_name . ' Your Company. All rights reserved.
						</div>
						</div>
						</body>
						</html>';
				} elseif ( 'template_3' == $wps_mail_template ) {
					// template 3.
					$message = '<html>
				<body>
				<style>
				body {
					font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
					background-color: #f4f4f4;
					margin: 0;
					padding: 0;
					width: 100%;
				}
				
				.container {
					max-width: 700px;
					margin: 40px auto;
					background-color: #fff;
					box-shadow: 0 4px 8px rgba(0,0,0,0.1);
					overflow: hidden;
					border-radius: 10px;
				}
				
				.header {
					background-color: #ff6f61; /* New color */
					color: #fff;
					text-align: center;
					padding: 30px 0;
					font-size: 26px;
					font-weight: bold;
					border-bottom: 5px solid #ff6347; /* New color */
				}
				
				.content {
					padding: 30px 40px;
				}
				
				.content h4 {
					color: #333;
					font-size: 22px;
					margin-bottom: 20px;
					border-bottom: 2px solid #eee;
					padding-bottom: 10px;
				}
				
				.order-details {
					background-color: #f9f9f9;
					padding: 20px;
					border-radius: 8px;
					margin-bottom: 20px;
					border: 1px solid #ddd;
				}
				
				.order-details table {
					width: 100%;
					border-collapse: collapse;
					margin-bottom: 20px;
				}
				
				.order-details th, .order-details td {
					padding: 15px;
					text-align: left;
					border-bottom: 1px solid #ddd;
				}
				
				.order-details th {
					background-color: #e9ecef; /* Existing color */
					font-weight: bold;
					text-transform: uppercase;
				}
				
				.order-details .total {
					font-size: 18px;
					font-weight: bold;
					text-align: right;
					color: #ff6f61; /* New color */
				}
				
				.qr-code {
					text-align: center;
					margin: 20px 0;
				}
				
				.qr-code img {
					width: 150px;
					height: 150px;
					border: 1px solid #ddd;
					border-radius: 10px;
				}
				
				.footer {
					background-color: #ff6f61; /* New color */
					color: #fff;
					text-align: center;
					padding: 15px 0;
					font-size: 12px;
					border-top: 5px solid #ff6347; /* New color */
				}
				
				.footer a {
					color: #fff;
					text-decoration: underline;
				}
				
				.footer a:hover {
					text-decoration: none;
					color: #ff4500; /* New color for hover */
				}
				
				/* New Elements with Different Colors */
				
				.header.alt {
					background-color: #50c878; /* New color */
					border-bottom: 5px solid #32cd32; /* New color */
				}
				
				.header.alt2 {
					background-color: #ffa500; /* New color */
					border-bottom: 5px solid #ff8c00; /* New color */
				}
				
				.header.alt3 {
					background-color: #d2691e; /* New color */
					border-bottom: 5px solid #8b4513; /* New color */
				}
				
				.order-details.alt {
					background-color: #d3f8e2; /* New color */
					border: 1px solid #adebad; /* New color */
				}
				
				.order-details.alt2 {
					background-color: #fff7e6; /* New color */
					border: 1px solid #ffcc99; /* New color */
				}
				
				.order-details.alt3 {
					background-color: #e6e6fa; /* New color */
					border: 1px solid #dcdcdc; /* New color */
				}
				
				.footer.alt {
					background-color: #50c878; /* New color */
					border-top: 5px solid #32cd32; /* New color */
				}
				
				.footer.alt2 {
					background-color: #ffa500; /* New color */
					border-top: 5px solid #ff8c00; /* New color */
				}
				
				.footer.alt3 {
					background-color: #d2691e; /* New color */
					border-top: 5px solid #8b4513; /* New color */
				}
				
				</style>

				<div class="container">
					<div class="header">
						' . $mail_header . '
					</div>
					<div class="content">
						<h4>' . sprintf( /* translators: %s: order ID. */ esc_html__( 'Order #%s', 'track-orders-for-woocommerce' ), $order_id ) . '</h4>
						<div class="order-details">
							<table>
								<thead>
									<tr>
										<th>' . __( 'Product', 'track-orders-for-woocommerce' ) . '</th>
										<th>' . __( 'Quantity', 'track-orders-for-woocommerce' ) . '</th>
										<th>' . __( 'Price', 'track-orders-for-woocommerce' ) . '</th>
									</tr>
								</thead>
								<tbody>';

					$order = new WC_Order( $order_id );
					$total = 0;
					foreach ( $order->get_items() as $item_id => $item ) {
						$product = apply_filters( 'woocommerce_order_item_product', $item->get_product(), $item );
						$item_meta = new WC_Order_Item_Meta( $item, $product );
						$item_meta_html = $item_meta->display( true, true );

						$taxes = $item->get_taxes();

						// Loop through each tax class.
						foreach ( $taxes as $tax_class => $tax ) {
							// Add tax amount to total tax.
							$total_tax += array_sum( $tax );
						}

						$message .= '<tr>
								<td>' . $item['name'] . '<br><small>' . $item_meta_html . '</small></td>
								<td>' . $item['qty'] . '</td>
								<td>' . wc_price( $product->get_price() ) . '</td>
							</tr>';

						$total += $product->get_price() * $item['qty'];
					}

					foreach ( $order->get_order_item_totals() as $key => $total ) {

						$message .= '<tr>
								<th colspan = "2">' . esc_html( $total['label'] ) . '</th><td>' . wp_kses_post( $total['value'] ) . '</td></tr>';
					}

					$message .= '
				</tbody>
				</table>
				</div>';

					$site_name = get_bloginfo( 'name' );
					$message .= '<div class="footer">
					&copy; ' . gmdate( 'Y' ) . ' ' . $site_name . ' All rights reserved. <a href="' . esc_url( get_privacy_policy_url() ) . '">' . esc_html__( 'Privacy Policy', 'track-orders-for-woocommerce' ) . '</a>
				</div>
				</div>
				</body>
				</html>';
				} elseif ( 'template_4' == $wps_mail_template ) {

					$message = '<html>
					<body>
					<style>
						body {
							background-color: #eef2f6;
							font-family: "Arial", sans-serif;
							margin: 0;
							padding: 0;
							color: #333333;
						}
						.container {
							max-width: 600px;
							margin: 40px auto;
							padding: 20px;
							background: #ffffff;
							border-radius: 10px;
							box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
						}
						.header {
							background: linear-gradient(45deg, #4e73df, #1cc88a);
							color: #ffffff;
							text-align: center;
							padding: 20px;
							border-radius: 10px 10px 0 0;
							font-size: 22px;
							font-weight: bold;
							letter-spacing: 1px;
						}
						.content {
							padding: 20px;
						}
						.content h4 {
							color: #4e73df;
							font-size: 20px;
							font-weight: bold;
							margin-bottom: 15px;
							text-align: center;
						}
						.product-card {
							display: flex;
							justify-content: space-between;
							align-items: center;
							padding: 15px;
							margin-bottom: 10px;
							background-color: #f8f9fc;
							border: 1px solid #d1d3e2;
							border-radius: 8px;
						}
						.product-card img {
							max-width: 60px;
							border-radius: 5px;
						}
						.product-card .details {
							flex-grow: 1;
							margin-left: 15px;
						}
						.product-card .details p {
							margin: 0;
							font-size: 14px;
							color: #5a5c69;
						}
						.product-card .price {
							font-size: 16px;
							font-weight: bold;
							color: #1cc88a;
						}
						.summary {
							background-color: #f8f9fc;
							padding: 15px;
							border: 1px solid #d1d3e2;
							border-radius: 8px;
							margin-top: 20px;
						}
						.summary .row {
							display: flex;
							justify-content: space-between;
							margin-bottom: 10px;
						}
						.summary .row:last-child {
							margin-bottom: 0;
						}
						.summary .row .label {
							color: #5a5c69;
							font-size: 14px;
						}
						.summary .row .value {
							font-size: 14px;
							font-weight: bold;
						}
						.qr-code {
							text-align: center;
							margin-top: 20px;
						}
						.qr-code img {
							width: 120px;
							height: 120px;
						}
						.footer {
							text-align: center;
							padding: 20px;
							color: #858796;
							font-size: 12px;
							border-top: 1px solid #e3e6f0;
							margin-top: 20px;
						}
					</style>
					
					<div class="container">
						<div class="header">
							' . $mail_header . '
						</div>
						
						<div class="content">
							<h4>' . sprintf( /* translators: %s: order ID. */ esc_html__( 'Order Confirmation: #%s', 'track-orders-for-woocommerce' ), $order_id ) . '</h4>';

					foreach ( $order->get_items() as $item_id => $item ) {
						$product = $item->get_product();
						$item_meta_html = wc_display_item_meta( $item );
						$product_image = wp_get_attachment_image_src( $product->get_image_id(), 'thumbnail' )[0];

						$message .= '<div class="product-card">
									<img src="' . esc_url( $product_image ) . '" alt="' . esc_attr( $item->get_name() ) . '">
									<div class="details">
										<p><strong>' . esc_html( $item->get_name() ) . '</strong></p>
										<p>' . $item_meta_html . '</p>
									</div>
									<div class="price">  ' . wc_price( $item->get_total() ) . '</div>
								</div>';
					}

					$message .= '<div class="summary">
								<div class="row">
									<span class="label">' . esc_html__( 'Subtotal:', 'track-orders-for-woocommerce' ) . '</span>
									<span class="value"> ' . wc_price( $order->get_subtotal() ) . '</span>
								</div>
								<div class="row">
									<span class="label">' . esc_html__( 'Tax:', 'track-orders-for-woocommerce' ) . '</span>
									<span class="value"> ' . wc_price( $order->get_total_tax() ) . '</span>
								</div>
								<div class="row">
									<span class="label">' . esc_html__( 'Total:', 'track-orders-for-woocommerce' ) . '</span>
									<span class="value"> ' . wc_price( $order->get_total() ) . '</span>
								</div>
							</div>';

					$site_name = get_bloginfo( 'name' );
					$message .= '</div>
						<div class="footer">
							&copy; ' . gmdate( 'Y' ) . ' ' . esc_html( $site_name ) . '. All rights reserved.
						</div>
					</div>
					</body>
				</html>';
				}
			}

			if ( ! $wps_pro_is_active ) {
				$message = '<html>
		<body>
			<style>
				body {
					box-shadow: 2px 2px 10px #ccc;
					color: #767676;
					font-family: Arial,sans-serif;
					margin: 80px auto;
					max-width: 700px;
					padding-bottom: 30px;
					width: 100%;
				}

				h2 {
					font-size: 30px;
					margin-top: 0;
					color: #fff;
					padding: 40px;
					background-color: #557da1;
				}

				h4 {
					color: #557da1;
					font-size: 20px;
					margin-bottom: 10px;
				}

				.content {
					padding: 0 40px;
				}

				.Customer-detail ul li p {
					margin: 0;
				}

				.details .Shipping-detail {
					width: 40%;
					float: right;
				}

				.details .Billing-detail {
					width: 60%;
					float: left;
				}

				.details .Shipping-detail ul li,.details .Billing-detail ul li {
					list-style-type: none;
					margin: 0;
				}

				.details .Billing-detail ul,.details .Shipping-detail ul {
					margin: 0;
					padding: 0;
				}

				.clear {
					clear: both;
				}

				table,td,th {
					border: 2px solid #ccc;
					padding: 15px;
					text-align: left;
				}

				table {
					border-collapse: collapse;
					width: 100%;
				}

				.info {
					display: inline-block;
				}

				.bold {
					font-weight: bold;
				}

				.footer {
					margin-top: 30px;
					text-align: center;
					color: #99B1D8;
					font-size: 12px;
				}
				dl.variation dd {
					font-size: 12px;
					margin: 0;
				}
			</style>

			<div style="padding: 36px 48px; background-color:#557DA1;color: #fff; font-size: 30px; font-weight: 300; font-family:helvetica;" class="header">
				' . $mail_header . '
			</div>		

			<div class="content">

				<div class="Order">
					<h4>' . sprintf( /* translators: %s: order ID. */ esc_html__( 'Order #%s', 'track-orders-for-woocommerce' ), $order_id ) . '</h4>
					<table>
						<tbody>
							<tr>
								<th>' . __( 'Product', 'track-orders-for-woocommerce' ) . '</th>
								<th>' . __( 'Quantity', 'track-orders-for-woocommerce' ) . '</th>
								<th>' . __( 'Price', 'track-orders-for-woocommerce' ) . '</th>
							</tr>';

				$order = new WC_Order( $order_id );
				$total = 0;
				foreach ( $order->get_items() as $item_id => $item ) {
					/**
					 * Woocommerce order items.
					 *
					 * @since 1.0.0
					 */
					$product = apply_filters( 'woocommerce_order_item_product', $item->get_product(), $item );
					$item_meta      = new WC_Order_Item_Meta( $item, $product );
					$item_meta_html = $item_meta->display( true, true );
					$wps_billing_phone = OrderUtil::custom_orders_table_usage_is_enabled() ? $order->get_meta( '_billing_phone', true ) : get_post_meta( $order->id, '_billing_phone', true );

					$taxes = $item->get_taxes();

					// Loop through each tax class.
					foreach ( $taxes as $tax_class => $tax ) {
						// Add tax amount to total tax.
						$total_tax += array_sum( $tax );
					}

					$message .= '<tr>
								<td>' . $item['name'] . '<br>';
					$message .= '<small>' . $item_meta_html . '</small>
									<td>' . $item['qty'] . '</td>
									<td>' . wc_price( $product->get_price() ) . '</td>
								</tr>';
					$total = $total + ( $product->get_price() * $item['qty'] );
				}

				foreach ( $order->get_order_item_totals() as $key => $total ) {

					$message .= '<tr>
						<th colspan = "2">' . esc_html( $total['label'] ) . '</th><td>' . wp_kses_post( $total['value'] ) . '</td></tr>';
				}

				$message .= '</tbody>
				</table>
			</div>';
				$message .= '</body>
		</html>';
			}
			wc_mail( $to, $subject, $message, $headers );
		}
	}


	/**
	 * Function for ajax callback.
	 *
	 * @return void
	 */
	public function wps_tofw_export_my_orders_callback() {
		$_orders = wc_get_orders(
			array(
				'status'      => array_keys( wc_get_order_statuses() ),
				'customer'    => get_current_user_id(),
				'numberposts' => -1,
				'return'      => 'ids', // Specify 'ids' to get only the order IDs.
			)
		);

		if ( ! empty( $_orders ) ) {
			$order_details = $this->wps_tofw_get_csv_order_details( $_orders );
			$main_arr = array(
				'status' => 'success',
				'file_name' => 'wps_order_details',
				'order_data' => $order_details,
			);
		} else {

			$main_arr = array(
				'status' => 'failed',
			);
		}
		echo wp_json_encode( $main_arr );
		wp_die();
	}


	/**
	 * Function to return order details.
	 *
	 * @param array $_orders contains array of order ids.
	 * @return array
	 */
	public function wps_tofw_get_csv_order_details( $_orders ) {
		$order_details = array();
		$order_details[] = array(
			__( 'Order Id', 'track-orders-for-woocommerce' ),
			__( 'Order Status', 'track-orders-for-woocommerce' ),
			__( 'Order Total', 'track-orders-for-woocommerce' ),
			__( 'Order Items', 'track-orders-for-woocommerce' ),
			__( 'Payment Method', 'track-orders-for-woocommerce' ),
			__( 'Billing Name', 'track-orders-for-woocommerce' ),
			__( 'Billing Email', 'track-orders-for-woocommerce' ),
			__( 'Billing Address', 'track-orders-for-woocommerce' ),
			__( 'Billing Contact', 'track-orders-for-woocommerce' ),
			__( 'Order date', 'track-orders-for-woocommerce' ),

		);

		foreach ( $_orders as $index => $_order_id ) {
			$order = wc_get_order( $_order_id );
			$order_total = $order->get_total();
			$payment_method = $order->get_payment_method_title();
			$billing_name = $order->get_billing_first_name();
			$billing_name .= ' ';
			$billing_name .= $order->get_billing_last_name();
			$billing_email  = $order->get_billing_email();
			$billing_address = $order->get_billing_company();
			$billing_address .= ' ';
			$billing_address .= $order->get_billing_address_1();
			$billing_address .= ' ';
			$billing_address .= $order->get_billing_address_2();
			$billing_address .= ' ';
			$billing_address .= $order->get_billing_city();
			$billing_address .= ' ';
			$billing_address .= $order->get_billing_state();
			$billing_address .= ' ';
			$billing_address .= $order->get_billing_country();
			$billing_address .= ' ';
			$billing_address .= $order->get_billing_postcode();

			$billing_contact = $order->get_billing_phone();
			$order_date = $order->get_date_created()->date( 'F d Y H:i ' );
			$order_items = '';
			$_order_status = $order->get_status();
			foreach ( $order->get_items() as $item_id => $item ) {
				$order_items .= $item->get_name() . ' ';
			}
			$order_details[] = array(
				$_order_id,
				$_order_status,
				$order_total,
				$order_items,
				$payment_method,
				$billing_name,
				$billing_email,
				$billing_address,
				$billing_contact,
				$order_date,
			);
		}
		return $order_details;
	}


	/**
	 * Function for ajax callback for guest user export
	 *
	 * @return void
	 */
	public function wps_tofw_export_my_orders_guest_user_callback() {
		check_ajax_referer( 'tofw_common_param_nonce', 'nonce' );

		$order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		$main_arr = array(
			'status' => 'failed',
		);

		if ( $order_id && $email ) {
			$order = wc_get_order( $order_id );

			if ( $order instanceof WC_Order && hash_equals( (string) $order->get_billing_email(), (string) $email ) ) {
				$order_details = $this->wps_tofw_get_csv_order_details( array( $order_id ) );
				$main_arr = array(
					'status'     => 'success',
					'file_name'  => 'wps_order_details',
					'order_data' => $order_details,
				);
			}
		}

		echo wp_json_encode( $main_arr );
		wp_die();
	}

	/**
	 * Function to register custom statuses.
	 *
	 * @return void
	 */
	public function wps_tofw_register_custom_order_status() {
		$wps_tofw_enable_track_order_feature = get_option( 'tofw_enable_track_order', 'no' );
		$wps_tofw_enable_custom_order_feature = get_option( 'tofw_enable_use_custom_status', 'no' );
		$wps_tofw_part_order_status = get_option( 'tofw_part_order_status' );
		$wps_tofw_enable_partial_shipment = get_option( 'tofw_enable_partial_shipment' );
		if ( 'on' === $wps_tofw_enable_partial_shipment && 'on' === $wps_tofw_part_order_status ) {
			register_post_status(
				'wc-partially-shipped',
				array(
					'label'                     => __( 'Partially Shipped', 'track-orders-for-woocommerce' ),
					'public'                    => true,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count'               => false,
				)
			);
		}

		if ( 'on' !== $wps_tofw_enable_track_order_feature || 'on' !== $wps_tofw_enable_custom_order_feature ) {
			return;
		}

		register_post_status(
			'wc-packed',
			array(
				'label'                     => __( 'Order Packed', 'track-orders-for-woocommerce' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: count */
				'label_count'               => false,
			)
		);

		register_post_status(
			'wc-dispatched',
			array(
				'label'                     => __( 'Order Dispatched', 'track-orders-for-woocommerce' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: count */
				'label_count' => _n_noop(
					'Order Dispatched <span class="count">(%s)</span>',
					'Order Dispatched <span class="count">(%s)</span>',
					'track-orders-for-woocommerce'
				),
			)
		);

		register_post_status(
			'wc-shipped',
			array(
				'label'                     => __( 'Order Shipped', 'track-orders-for-woocommerce' ),
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: count */
				'label_count'               => false,
			)
		);

		$custom_statuses = get_option( 'wps_tofw_new_custom_order_status', array() );

		if ( is_array( $custom_statuses ) && ! empty( $custom_statuses ) ) {
			foreach ( $custom_statuses as $key => $value ) {
				foreach ( $value as $custom_status_key => $custom_status_value ) {
					register_post_status(
						'wc-' . $custom_status_key,
						array(
							'label'                     => $custom_status_value,
							'public'                    => true,
							'exclude_from_search'       => false,
							'show_in_admin_all_list'    => true,
							'show_in_admin_status_list' => true,
							/* translators: %s: count */
							'label_count'               => false,
						)
					);
				}
			}
		}
	}

	/**
	 * Function to add custom statuses.
	 *
	 * @param array $order_statuses is an array.
	 * @return array
	 */
	public function wps_tofw_add_custom_order_status( $order_statuses ) {
		$wps_tofw_enable_track_order_feature = get_option( 'tofw_enable_track_order', 'no' );
		$wps_tofw_enable_custom_order_feature = get_option( 'tofw_enable_use_custom_status', 'no' );
		$wps_tofw_part_order_status = get_option( 'tofw_part_order_status' );
		$wps_tofw_enable_partial_shipment = get_option( 'tofw_enable_partial_shipment' );

		if ( 'on' === $wps_tofw_enable_partial_shipment && 'on' === $wps_tofw_part_order_status ) {
			$order_statuses['wc-partially-shipped'] = __( 'Partially Shipped', 'track-orders-for-woocommerce' );
		}

		if ( 'on' != $wps_tofw_enable_track_order_feature || 'on' != $wps_tofw_enable_custom_order_feature ) {
			return $order_statuses;
		}

		$custom_order = get_option( 'wps_tofw_new_custom_order_status', array() );
		$statuses = get_option( 'tofw_selected_custom_order_status', array() );
		$wps_tofw_statuses = get_option( 'wps_tofw_new_settings_custom_statuses_for_order_tracking', array() );

		// Ensure it's an array.
		if ( ! is_array( $custom_order ) ) {
			$custom_order = array();
		}
		$custom_order[] = array( 'dispatched' => __( 'Order Dispatched', 'track-orders-for-woocommerce' ) );
		$custom_order[] = array( 'shipped' => __( 'Order Shipped', 'track-orders-for-woocommerce' ) );
		$custom_order[] = array( 'packed' => __( 'Order Packed', 'track-orders-for-woocommerce' ) );

		if ( is_array( $custom_order ) && ! empty( $custom_order ) && ! empty( $statuses ) && is_array( $statuses ) ) {
			$custom_order = $this->wps_tofw_flatten_statuses( $custom_order );

			foreach ( $custom_order as $key => $label ) {
				$order_statuses[ 'wc-' . $key ] = $label;
			}
		}

		return $order_statuses;
	}


	/**
	 * Function to flatten the custom statuses array.
	 *
	 * @param array $custom_order is an array.
	 * @return array
	 */
	public function wps_tofw_flatten_statuses( $custom_order ) {
		$flat_statuses = array();

		if ( is_array( $custom_order ) && ! empty( $custom_order ) ) {
			foreach ( $custom_order as $status_item ) {
				if ( is_array( $status_item ) ) {
					foreach ( $status_item as $key => $value ) {
						$flat_statuses[ $key ] = $value;
					}
				}
			}
		}

		return $flat_statuses;
	}
}
