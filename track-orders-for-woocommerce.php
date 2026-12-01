<?php
/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link    https://wpswings.com/
 * @since   1.0.0
 * @package Track Orders for WooCommerce
 *
 * @wordpress-plugin
 * Plugin Name:       Track Orders for WooCommerce
 * Plugin URI:        https://wpswings.com/product/track-orders-for-woocommerce/
 * Description:       <code><strong>Track Orders for WooCommerce</strong></code> Keep your customers informed in real-time with simple order tracking, transforming their waiting time into an engaging and interactive journey. <a target="_blank" href="https://wpswings.com/woocommerce-plugins/?utm_source=wpswings-orderbump-shop&utm_medium=orderbump-pro-backend&utm_campaign=shop-page" >Elevate your eCommerce store by exploring more on <strong>WP Swings</strong></a>.
 * Version:           1.2.9
 * Author:            WPSwings
 * Author URI:        https://wpswings.com/
 * Text Domain:       track-orders-for-woocommerce
 * Domain Path:       /languages
 *
 * Requires Plugins:  woocommerce
 * Requires at least:    6.7.0
 * Tested up to:         7.1
 * WC requires at least: 6.5.0
 * WC tested up to:      11.3.1
 * Requires PHP:         7.4
 * Stable tag:           1.2.9
 *
 * License:           GNU General Public License v3.0
 * License URI:       http://www.gnu.org/licenses/gpl-3.0.html
 */

// If this file is called directly, abort.
if (! defined('ABSPATH')) {
	die;
}

use Automattic\WooCommerce\Utilities\OrderUtil;
// HPOS Compatibility and cart and checkout block.
add_action(
	'before_woocommerce_init',
	function () {
		if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
		}
		if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
		}
	}
);

if (in_array('woocommerce/woocommerce.php', get_option('active_plugins', array()), true) || (is_multisite() && array_key_exists('woocommerce/woocommerce.php', get_site_option('active_sitewide_plugins', array())))) {

	/**
	 * Define plugin constants.
	 *
	 * @since 1.0.0
	 */
	function define_track_orders_for_woocommerce_constants()
	{
		track_orders_for_woocommerce_constants('TRACK_ORDERS_FOR_WOOCOMMERCE_VERSION', '1.2.9');
		track_orders_for_woocommerce_constants('TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH', plugin_dir_path(__FILE__));
		track_orders_for_woocommerce_constants('TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL', plugin_dir_url(__FILE__));
	}



	/**
	 * Callable function for defining plugin constants.
	 *
	 * @param String $key   Key for contant.
	 * @param String $value value for contant.
	 * @since 1.0.0
	 */
	function track_orders_for_woocommerce_constants($key, $value)
	{

		if (! defined($key)) {

			define($key, $value);
		}
	}

	/**
	 * The code that runs during plugin activation.
	 * This action is documented in includes/class-track-orders-for-woocommerce-activator.php
	 */
	function activate_track_orders_for_woocommerce()
	{
		include_once plugin_dir_path(__FILE__) . 'includes/class-track-orders-for-woocommerce-activator.php';
		Track_Orders_For_Woocommerce_Activator::track_orders_for_woocommerce_activate();
		$wps_tofw_active_plugin = get_option('wps_all_plugins_active', false);
		if (is_array($wps_tofw_active_plugin) && ! empty($wps_tofw_active_plugin)) {
			$wps_tofw_active_plugin['track-orders-for-woocommerce'] = array(
				'plugin_name' => __('Track Orders For Woocommerce', 'track-orders-for-woocommerce'),
				'active' => '1',
			);
		} else {
			$wps_tofw_active_plugin                        = array();
			$wps_tofw_active_plugin['track-orders-for-woocommerce'] = array(
				'plugin_name' => __('Track Orders For Woocommerce', 'track-orders-for-woocommerce'),
				'active' => '1',
			);
		}
		update_option('wps_all_plugins_active', $wps_tofw_active_plugin);
	}

	/**
	 * The code that runs during plugin deactivation.
	 * This action is documented in includes/class-track-orders-for-woocommerce-deactivator.php
	 */
	function deactivate_track_orders_for_woocommerce()
	{
		include_once plugin_dir_path(__FILE__) . 'includes/class-track-orders-for-woocommerce-deactivator.php';
		Track_Orders_For_Woocommerce_Deactivator::track_orders_for_woocommerce_deactivate();
		$wps_tofw_deactive_plugin = get_option('wps_all_plugins_active', false);
		if (is_array($wps_tofw_deactive_plugin) && ! empty($wps_tofw_deactive_plugin)) {
			foreach ($wps_tofw_deactive_plugin as $wps_tofw_deactive_key => $wps_tofw_deactive) {
				if ('track-orders-for-woocommerce' === $wps_tofw_deactive_key) {
					$wps_tofw_deactive_plugin[$wps_tofw_deactive_key]['active'] = '0';
				}
			}
		}
		update_option('wps_all_plugins_active', $wps_tofw_deactive_plugin);
	}

	register_activation_hook(__FILE__, 'activate_track_orders_for_woocommerce');
	register_deactivation_hook(__FILE__, 'deactivate_track_orders_for_woocommerce');

	/**
	 * The core plugin class that is used to define internationalization,
	 * admin-specific hooks, and public-facing site hooks.
	 */
	require plugin_dir_path(__FILE__) . 'includes/class-track-orders-for-woocommerce.php';
	require plugin_dir_path(__FILE__) . 'includes/class-wps-tofw-theme-compat.php';
	require plugin_dir_path(__FILE__) . 'integration/class-track-orders-for-woocommerce-with-fedex.php';



	/**
	 * Begins execution of the plugin.
	 *
	 * Since everything within the plugin is registered via hooks,
	 * then kicking off the plugin from this point in the file does
	 * not affect the page life cycle.
	 *
	 * @since 1.0.0
	 */
	function run_track_orders_for_woocommerce()
	{
		define_track_orders_for_woocommerce_constants();
		$wps_tofw = new Track_Orders_For_Woocommerce();
		$wps_tofw->tofw_run();
		$GLOBALS['wps_tofw_obj'] = $wps_tofw;
	}
	run_track_orders_for_woocommerce();

	/**
	 * Plugin Active Detection.
	 *
	 * @since    1.0.0
	 * @param    string $plugin_slug index file of plugin.
	 */
	function wps_tofw_lite_is_plugin_active($plugin_slug = '')
	{

		if (empty($plugin_slug)) {

			return false;
		}

		$active_plugins = (array) get_option('active_plugins', array());

		if (is_multisite()) {

			$active_plugins = array_merge($active_plugins, get_site_option('active_sitewide_plugins', array()));
		}

		return in_array($plugin_slug, $active_plugins, true) || array_key_exists($plugin_slug, $active_plugins);
	}


	// Add settings links.
	if (! wps_tofw_lite_is_plugin_active('track-orders-for-woocommerce-pro/track-orders-for-woocommerce-pro.php')) {
		add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'wps_tofw_lite_plugin_action_links');

		/**
		 * Add Settings link if premium version is not available.
		 *
		 * @since    1.0.0
		 * @param    string $links link to admin arena of plugin.
		 */
		function wps_tofw_lite_plugin_action_links($links)
		{

			$plugin_links = array(
				'<a href="' . admin_url('admin.php?page=track_orders_for_woocommerce_menu') .
					'">' . esc_html__('Settings', 'track-orders-for-woocommerce') . '</a>',

			);

			return array_merge($plugin_links, $links);
		}
	}




	/**
	 * Settings link.
	 *
	 * @since 1.0.0
	 * @param Array $links Settings link array.
	 */
	function track_orders_for_woocommerce_settings_link($links)
	{

		$my_link = array(
			'<a href="' . admin_url('admin.php?page=track_orders_for_woocommerce_menu') . '">' . __('Settings', 'track-orders-for-woocommerce') . '</a>',
		);
		return array_merge($my_link, $links);
	}


	/**
	 * Adding custom setting links at the plugin activation list.
	 *
	 * @param  array  $links_array      array containing the links to plugin.
	 * @param  string $plugin_file_name plugin file name.
	 * @return array
	 */
	function track_orders_for_woocommerce_custom_settings_at_plugin_tab($links_array, $plugin_file_name)
	{
		if (strpos($plugin_file_name, basename(__FILE__))) {
			$links_array[] = '<a href="https://demo.wpswings.com/track-orders-for-woocommerce-pro/?utm_source=wpswings-ot-demo&utm_medium=ot-pro-page&utm_campaign=live-demo" target="_blank"><img src="' . esc_html(TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL) . 'admin/image/Demo.svg" class="wps-info-img" alt="Demo image">' . __('Demo', 'track-orders-for-woocommerce') . '</a>';

			$links_array[] = '<a href="https://docs.wpswings.com/track-orders-for-woocommerce/?utm_source=ot-org-page&utm_medium=referral&utm_campaign=ot-doc-free" target="_blank"><img src="' . esc_html(TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL) . 'admin/image/Documentation.svg" class="wps-info-img" alt="documentation image">' . __('Documentation', 'track-orders-for-woocommerce') . '</a>';

			$links_array[] = '<a href="https://www.youtube.com/watch?v=tQ5tJTjDJTE" target="_blank"><img src="' . esc_html(TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL) . 'admin/image/wps-youtube.svg" class="wps-info-img" alt="video image">' . __('Video', 'track-orders-for-woocommerce') . '</a>';

			$links_array[] = '<a href="https://wpswings.com/submit-query/?utm_source=wpswings-ot-pro-support&utm_medium=ot-org-backend&utm_campaign=support" target="_blank"><img src="' . esc_html(TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL) . 'admin/image/Support.svg" class="wps-info-img" alt="support image">' . __('Support', 'track-orders-for-woocommerce') . '</a>';

			$links_array[] = '<a href="https://wpswings.com/woocommerce-services/" target="_blank"><img src="' . esc_html(TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL) . 'admin/image/Services.svg" class="wps-info-img" alt="support image">' . __('Services', 'track-orders-for-woocommerce') . '</a>';
		}
		return $links_array;
	}
	add_filter('plugin_row_meta', 'track_orders_for_woocommerce_custom_settings_at_plugin_tab', 10, 2);


	/**
	 * This function checks session is set or not
	 *
	 * @link http://www.wpswings.com/
	 */
	function wps_tofw_set_session()
	{
		ob_start(); // Start output buffering.
		$value_check = isset($_POST['track_order_nonce_name']) ? sanitize_text_field(wp_unslash($_POST['track_order_nonce_name'])) : '';
		wp_verify_nonce($value_check, 'track_order_nonce');

		if (isset($_POST['wps_tofw_order_id_submit']) ? sanitize_text_field(wp_unslash($_POST['wps_tofw_order_id_submit'])) : '') {
			$order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
			$order = wc_get_order($order_id);
			if (! session_id()) {
				session_start(); // Start the session.
			}
			if (! $order) {
				$_SESSION['wps_tofw_notification'] = __('OrderId is Invalid', 'track-orders-for-woocommerce');
				ob_end_flush();
				return;
			}
			$tofw_order = new WC_Order($order_id);
			if (OrderUtil::custom_orders_table_usage_is_enabled()) {
				$billing_email = $tofw_order->get_billing_email();
			} else {
				$billing_email = get_post_meta($order_id, '_billing_email', true);
			}
			$wps_tofw_pages = get_option('wps_tofw_tracking_page');
			$page_id = $wps_tofw_pages['pages']['wps_track_order_page'];
			$track_order_url = get_permalink($page_id);

			$order = wc_get_order($order_id);

			if (! empty($order)) {

				if ('on' != get_option('wps_tofw_enable_track_order_using_order_id', 'no')) {

					$req_email = isset($_POST['order_email']) ? sanitize_text_field(wp_unslash($_POST['order_email'])) : '';
					if ($req_email == $billing_email) {
						$_SESSION['wps_tofw_email'] = $billing_email;
						$order = wc_get_order($order_id);

						$url = $track_order_url . '?' . $order_id;
						wp_safe_redirect($url);
						exit();
					} else {
						$_SESSION['wps_tofw_notification'] = __('OrderId or Email is Invalidss', 'track-orders-for-woocommerce');
						session_write_close();
						return;
					}
				} else {
					$order = wc_get_order($order_id);
					$url = $track_order_url . '?' . $order_id;
					wp_safe_redirect($url);
					exit();
				}
			} else {
				$_SESSION['wps_tofwp_notification'] = __('OrderId is Invalid', 'track-orders-for-woocommerce');
				session_write_close();
				return;
			}
		}
		ob_end_flush();
	}
	add_action('init', 'wps_tofw_set_session');

	/**
	 * Get the order id requested on the track order page.
	 *
	 * @return int
	 */
	function wps_tofw_get_requested_order_id()
	{
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order_id = isset($_POST['order_id']) ? sanitize_text_field(wp_unslash($_POST['order_id'])) : '';
		if ('' === $order_id) {
			$link_array = explode('?', isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '');
			if (count($link_array) < 2) {
				return 0;
			}
			$order_id = end($link_array);
			if (empty($order_id)) {
				$order_id = $link_array[count($link_array) - 2];
			}
		}
		return absint($order_id);
	}

	/**
	 * Check whether the current visitor may view the tracking details of an order.
	 *
	 * A logged-in user must be the customer of the order. A guest must have verified
	 * the order's billing email through the guest track order form, unless the store
	 * has enabled tracking by order id only.
	 *
	 * @param int|string $order_id Order id.
	 * @return bool
	 */
	function wps_tofw_can_view_order($order_id)
	{
		$order = is_numeric($order_id) ? wc_get_order(absint($order_id)) : false;
		if (! $order instanceof WC_Order) {
			return false;
		}

		$current_user_id = get_current_user_id();
		if ($current_user_id > 0) {
			$allowed = (int) $order->get_customer_id() === $current_user_id;
		} elseif ('on' == get_option('wps_tofw_enable_track_order_using_order_id', 'no')) {
			$allowed = true;
		} else {
			$session_started = false;
			if (! session_id() && ! headers_sent() && isset($_COOKIE[session_name()])) {
				session_start();
				$session_started = true;
			}
			$session_email = isset($_SESSION['wps_tofw_email']) ? sanitize_email(wp_unslash($_SESSION['wps_tofw_email'])) : '';
			if ($session_started) {
				session_write_close();
			}
			$billing_email = $order->get_billing_email();
			$allowed = '' !== $session_email && '' !== $billing_email && 0 === strcasecmp($session_email, $billing_email);
		}

		/**
		 * Filter whether the current visitor may view the order on the track order page.
		 *
		 * @since 1.2.8
		 */
		return (bool) apply_filters('wps_tofw_can_view_order', $allowed, $order, $current_user_id);
	}

	/**
	 * Read a single order meta value through the WooCommerce order object.
	 *
	 * HPOS-safe replacement for get_post_meta( $order_id, $key, true ) on orders:
	 * works with both the custom order tables and the legacy posts storage.
	 * Core order properties that used to live in post meta (billing/shipping
	 * fields, completed date) are read through their getters.
	 *
	 * @since 1.3.0
	 * @param int|WC_Order $order    Order id or order object.
	 * @param string       $meta_key Meta key.
	 * @return mixed Meta value, or an empty string when the order or value does not exist.
	 */
	function wps_tofw_get_order_meta($order, $meta_key)
	{
		if (! $order instanceof WC_Abstract_Order) {
			$order = is_numeric($order) ? wc_get_order(absint($order)) : false;
		}
		if (! $order) {
			return '';
		}

		if ('_completed_date' === $meta_key) {
			$date_completed = $order->get_date_completed();
			return $date_completed ? $date_completed->date('Y-m-d H:i:s') : '';
		}

		if (preg_match('/^_(billing|shipping)_[a-z0-9_]+$/', $meta_key)) {
			$getter = 'get' . $meta_key;
			if (is_callable(array($order, $getter))) {
				return $order->{$getter}();
			}
		}

		return $order->get_meta($meta_key, true);
	}

	/**
	 * Fall back to the default template, which shows an access notice, when the
	 * visitor may not view the requested order. Runs after every tracking template
	 * filter so it applies to whichever template would render the order.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	function wps_tofw_restrict_track_order_template($template)
	{
		if ('on' != get_option('tofw_enable_track_order', 'no')) {
			return $template;
		}
		$wps_tofw_pages = get_option('wps_tofw_tracking_page');
		$page_id = isset($wps_tofw_pages['pages']['wps_track_order_page']) ? $wps_tofw_pages['pages']['wps_track_order_page'] : 0;
		if (empty($page_id) || ! is_page($page_id)) {
			return $template;
		}
		$order_id = wps_tofw_get_requested_order_id();
		if ($order_id > 0 && ! wps_tofw_can_view_order($order_id)) {
			return TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-track-order-myaccount-page-template1.php';
		}
		return $template;
	}
	add_filter('template_include', 'wps_tofw_restrict_track_order_template', PHP_INT_MAX);
} else {
	wps_tofw_dependency_checkup();
}

/**
 * Checking dependency for woocommerce plugin.
 *
 * @return void
 */
function wps_tofw_dependency_checkup()
{
	add_action('admin_init', 'wps_tofw_deactivate_child_plugin');
	add_action('admin_notices', 'wps_tofw_show_admin_notices');
}

/**
 * Deactivating child plugin.
 *
 * @return void
 */
function wps_tofw_deactivate_child_plugin()
{
	deactivate_plugins(plugin_basename(__FILE__));
}
/**
 * Showing admin notices.
 *
 * @return void
 */
function wps_tofw_show_admin_notices()
{
	$mwb_mbfw_child_plugin  = __('Track Orders For Woocommerce', 'track-orders-for-woocommerce');
	$mwb_mbfw_parent_plugin = __('WooCommerce', 'track-orders-for-woocommerce');
	echo '<div class="notice notice-error is-dismissible"><p>'
		/* translators: %s: dependency checks */
		. sprintf(esc_html__('%1$s requires %2$s to function correctly. Please activate %2$s before activating %1$s. For now, the plugin has been deactivated.', 'track-orders-for-woocommerce'), '<strong>' . esc_html($mwb_mbfw_child_plugin) . '</strong>', '<strong>' . esc_html($mwb_mbfw_parent_plugin) . '</strong>')
		. '</p></div>';
	if (isset($_GET['activate'])) { // phpcs:ignore
		unset($_GET['activate']); //phpcs:ignore
	}
}

add_action('wp_ajax_wps_mult_carrier_data_tracking', 'wps_mult_carrier_data_tracking_callback');
add_action('wp_ajax_nopriv_wps_mult_carrier_data_tracking', 'wps_mult_carrier_data_tracking_callback');

/**
 * Callback function for tracking multiple carriers.
 */
function wps_mult_carrier_data_tracking_callback()
{
	check_ajax_referer('wps_muilt_carrier', 'nonce');
	if ('on' == get_option('wps_tofwp_enable_multi_carrier_tracking')) {

		// Get and sanitize params.
		$tracking_number = isset($_POST['tracking_number']) ? sanitize_text_field(wp_unslash($_POST['tracking_number'])) : '';
		$courier_code    = isset($_POST['courier_code']) ? sanitize_key(wp_unslash($_POST['courier_code'])) : '';

		if ('' === $tracking_number || '' === $courier_code) {
			wp_send_json_error(array('message' => __('Missing tracking_number or courier_code', 'track-orders-for-woocommerce')), 400);
		}

		// Prepare the API URL.
		$api_url = 'https://api.trackingmore.com/v4/trackings/get?tracking_numbers=' . $tracking_number . '&courier_code=' . $courier_code;

		// API Request Headers (API Key).
		$headers = array(
			'Content-Type' => 'application/json',
			'Tracking-Api-Key' => get_option('wps_tofwp_multi_carrier_api_key'),
			'Accept' => 'application/json',
		);

		$response = wp_remote_get(
			$api_url,
			array(
				'headers' => $headers,
			)
		);

		if (is_wp_error($response)) {
			return;
		}

		// Decode the API response.
		$data = json_decode(wp_remote_retrieve_body($response), true);

		if ('4102' == $data['meta']['code']) {
			wps_create_new_shippement_order($tracking_number, $courier_code);
		} elseif ('200' == $data['meta']['code']) {
			$result = array();
			foreach ($data['data'] as $key => $value) {

				if (isset($value['origin_info']['trackinfo'])) {

					$result[$key] = $value['origin_info']['trackinfo'];
					$result['delivery_status'] = $value['delivery_status'];
				}
			}
			wp_send_json_success($result);
		} else {
			wp_send_json_error(array('message' => __('Tracking information not found', 'track-orders-for-woocommerce')), 400);
		}
	}
}

/**
 * Create a new shipment order.
 *
 * @param string $tracking_number The tracking number.
 * @param string $courier_code    The courier code.
 */
function wps_create_new_shippement_order($tracking_number, $courier_code)
{

	if ('on' == get_option('wps_tofwp_enable_multi_carrier_tracking')) {

		$wps_mutli_carrier_api_key = get_option('wps_tofwp_multi_carrier_api_key');
		// Tracking data.
		$tracking_data = array(
			'tracking_number' => $tracking_number,
			'courier_code'    => $courier_code,
		);

		// API endpoint.
		$api_url = 'https://api.trackingmore.com/v4/trackings/create';

		// Make POST request.
		$response = wp_remote_post(
			$api_url,
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Tracking-Api-Key' => $wps_mutli_carrier_api_key,
				),
				'body'    => wp_json_encode($tracking_data),
				'timeout' => 30,
			)
		);

		// Handle errors.
		if (is_wp_error($response)) {
			wp_send_json_error(
				array(
					'message' => $response->get_error_message(),
				)
			);
		}

		$body = wp_remote_retrieve_body($response);

		$result = array();
		if (isset($body['data']) && is_array($body['data'])) {
			foreach ($body['data'] as $key => $value) {

				if (isset($value['origin_info']['trackinfo'])) {

					$result[$key] = $value['origin_info']['trackinfo'];
					$result['delivery_status'] = $value['delivery_status'];
				}
			}
		}
		wp_send_json_success($result);
	}
}

/**
 * Delete the carrier logo database table.
 */
function wps_delete_carrier_logo_database()
{
	global $wpdb;
	$table_name = $wpdb->prefix . 'wps_tofw_carrier_logos';
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	update_option('wps_tofwp_enable_multi_carrier_tracking', 'off');
}

register_deactivation_hook(__FILE__, 'wps_delete_carrier_logo_database');

/**
 * Fetch and store carrier logos.
 */
add_action('admin_init', 'wps_fetch_and_store_carrier_logos');

/**
 * Fetch and store carrier logos.
 */
function wps_fetch_and_store_carrier_logos()
{
	if ('on' == get_option('wps_tofwp_enable_multi_carrier_tracking')) {

		global $wpdb;
		$table_name = $wpdb->prefix . 'wps_tofw_carrier_logos';

		wps_create_carrier_logo_database();
		$transient_key = 'wps_carrier_logos_data';
		$cached_data = get_transient($transient_key);

		if (false == $cached_data) {
			$api_url = 'https://api.trackingmore.com/v4/couriers/all';
			$api_key = get_option('wps_tofwp_multi_carrier_api_key');

			$args = array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Tracking-Api-Key' => $api_key,
					'Accept' => 'application/json',
				),
			);

			$response = wp_remote_get($api_url, $args);

			if (is_wp_error($response)) {
				return;
			}

			$body = wp_remote_retrieve_body($response);
			$data = json_decode($body, true);

			if (json_last_error() !== JSON_ERROR_NONE || ! isset($data['data'])) {
				return;
			}

			$couriers = $data['data'];
			set_transient($transient_key, $couriers, 12 * HOUR_IN_SECONDS);
			$couriers_to_insert = $couriers;
		} else {
			$couriers_to_insert = $cached_data;
		}

		$insert_data = array();
		foreach ($couriers_to_insert as $courier) {
			if (isset($courier['courier_name']) && isset($courier['courier_logo']) && isset($courier['courier_code'])) {
				$carrier_name = sanitize_text_field($courier['courier_name']);
				$logo_url = esc_url_raw('https:' . $courier['courier_logo']);
				$carrier_code = sanitize_text_field($courier['courier_code']);
				$insert_data[] = array(
					'carrier_name' => $carrier_name,
					'logo_url' => $logo_url,
					'carrier_code' => $carrier_code,
				);
			}
		}

		// Clear the existing table data to avoid duplicates.
		global $wpdb;
		$wpdb->query("TRUNCATE TABLE {$wpdb->prefix}wps_tofw_carrier_logos");
		$rows_inserted = 0;
		foreach ($insert_data as $row) {
			$result = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$table_name,
				$row,
				array('%s', '%s', '%s')
			);
			if (false !== $result) {
				$rows_inserted++;
			}
		}

	}
}

/**
 * Create the carrier logo database table.
 */
function wps_create_carrier_logo_database()
{
	global $wpdb;
	$table_name = $wpdb->prefix . 'wps_tofw_carrier_logos';
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        carrier_name varchar(255) NOT NULL,
        logo_url varchar(255) NOT NULL,
        carrier_code varchar(255) NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";

	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
	dbDelta($sql);
}

/**
 * CRON ACTIVATION & CLEANUP FOR DELIVERY DELAY CHECKS.
 */
register_activation_hook(
	__FILE__,
	function () {
		if (! wp_next_scheduled('wps_check_delivery_delays_cron')) {
			wp_schedule_event(time(), 'hourly', 'wps_check_delivery_delays_cron');
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		$timestamp = wp_next_scheduled('wps_check_delivery_delays_cron');
		if ($timestamp) {
			wp_unschedule_event($timestamp, 'wps_check_delivery_delays_cron');
		}
	}
);
