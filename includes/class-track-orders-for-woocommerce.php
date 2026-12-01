<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link  https://wpswings.com/
 * @since 1.0.0
 *
 * @package    Track_Orders_For_Woocommerce
 * @subpackage Track_Orders_For_Woocommerce/includes
 */

use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Track_Orders_For_Woocommerce
 * @subpackage Track_Orders_For_Woocommerce/includes
 */
class Track_Orders_For_Woocommerce {


	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since 1.0.0
	 * @var   Track_Orders_For_Woocommerce_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since 1.0.0
	 * @var   string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since 1.0.0
	 * @var   string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * The current version of the plugin.
	 *
	 * @since 1.0.0
	 * @var   string    $msp_onboard    To initializsed the object of class onboard.
	 */
	protected $msp_onboard;

	/**
	 * Delivery alerts & shipping analytics handler.
	 *
	 * @since 1.3.0
	 * @var   Track_Orders_For_Woocommerce_Shipment_Insights|null
	 */
	protected $shipment_insights;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area,
	 * the public-facing side of the site and common side of the site.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {

		if ( defined( 'TRACK_ORDERS_FOR_WOOCOMMERCE_VERSION' ) ) {
			$this->version = TRACK_ORDERS_FOR_WOOCOMMERCE_VERSION;
		} else {
			$this->version = '1.2.9';
		}

		$this->plugin_name = 'track-orders-for-woocommerce';

		$this->track_orders_for_woocommerce_dependencies();
		$this->track_orders_for_woocommerce_estimated_delivery_hooks();
		$this->track_orders_for_woocommerce_locale();
		$this->track_orders_for_woocommerce_block_hooks();
		if ( is_admin() ) {
			$this->track_orders_for_woocommerce_admin_hooks();
		} else {
			$this->track_orders_for_woocommerce_public_hooks();
		}
		$this->track_orders_for_woocommerce_multi_vendor_hooks();
		$this->track_orders_for_woocommerce_common_hooks();
		$this->track_orders_for_woocommerce_wismo_hooks();

		$this->track_orders_for_woocommerce_carrier_sync_hooks();

		$this->track_orders_for_woocommerce_api_hooks();
		$this->track_orders_for_woocommerce_shipment_insights_hooks();

		$this->track_orders_for_woocommerce_tracking_import_hooks();
		$this->track_orders_for_woocommerce_review_notice_hooks();

	}

	/**
	 * Refresh the review notice's tracked-orders count whenever tracking is saved, whatever
	 * added it (order edit screen, CSV import, REST API, shipping-app auto import). Registered
	 * in every context because imports run from WP-Cron / Action Scheduler and REST requests.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_review_notice_hooks() {
		if ( ! class_exists( 'Track_Orders_For_Woocommerce_Review_Notice' ) ) {
			return;
		}
		$tofw_review_count = new Track_Orders_For_Woocommerce_Review_Notice();
		$this->loader->add_action( 'wps_tofw_tracking_saved', $tofw_review_count, 'wps_tofw_flush_tracked_count', 99, 0 );
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Track_Orders_For_Woocommerce_Loader. Orchestrates the hooks of the plugin.
	 * - Track_Orders_For_Woocommerce_i18n. Defines internationalization functionality.
	 * - Track_Orders_For_Woocommerce_Admin. Defines all hooks for the admin area.
	 * - Track_Orders_For_Woocommerce_Common. Defines all hooks for the common area.
	 * - Track_Orders_For_Woocommerce_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since 1.0.0
	 */
	private function track_orders_for_woocommerce_dependencies() {

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-i18n.php';

		// RMA return/exchange button on tracking pages.
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-wps-tofw-rma-return-link.php';

		// Admin review request notice. Loaded in every context: tracking added through the CSV
		// import (Action Scheduler / WP-Cron), the REST API or shipping apps refreshes its count.
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-review-notice.php';

		if ( is_admin() ) {

			// The class responsible for defining all actions that occur in the admin area.
			include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-track-orders-for-woocommerce-admin.php';

			// The class responsible for on-boarding steps for plugin.
			if ( is_dir( plugin_dir_path( dirname( __FILE__ ) ) . 'onboarding' ) && ! class_exists( 'Track_Orders_For_Woocommerce_Onboarding_Steps' ) ) {
				include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-onboarding-steps.php';
			}

			include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-talk-to-expert-form.php';

			if ( class_exists( 'Track_Orders_For_Woocommerce_Onboarding_Steps' ) ) {
				$msp_onboard_steps = new Track_Orders_For_Woocommerce_Onboarding_Steps();
			}

			if ( class_exists( 'Track_Orders_For_Woocommerce_Talk_To_Expert_Form' ) ) {
				new Track_Orders_For_Woocommerce_Talk_To_Expert_Form();
			}
		} else {

			// The class responsible for defining all actions that occur in the public-facing side of the site.
			include_once plugin_dir_path( dirname( __FILE__ ) ) . 'public/class-track-orders-for-woocommerce-public.php';

		}
		/**
		 * The class responsible for the rules based estimated delivery date.
		 *
		 * @since 1.3.0
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-estimated-delivery.php';

		// Multi-vendor (Dokan, WCFM, WC Vendors) shipment tracking.
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/multi-vendor/class-track-orders-for-woocommerce-vendor-integration.php';
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/multi-vendor/class-track-orders-for-woocommerce-multi-vendor.php';
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/multi-vendor/class-track-orders-for-woocommerce-vendor-dokan.php';
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/multi-vendor/class-track-orders-for-woocommerce-vendor-wcfm.php';
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/multi-vendor/class-track-orders-for-woocommerce-vendor-wcvendors.php';

		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'package/rest-api/class-track-orders-for-woocommerce-rest-api.php';
		/**
		 * The class responsible for registering the Gutenberg blocks.
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-blocks.php';

		// Reusable "add tracking to order" service and the CSV bulk tracking import (since 1.3.0).
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-tracking-service.php';
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-tracking-import.php';

		/**
		 * This class responsible for defining common functionality
		 * of the plugin.
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'common/class-track-orders-for-woocommerce-common.php';
		// "Where is my order?" assistant (frontend widget, AJAX endpoints, settings).
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/wismo/class-track-orders-for-woocommerce-wismo-answer-engine.php';
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/wismo/class-track-orders-for-woocommerce-wismo.php';

		/**
		 * The class responsible for the automatic carrier status sync.
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-carrier-sync.php';

		$this->loader = new Track_Orders_For_Woocommerce_Loader();
		/**
		 * Shared tracking save routine and shipping-plugin auto import integrations.
		 *
		 * @since 1.3.0
		 */
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-wps-tofw-tracking-service.php';
		$integrations_dir = plugin_dir_path( dirname( __FILE__ ) ) . 'includes/integrations/';
		include_once $integrations_dir . 'interface-wps-tofw-shipping-integration.php';
		include_once $integrations_dir . 'abstract-class-wps-tofw-shipping-integration.php';
		include_once $integrations_dir . 'class-wps-tofw-integrations-manager.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-shipstation.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-woocommerce-shipping.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-shipment-tracking.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-shippo.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-sendcloud.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-printful.php';
		include_once $integrations_dir . 'class-wps-tofw-integration-printify.php';

		// Register the shipping-plugin auto import hooks now that the loader exists.
		$this->track_orders_for_woocommerce_shipping_integration_hooks();

		// Delivery alerts & shipping analytics.
		include_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-track-orders-for-woocommerce-shipment-insights.php';

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the Track_Orders_For_Woocommerce_I18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since 1.0.0
	 */
	private function track_orders_for_woocommerce_locale() {

		$plugin_i18n = new Track_Orders_For_Woocommerce_I18n();

		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );

	}

	/**
	 * Register all of the hooks related to the estimated delivery date feature.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_estimated_delivery_hooks() {

		$tofw_plugin_edd = new Track_Orders_For_Woocommerce_Estimated_Delivery();
		$tofw_plugin_edd->register_hooks( $this->loader );

	}

	/**
	 * Define the name of the hook to save admin notices for this plugin.
	 *
	 * @since 1.0.0
	 */
	private function wps_saved_notice_hook_name() {
		$wps_plugin_name                            = ! empty( explode( '/', plugin_basename( __FILE__ ) ) ) ? explode( '/', plugin_basename( __FILE__ ) )[0] : '';
		$wps_plugin_settings_saved_notice_hook_name = $wps_plugin_name . '_settings_saved_notice';
		return $wps_plugin_settings_saved_notice_hook_name;
	}

	/**
	 * Register all of the hooks related to the Gutenberg blocks.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_block_hooks() {

		$tofw_plugin_blocks = new Track_Orders_For_Woocommerce_Blocks( $this->tofw_get_plugin_name(), $this->tofw_get_version() );

		$this->loader->add_action( 'init', $tofw_plugin_blocks, 'wps_tofw_register_blocks' );

		// Legacy "WPSwings Tracking Info" embed block must be registered on both admin and frontend.
		if ( ! class_exists( 'Track_Orders_For_Woocommerce_Admin' ) ) {
			include_once plugin_dir_path( dirname( __FILE__ ) ) . 'admin/class-track-orders-for-woocommerce-admin.php';
		}
		$tofw_plugin_embed_block = new Track_Orders_For_Woocommerce_Admin( $this->tofw_get_plugin_name(), $this->tofw_get_version() );
		$this->loader->add_action( 'init', $tofw_plugin_embed_block, 'register_google_embed_blocks' );
	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since 1.0.0
	 */
	private function track_orders_for_woocommerce_admin_hooks() {
		$tofw_plugin_admin = new Track_Orders_For_Woocommerce_Admin( $this->tofw_get_plugin_name(), $this->tofw_get_version() );

		$this->loader->add_action( 'admin_enqueue_scripts', $tofw_plugin_admin, 'tofw_admin_enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $tofw_plugin_admin, 'tofw_admin_enqueue_scripts' );

		// Add settings menu for Track Orders For Woocommerce.
		$this->loader->add_action( 'admin_menu', $tofw_plugin_admin, 'tofw_options_page' );
		$this->loader->add_action( 'admin_menu', $tofw_plugin_admin, 'wps_tofw_remove_default_submenu', 50 );

		// All admin actions and filters after License Validation goes here.
		$this->loader->add_filter( 'wps_add_plugins_menus_array', $tofw_plugin_admin, 'tofw_admin_submenu_page', 15 );
		$this->loader->add_filter( 'tofw_track_order_array', $tofw_plugin_admin, 'tofw_track_order_settings_page', 10 );
		$this->loader->add_filter( 'tofw_general_settings_array', $tofw_plugin_admin, 'tofw_admin_general_settings_page', 10 );
		$this->loader->add_filter( 'tofw_custom_order_status_array', $tofw_plugin_admin, 'tofw_custom_order_status_setting_page', 10 );
		$this->loader->add_action( 'tofw_track_order_gmap_settings_array', $tofw_plugin_admin, 'tofw_track_order_gmap_settings_callback' );
		$this->loader->add_action( 'tofw_shipping_services_settings_array', $tofw_plugin_admin, 'tofw_shipping_services_settings_callback' );
		$this->loader->add_filter( 'tofw_track_order_partial_shipement_array', $tofw_plugin_admin, 'tofw_track_order_partial_shipement_array_callbck', 10 );

		// Saving tab settings.
		$this->loader->add_action( 'wps_tofw_settings_saved_notice', $tofw_plugin_admin, 'tofw_admin_save_tab_settings' );

		// Developer's Hook Listing. wps_tofw_save_edit_custom_order_status.
		$this->loader->add_action( 'tofw_developer_admin_hooks_array', $tofw_plugin_admin, 'wps_developer_admin_hooks_listing' );
		$this->loader->add_action( 'tofw_developer_public_hooks_array', $tofw_plugin_admin, 'wps_developer_public_hooks_listing' );

		$this->loader->add_action( 'wp_ajax_wps_tofw_create_custom_order_status', $tofw_plugin_admin, 'wps_tofw_create_custom_order_status_callback' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_delete_custom_order_status', $tofw_plugin_admin, 'wps_tofw_delete_custom_order_status_callback' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_edit_custom_order_status', $tofw_plugin_admin, 'wps_tofw_edit_custom_order_status_callback' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_save_edit_custom_order_status', $tofw_plugin_admin, 'wps_tofw_save_edit_custom_order_status_callback' );
		$this->loader->add_action( 'wp_ajax_wps_selected_template', $tofw_plugin_admin, 'wps_selected_template_callback' );

		$this->loader->add_action( 'wp_ajax_wps_tofw_insert_address_for_tracking', $tofw_plugin_admin, 'wps_tofw_insert_address_for_tracking' );
		$this->loader->add_action( 'admin_menu', $tofw_plugin_admin, 'wps_tofw_tracking_order_meta_box' );

		$this->loader->add_action( 'woocommerce_process_shop_order_meta', $tofw_plugin_admin, 'wps_tofw_save_delivery_date_meta', 10, 2 );
		$this->loader->add_action( 'woocommerce_process_shop_order_meta', $tofw_plugin_admin, 'wps_tofw_save_shipping_services_meta', 10, 2 );
		$this->loader->add_action( 'woocommerce_process_shop_order_meta', $tofw_plugin_admin, 'wps_tofw_save_custom_shipping_cities_meta', 10, 2 );

		$this->loader->add_action( 'manage_woocommerce_page_wc-orders_columns', $tofw_plugin_admin, 'wps_new_column_track_order_column', 10, 2 );
		$this->loader->add_action( 'manage_woocommerce_page_wc-orders_custom_column', $tofw_plugin_admin, 'tofw_track_order_col_column', 10, 2 );

		$this->loader->add_action( 'woocommerce_admin_order_item_headers', $tofw_plugin_admin, 'add_line_item_status_header' );
		$this->loader->add_action( 'woocommerce_admin_order_item_values', $tofw_plugin_admin, 'wps_tofw_add_line_item_status_dropdown',10,3);
		$this->loader->add_action( 'woocommerce_saved_order_items', $tofw_plugin_admin, 'save_line_item_status',10,2);
		$this->loader->add_action( 'admin_head', $tofw_plugin_admin, 'line_item_status_admin_css',10);
		$this->loader->add_action( 'woocommerce_admin_order_items_after_line_items', $tofw_plugin_admin, 'wps_tofw_add_bulk_status_update',10,1);
		$this->loader->add_filter( 'woocommerce_shop_order_list_table_columns', $tofw_plugin_admin, 'wps_tofw_order_list_table_columns',20,1);

		$this->loader->add_action( 'woocommerce_shop_order_list_table_custom_column', $tofw_plugin_admin, 'wps_tofw_shop_order_list_table_custom_column_callback',10,2);
        $this->loader->add_filter( 'manage_edit-shop_order_sortable_columns', $tofw_plugin_admin, 'wps_tofw_shop_order_sortable_columns_callback',10,1);
		$this->loader->add_action( 'pre_get_posts', $tofw_plugin_admin, 'wps_tofw_pre_get_posts_cllbck',20,1);
		$this->loader->add_action( 'woocommerce_order_status_completed', $tofw_plugin_admin, 'wps_tofw_auto_complete_child_orders',20,1);
		$this->loader->add_action( 'woocommerce_order_status_changed', $tofw_plugin_admin, 'wps_update_another_order_on_status_change_hpos', 10, 4 );
		
		$this->loader->add_action('admin_footer', $tofw_plugin_admin, 'wps_tofw_admin_footer', 10);
		$this->loader->add_action('wp_ajax_wps_preview_wc_email', $tofw_plugin_admin, 'wps_preview_wc_email_callback');
		$this->loader->add_action('wp_ajax_wps_save_delay_email_settings', $tofw_plugin_admin, 'wps_save_delay_email_settings_callback');
		$this->loader->add_action( 'wps_check_delivery_delays_cron',$tofw_plugin_admin ,'wps_run_delay_cron_master' );

		// Review request notice after tracking is added to enough orders.
		if ( class_exists( 'Track_Orders_For_Woocommerce_Review_Notice' ) ) {
			$tofw_review_notice = new Track_Orders_For_Woocommerce_Review_Notice();
			$this->loader->add_action( 'admin_enqueue_scripts', $tofw_review_notice, 'wps_tofw_enqueue_scripts' );
			$this->loader->add_action( 'admin_notices', $tofw_review_notice, 'wps_tofw_render_notice' );
			$this->loader->add_action( 'wp_ajax_' . Track_Orders_For_Woocommerce_Review_Notice::AJAX_ACTION, $tofw_review_notice, 'wps_tofw_handle_ajax' );
			$this->loader->add_action( 'woocommerce_process_shop_order_meta', $tofw_review_notice, 'wps_tofw_flush_tracked_count', 99 );
		}

	}

	/**
	 * Register the shipping-plugin tracking auto import hooks.
	 *
	 * Runs on every request type (admin, REST, WC API, cron) because label
	 * plugins report shipments from webhooks / REST calls.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_shipping_integration_hooks() {

		$tofw_integrations_manager = new WPS_TOFW_Integrations_Manager();

		$this->loader->add_action( 'init', $tofw_integrations_manager, 'init', 20 );
		$this->loader->add_filter( 'tofw_shipping_services_settings_array_filter', $tofw_integrations_manager, 'add_settings', 20 );
		$this->loader->add_filter( 'wps_tofw_add_diffrent_shipping_services', $tofw_integrations_manager, 'add_seen_carriers_to_services', 20 );
	}

	/**
	 * Register all of the hooks related to the common functionality
	 * of the plugin.
	 *
	 * @since 1.0.0
	 */
	private function track_orders_for_woocommerce_common_hooks() {

		$tofw_plugin_common = new Track_Orders_For_Woocommerce_Common( $this->tofw_get_plugin_name(), $this->tofw_get_version() );

		$this->loader->add_action( 'wp_enqueue_scripts', $tofw_plugin_common, 'tofw_common_enqueue_styles' );

		$this->loader->add_action( 'wp_enqueue_scripts', $tofw_plugin_common, 'tofw_common_enqueue_scripts' );
		if ( 'on' == get_option( 'wps_tofw_is_plugin_enable' ) ) {
			// Save ajax request for the plugin's multistep.
			$this->loader->add_action( 'wp_ajax_tofw_wps_standard_save_settings_filter', $tofw_plugin_common, 'tofw_wps_standard_save_settings_filter' );
			$this->loader->add_action( 'wp_ajax_nopriv_tofw_wps_standard_save_settings_filter', $tofw_plugin_common, 'tofw_wps_standard_save_settings_filter' );
			if ( self::is_enbale_usage_tracking() ) {
				$this->loader->add_action( 'wpswings_tracker_send_event', $tofw_plugin_common, 'tofw_wpswings_tracker_send_event' );
			}
			// license validation.

			$this->loader->add_filter( 'template_include', $tofw_plugin_common, 'wps_tofw_include_track_order_page', 10, 1 );
			$this->loader->add_action( 'woocommerce_order_status_changed', $tofw_plugin_common, 'wps_tofw_track_order_status', 10, 3 );

			$this->loader->add_action( 'wp_ajax_wps_wot_export_my_orders', $tofw_plugin_common, 'wps_tofw_export_my_orders_callback' );
			$this->loader->add_action( 'wp_ajax_nopriv_wps_tofw_export_my_orders_guest_user', $tofw_plugin_common, 'wps_tofw_export_my_orders_guest_user_callback' );
			$this->loader->add_action( 'admin_init', $tofw_plugin_common, 'wps_tofw_register_custom_order_status' );
			$this->loader->add_action( 'wc_order_statuses', $tofw_plugin_common, 'wps_tofw_add_custom_order_status', 10, 1 );
		}
	}

	/**
	 * Register the multi-vendor (Dokan, WCFM, WC Vendors) shipment tracking hooks.
	 *
	 * Marketplace integrations are only loaded when the marketplace plugin is
	 * active (checked on `plugins_loaded`). Registered on both admin and front
	 * end because vendor dashboards are front end pages saving through admin-ajax.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_multi_vendor_hooks() {
		if ( 'on' != get_option( 'wps_tofw_is_plugin_enable' ) ) {
			return;
		}

		$tofw_multi_vendor = new Track_Orders_For_Woocommerce_Multi_Vendor( $this->tofw_get_version() );

		$this->loader->add_action( 'plugins_loaded', $tofw_multi_vendor, 'wps_tofw_init_vendor_integrations', 20 );
		$this->loader->add_action( 'wp_ajax_wps_tofw_save_vendor_shipment', $tofw_multi_vendor, 'wps_tofw_save_vendor_shipment' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_delete_vendor_shipment', $tofw_multi_vendor, 'wps_tofw_delete_vendor_shipment' );
		$this->loader->add_action( 'woocommerce_order_details_after_order_table', $tofw_multi_vendor, 'wps_tofw_render_customer_vendor_shipments', 20, 1 );
		$this->loader->add_action( 'wps_tofw_after_tracking_order_details', $tofw_multi_vendor, 'wps_tofw_render_customer_vendor_shipments', 10, 1 );
		$this->loader->add_action( 'woocommerce_process_shop_order_meta', $tofw_multi_vendor, 'wps_tofw_release_mirrored_tracking', 20, 2 );
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since 1.0.0
	 */
	private function track_orders_for_woocommerce_public_hooks() {

		$tofw_plugin_public = new Track_Orders_For_Woocommerce_Public( $this->tofw_get_plugin_name(), $this->tofw_get_version() );

		$this->loader->add_action( 'wp_enqueue_scripts', $tofw_plugin_public, 'tofw_public_enqueue_styles' );
		$this->loader->add_action( 'wp_enqueue_scripts', $tofw_plugin_public, 'tofw_public_enqueue_scripts' );
		$this->loader->add_action( 'wp_enqueue_scripts', $tofw_plugin_public, 'tofw_public_enqueue_scripts' );

		$wps_tofw_rma_link = new Wps_Tofw_Rma_Return_Link();
		$this->loader->add_action( 'wps_tofw_render_return_button', $wps_tofw_rma_link, 'render_button', 10, 1 );

		if ( 'on' == get_option( 'wps_tofw_is_plugin_enable' ) ) {
			$this->loader->add_action( 'woocommerce_order_details_after_order_table', $tofw_plugin_public, 'wps_tofw_track_order_button' );
			$this->loader->add_action( 'woocommerce_order_details_before_order_table_items', $tofw_plugin_public, 'wps_tofw_track_order_info', 10, 1 );
			if ( ! in_array( 'track-orders-for-woocommerce-pro/track-orders-for-woocommerce-pro.php', get_option( 'active_plugins', array() ), true ) ) {
				$this->loader->add_action( 'woocommerce_my_account_my_orders_actions', $tofw_plugin_public, 'wps_tofw_add_track_order_button_on_orderpage', 10, 2 );

			}
			$this->loader->add_action( 'woocommerce_before_account_orders', $tofw_plugin_public, 'wps_wot_add_export_button_before_order_table', 10, 1 );
			$this->loader->add_action( 'template_include', $tofw_plugin_public, 'wps_tofw_include_track_order_page', 10, 1 );
			$this->loader->add_action( 'template_include', $tofw_plugin_public, 'wps_tofw_include_guest_track_order_page', 10, 1 );
			$this->loader->add_action( 'template_include', $tofw_plugin_public, 'wps_ordertracking_page', 10, 1 );
			if ('on' == get_option('wps_tofwp_enable_multi_carrier_tracking')) {
				$this->loader->add_action('init', $tofw_plugin_public, 'wps_track_order_shortcodes_multiple_carrier');
			}
			$this->loader->add_action( 'woocommerce_order_details_before_order_table', $tofw_plugin_public, 'wps_tofw_add_tracking_header_myaccount', 10, 1 );
			$this->loader->add_action( 'woocommerce_order_details_after_order_table', $tofw_plugin_public, 'wps_tofw_add_tracking_header_thankyou', 10, 1 );
			$this->loader->add_action( 'woocommerce_thankyou', $tofw_plugin_public, 'wps_run_split_on_order', 10, 1 );
		}
			$this->loader->add_filter( 'body_class', $tofw_plugin_public, 'wps_tofw_add_body_class' );
	}

	/**
	 * Register all of the hooks related to the automatic carrier status sync.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_carrier_sync_hooks() {

		$tofw_carrier_sync = new Track_Orders_For_Woocommerce_Carrier_Sync();

		// Action Scheduler callbacks (run from WP-Cron or async admin-ajax requests).
		$this->loader->add_action( Track_Orders_For_Woocommerce_Carrier_Sync::RECURRING_HOOK, $tofw_carrier_sync, 'run_scheduled' );
		$this->loader->add_action( Track_Orders_For_Woocommerce_Carrier_Sync::BATCH_HOOK, $tofw_carrier_sync, 'run_batch', 10, 1 );

		if ( is_admin() ) {
			$this->loader->add_filter( 'tofw_carrier_sync_settings_array', $tofw_carrier_sync, 'settings_array', 10 );
			$this->loader->add_action( 'admin_init', $tofw_carrier_sync, 'maybe_schedule' );
			$this->loader->add_action( 'update_option_wps_tofw_carrier_sync_enable', $tofw_carrier_sync, 'maybe_schedule' );
			$this->loader->add_action( 'update_option_wps_tofw_carrier_sync_interval', $tofw_carrier_sync, 'maybe_schedule' );
			$this->loader->add_action( 'add_option_wps_tofw_carrier_sync_enable', $tofw_carrier_sync, 'maybe_schedule' );
			$this->loader->add_action( 'admin_post_wps_tofw_carrier_sync_run_now', $tofw_carrier_sync, 'handle_run_now' );
			$this->loader->add_action( 'admin_post_wps_tofw_carrier_sync_order', $tofw_carrier_sync, 'handle_sync_order' );
			$this->loader->add_action( 'add_meta_boxes', $tofw_carrier_sync, 'add_order_metabox' );
		} else {
			$this->loader->add_action( 'wps_tofw_after_tracking_details', $tofw_carrier_sync, 'render_timeline', 10, 1 );
		}
	}

	/**
	 * Register all of the hooks related to the api functionality
	 * of the plugin.
	 *
	 * @since 1.0.0
	 */
	private function track_orders_for_woocommerce_api_hooks() {

		$tofw_plugin_api = new Track_Orders_For_Woocommerce_Rest_Api( $this->tofw_get_plugin_name(), $this->tofw_get_version() );

		$this->loader->add_action( 'rest_api_init', $tofw_plugin_api, 'wps_tofw_add_endpoint' );
		// Allow WooCommerce REST API keys to authenticate requests to the plugin namespace.
		$this->loader->add_filter( 'woocommerce_rest_is_request_to_rest_api', $tofw_plugin_api, 'wps_tofw_allow_wc_rest_authentication' );

	}

	/**
	 * Register the hooks of the "Where is my order?" assistant.
	 * Registered outside the admin/public split because admin-ajax requests run in is_admin().
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_wismo_hooks() {

		$tofw_wismo = new Track_Orders_For_Woocommerce_Wismo( $this->tofw_get_plugin_name(), $this->tofw_get_version() );

		// Admin settings tab.
		$this->loader->add_filter( 'track_orders_for_woocmmerce_admin_settings_tabs', $tofw_wismo, 'add_settings_tab', 20 );
		$this->loader->add_filter( 'wps_tofw_wismo_settings_array', $tofw_wismo, 'settings_fields', 10 );
		$this->loader->add_action( 'wps_tofw_settings_saved_notice', $tofw_wismo, 'save_settings' );

		// Storefront widget.
		$this->loader->add_action( 'wp_enqueue_scripts', $tofw_wismo, 'enqueue_assets' );

		// AJAX endpoints (guest + logged in).
		$this->loader->add_action( 'wp_ajax_wps_tofw_wismo_verify', $tofw_wismo, 'ajax_verify' );
		$this->loader->add_action( 'wp_ajax_nopriv_wps_tofw_wismo_verify', $tofw_wismo, 'ajax_verify' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_wismo_ask', $tofw_wismo, 'ajax_ask' );
		$this->loader->add_action( 'wp_ajax_nopriv_wps_tofw_wismo_ask', $tofw_wismo, 'ajax_ask' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_wismo_my_orders', $tofw_wismo, 'ajax_my_orders' );
		$this->loader->add_action( 'wp_ajax_wps_tofw_wismo_nonce', $tofw_wismo, 'ajax_nonce' );
		$this->loader->add_action( 'wp_ajax_nopriv_wps_tofw_wismo_nonce', $tofw_wismo, 'ajax_nonce' );
	}


	/**
	 * Register hooks of the CSV bulk tracking import.
	 *
	 * Batch hooks are registered in every context because Action Scheduler runs them from
	 * WP-Cron / async requests, not only from wp-admin.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_tracking_import_hooks() {
		$tofw_tracking_import = new Track_Orders_For_Woocommerce_Tracking_Import( $this->tofw_get_version() );

		$this->loader->add_action( Track_Orders_For_Woocommerce_Tracking_Import::BATCH_HOOK, $tofw_tracking_import, 'process_batch', 10, 2 );
		$this->loader->add_action( Track_Orders_For_Woocommerce_Tracking_Import::CLEANUP_HOOK, $tofw_tracking_import, 'cleanup_job', 10, 1 );

		// Keep every tracking number in the shipments list (manual / shipping plugin saves) and show it.
		$this->loader->add_action( 'wps_tofw_tracking_saved', 'Track_Orders_For_Woocommerce_Tracking_Service', 'on_tracking_saved', 20, 4 );
		$this->loader->add_action( 'wps_tofw_after_tracking_details', 'Track_Orders_For_Woocommerce_Tracking_Service', 'render_customer_shipments', 20, 1 );

		if ( is_admin() ) {
			$this->loader->add_filter( 'track_orders_for_woocmmerce_admin_settings_tabs', $tofw_tracking_import, 'add_settings_tab' );
			$this->loader->add_action( 'admin_enqueue_scripts', $tofw_tracking_import, 'enqueue_scripts' );
			$this->loader->add_action( 'wp_ajax_wps_tofw_tracking_import_upload', $tofw_tracking_import, 'ajax_upload' );
			$this->loader->add_action( 'wp_ajax_wps_tofw_tracking_import_validate', $tofw_tracking_import, 'ajax_validate' );
			$this->loader->add_action( 'wp_ajax_wps_tofw_tracking_import_start', $tofw_tracking_import, 'ajax_start' );
			$this->loader->add_action( 'wp_ajax_wps_tofw_tracking_import_progress', $tofw_tracking_import, 'ajax_progress' );
			$this->loader->add_action( 'admin_post_wps_tofw_tracking_import_sample', $tofw_tracking_import, 'download_sample' );
			$this->loader->add_action( 'admin_post_wps_tofw_tracking_import_report', $tofw_tracking_import, 'download_report' );
			$this->loader->add_action( 'add_meta_boxes', 'Track_Orders_For_Woocommerce_Tracking_Service', 'add_shipments_meta_box', 30, 2 );
		}
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since 1.0.0
	 */
	public function tofw_run() {
		$this->loader->tofw_run();
	}

	/**
	 * Register hooks for delivery exception / late shipment alerts and shipping analytics.
	 *
	 * @since 1.3.0
	 */
	private function track_orders_for_woocommerce_shipment_insights_hooks() {
		$insights                = new Track_Orders_For_Woocommerce_Shipment_Insights( $this->tofw_get_plugin_name(), $this->tofw_get_version() );
		$this->shipment_insights = $insights;

		// Settings tabs + settings fields (rendered and saved through the existing settings framework).
		$this->loader->add_filter( 'track_orders_for_woocmmerce_admin_settings_tabs', $insights, 'wps_tofw_add_settings_tabs', 20 );
		$this->loader->add_filter( 'tofw_delivery_alerts_settings_array', $insights, 'wps_tofw_alert_settings_fields', 10 );

		// Schedule handling.
		$this->loader->add_action( 'add_option_wps_tofw_delivery_alerts_enable', $insights, 'wps_tofw_on_enable_option_change' );
		$this->loader->add_action( 'update_option_wps_tofw_delivery_alerts_enable', $insights, 'wps_tofw_on_enable_option_change' );
		$this->loader->add_action( Track_Orders_For_Woocommerce_Shipment_Insights::DAILY_HOOK, $insights, 'wps_tofw_run_daily_check' );
		$this->loader->add_action( Track_Orders_For_Woocommerce_Shipment_Insights::BATCH_HOOK, $insights, 'wps_tofw_process_alert_batch', 10, 1 );

		// Shipped / delivered timestamps.
		$this->loader->add_action( 'woocommerce_order_status_changed', $insights, 'wps_tofw_record_status_timestamps', 30, 4 );
		$this->loader->add_action( 'woocommerce_process_shop_order_meta', $insights, 'wps_tofw_record_tracking_added', 50, 1 );
		$this->loader->add_action( 'wps_tofw_carrier_status_updated', $insights, 'wps_tofw_record_carrier_status', 10, 2 );

		// Upsell click beacon (logged-in and guest).
		$this->loader->add_action( 'wp_ajax_wps_tofw_record_upsell_click', $insights, 'wps_tofw_ajax_record_upsell_click' );
		$this->loader->add_action( 'wp_ajax_nopriv_wps_tofw_record_upsell_click', $insights, 'wps_tofw_ajax_record_upsell_click' );

		if ( is_admin() ) {
			$this->loader->add_action( 'admin_init', $insights, 'wps_tofw_maybe_upgrade_db' );
			$this->loader->add_action( 'admin_init', $insights, 'wps_tofw_maybe_schedule' );
			$this->loader->add_action( 'admin_enqueue_scripts', $insights, 'wps_tofw_admin_enqueue_styles' );
			$this->loader->add_action( 'admin_notices', $insights, 'wps_tofw_admin_notice' );
			$this->loader->add_action( 'wp_dashboard_setup', $insights, 'wps_tofw_register_dashboard_widget' );
			$this->loader->add_action( 'admin_post_wps_tofw_dismiss_delivery_alerts', $insights, 'wps_tofw_dismiss_notice' );
		} elseif ( 'on' === get_option( 'wps_tofw_is_plugin_enable' ) ) {
			$this->loader->add_action( 'template_redirect', $insights, 'wps_tofw_count_tracking_visit' );
			$this->loader->add_action( 'wp_enqueue_scripts', $insights, 'wps_tofw_enqueue_beacon' );
		}
	}

	/**
	 * Delivery alerts & shipping analytics handler.
	 *
	 * @since  1.3.0
	 * @return Track_Orders_For_Woocommerce_Shipment_Insights|null
	 */
	public function tofw_get_shipment_insights() {
		return $this->shipment_insights;
	}

	/**
	 * Check is usage tracking is enable
	 *
	 * @version 1.0.0
	 * @name is_enbale_usage_tracking
	 */
	public static function is_enbale_usage_tracking() {
		$check_is_enable = get_option( 'tofw_enable_tracking', false );
		return ! empty( $check_is_enable ) ? true : false;
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since  1.0.0
	 * @return string    The name of the plugin.
	 */
	public function tofw_get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since  1.0.0
	 * @return Track_Orders_For_Woocommerce_Loader    Orchestrates the hooks of the plugin.
	 */
	public function tofw_get_loader() {
		return $this->loader;
	}


	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since  1.0.0
	 * @return Track_Orders_For_Woocommerce_Onboard    Orchestrates the hooks of the plugin.
	 */
	public function tofw_get_onboard() {
		return $this->msp_onboard;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since  1.0.0
	 * @return string    The version number of the plugin.
	 */
	public function tofw_get_version() {
		return $this->version;
	}

	/**
	 * Check whether the pro add-on is active.
	 *
	 * @return bool
	 */
	public function tofw_is_pro_active() {
		$is_pro_activated = false;
		return (bool) apply_filters( 'track_orders_for_woocmmerce_pro_plugin_activated', $is_pro_activated );
	}

	/**
	 * Get the admin header badge label.
	 *
	 * @return string
	 */
	public function tofw_get_admin_badge_text() {
		return $this->tofw_is_pro_active() ? esc_html__( 'Pro Active', 'track-orders-for-woocommerce' ) : esc_html__( 'Free Active', 'track-orders-for-woocommerce' );
	}

	/**
	 * Get the admin version text.
	 *
	 * @return string
	 */
	public function tofw_get_admin_version_label() {
		$version = $this->tofw_get_version();

		if ( $this->tofw_is_pro_active() && defined( 'TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_VERSION' ) ) {
			$version = TRACK_ORDERS_FOR_WOOCOMMERCE_PRO_VERSION;
		}

		return 'v' . $version;
	}

	/**
	 * Predefined default wps_std_plug tabs.
	 *
	 * @return Array       An key=>value pair of Track Orders For Woocommerce tabs.
	 */
	public function wps_std_plug_default_tabs() {
		$tofw_default_tabs     = array();

		$tofw_default_tabs['track-orders-for-woocommerce-general']       = array(
			'title'       => esc_html__( 'General Setting', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-general',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-general.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-track-order'] = array(
			'title'       => esc_html__( 'Track Order', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-track-order.php',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-track-order.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-custom-orders-status']      = array(
			'title'       => esc_html__( 'Custom Order Status', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-custom-orders-status',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-custom-order-status.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-template']      = array(
			'title'       => esc_html__( 'Template', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-template',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-template.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-partial-shipement']      = array(
			'title'       => esc_html__( 'Partial Shipments', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-track-your-your-order-with-google-map',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-partial-shipement.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-track-your-your-order-with-google-map']      = array(
			'title'       => esc_html__( 'Track Order with Google Maps', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-track-your-your-order-with-google-map',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-track-your-order-with-google-map.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-estimated-delivery'] = array(
			'title'       => esc_html__( 'Estimated Delivery', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-estimated-delivery',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-estimated-delivery.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-shipping-services']      = array(
			'title'       => esc_html__( 'Shipping Services', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-shipping-services',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-shipping-services.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-carrier-sync']      = array(
			'title'       => esc_html__( 'Carrier Status Sync', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-carrier-sync',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-carrier-sync.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-order-api']      = array(
			'title'       => esc_html__( 'Order API', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-order-api',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-order-api.php',
		);
		$tofw_default_tabs =
		// desc - filter for trial.
		apply_filters( 'track_orders_for_woocmmerce_admin_settings_tabs', $tofw_default_tabs );

		$is_pro_activated = $this->tofw_is_pro_active();

		
		$tofw_default_tabs['track-orders-for-woocommerce-overview']      = array(
			'title'       => esc_html__( 'Overview', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-overview',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-overview.php',
		);
		$tofw_default_tabs['track-orders-for-woocommerce-developer']     = array(
			'title'       => esc_html__( 'Developer', 'track-orders-for-woocommerce' ),
			'name'        => 'track-orders-for-woocommerce-developer',
			'file_path'   => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-developer.php',
		);

		return $tofw_default_tabs;
	}

	/**
	 * Locate and load appropriate tempate.
	 *
	 * @since 1.0.0
	 * @param string $path   path file for inclusion.
	 * @param array  $file_name parameters to pass to the file for access.
	 */
	public function wps_tofw_plug_load_template( $path, $file_name ) {
		$tofw_file_path = apply_filters( 'wps_tofw_pro_tab_template_html', $path, $file_name );

		if ( file_exists( $path ) ) {

			include( $path );

		} else {
			/* translators: %s: file path */
			$etmfw_notice = sprintf( esc_html__( 'Unable to locate file at location "%s". Some features may not work properly in this plugin. Please contact us!', 'track-orders-for-woocommerce' ), $path );
			$this->wps_std_plug_admin_notice( $etmfw_notice, 'error' );
		}
	}

	/**
	 * Show admin notices.
	 *
	 * @param string $tofw_message Message to display.
	 * @param string $type        notice type, accepted values - error/update/update-nag.
	 * @since 1.0.0
	 */
	public static function wps_std_plug_admin_notice( $tofw_message, $type = 'error' ) {

		$tofw_classes = 'notice ';

		switch ( $type ) {

			case 'update':
				$tofw_classes .= 'updated is-dismissible';
				break;

			case 'update-nag':
				$tofw_classes .= 'update-nag is-dismissible';
				break;

			case 'success':
				$tofw_classes .= 'notice-success is-dismissible';
				break;

			default:
				$tofw_classes .= 'notice-error is-dismissible';
		}

		$tofw_notice  = '<div class="' . esc_attr( $tofw_classes ) . '">';
		$tofw_notice .= '<p>' . esc_html( $tofw_message ) . '</p>';
		$tofw_notice .= '</div>';

		echo wp_kses_post( $tofw_notice );
	}


	/**
	 * Show WordPress and server info.
	 *
	 * @return Array $tofw_system_data       returns array of all WordPress and server related information.
	 * @since  1.0.0
	 */
	public function wps_std_plug_system_status() {
		global $wpdb;
		$tofw_system_status    = array();
		$tofw_wordpress_status = array();
		$tofw_system_data      = array();

		// Get the web server.
		$tofw_system_status['web_server'] = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';

		// Get PHP version.
		$tofw_system_status['php_version'] = function_exists( 'phpversion' ) ? phpversion() : __( 'N/A (phpversion function does not exist)', 'track-orders-for-woocommerce' );

		// Get the server's IP address.
		$tofw_system_status['server_ip'] = isset( $_SERVER['SERVER_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) ) : '';

		// Get the server's port.
		$tofw_system_status['server_port'] = isset( $_SERVER['SERVER_PORT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_PORT'] ) ) : '';

		// Get the uptime.
		$tofw_system_status['uptime'] = __( 'N/A', 'track-orders-for-woocommerce' );

		// Get the server path.
		$tofw_system_status['server_path'] = defined( 'ABSPATH' ) ? ABSPATH : __( 'N/A (ABSPATH constant not defined)', 'track-orders-for-woocommerce' );

		// Get the OS.
		$tofw_system_status['os'] = function_exists( 'php_uname' ) ? php_uname( 's' ) : __( 'N/A (php_uname function does not exist)', 'track-orders-for-woocommerce' );

		// Get WordPress version.
		$tofw_wordpress_status['wp_version'] = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'version' ) : __( 'N/A (get_bloginfo function does not exist)', 'track-orders-for-woocommerce' );

		// Get and count active WordPress plugins.
		$tofw_wordpress_status['wp_active_plugins'] = function_exists( 'get_option' ) ? count( get_option( 'active_plugins' ) ) : __( 'N/A (get_option function does not exist)', 'track-orders-for-woocommerce' );

		// See if this site is multisite or not.
		$tofw_wordpress_status['wp_multisite'] = function_exists( 'is_multisite' ) && is_multisite() ? __( 'Yes', 'track-orders-for-woocommerce' ) : __( 'No', 'track-orders-for-woocommerce' );

		// See if WP Debug is enabled.
		$tofw_wordpress_status['wp_debug_enabled'] = defined( 'WP_DEBUG' ) ? __( 'Yes', 'track-orders-for-woocommerce' ) : __( 'No', 'track-orders-for-woocommerce' );

		// See if WP Cache is enabled.
		$tofw_wordpress_status['wp_cache_enabled'] = defined( 'WP_CACHE' ) ? __( 'Yes', 'track-orders-for-woocommerce' ) : __( 'No', 'track-orders-for-woocommerce' );

		// Get the total number of WordPress users on the site.
		$tofw_wordpress_status['wp_users'] = function_exists( 'count_users' ) ? count_users() : __( 'N/A (count_users function does not exist)', 'track-orders-for-woocommerce' );

		// Get the number of published WordPress posts.
		$tofw_wordpress_status['wp_posts'] = wp_count_posts()->publish >= 1 ? wp_count_posts()->publish : __( '0', 'track-orders-for-woocommerce' );

		// Get PHP memory limit.
		$tofw_system_status['php_memory_limit'] = function_exists( 'ini_get' ) ? (int) ini_get( 'memory_limit' ) : __( 'N/A (ini_get function does not exist)', 'track-orders-for-woocommerce' );

		// Get the PHP error log path.
		$tofw_system_status['php_error_log_path'] = ! ini_get( 'error_log' ) ? __( 'N/A', 'track-orders-for-woocommerce' ) : ini_get( 'error_log' );

		// Get PHP max upload size.
		$tofw_system_status['php_max_upload'] = function_exists( 'ini_get' ) ? (int) ini_get( 'upload_max_filesize' ) : __( 'N/A (ini_get function does not exist)', 'track-orders-for-woocommerce' );

		// Get PHP max post size.
		$tofw_system_status['php_max_post'] = function_exists( 'ini_get' ) ? (int) ini_get( 'post_max_size' ) : __( 'N/A (ini_get function does not exist)', 'track-orders-for-woocommerce' );

		// Get the PHP architecture.
		if ( PHP_INT_SIZE == 4 ) {
			$tofw_system_status['php_architecture'] = '32-bit';
		} elseif ( PHP_INT_SIZE == 8 ) {
			$tofw_system_status['php_architecture'] = '64-bit';
		} else {
			$tofw_system_status['php_architecture'] = 'N/A';
		}

		// Get server host name.
		$tofw_system_status['server_hostname'] = function_exists( 'gethostname' ) ? gethostname() : __( 'N/A (gethostname function does not exist)', 'track-orders-for-woocommerce' );

		// Show the number of processes currently running on the server.
		$tofw_system_status['processes'] = __( 'N/A', 'track-orders-for-woocommerce' );

		// Get the memory usage.
		$tofw_system_status['memory_usage'] = function_exists( 'memory_get_peak_usage' ) ? round( memory_get_peak_usage( true ) / 1024 / 1024, 2 ) : 0;

		// Get CPU usage.
		// Check to see if system is Windows, if so then use an alternative since sys_getloadavg() won't work.
		if ( stristr( PHP_OS, 'win' ) ) {
			$tofw_system_status['is_windows']        = true;
			$tofw_system_status['windows_cpu_usage'] = __( 'N/A', 'track-orders-for-woocommerce' );
		}

		// Get the memory limit.
		$tofw_system_status['memory_limit'] = function_exists( 'ini_get' ) ? (int) ini_get( 'memory_limit' ) : __( 'N/A (ini_get function does not exist)', 'track-orders-for-woocommerce' );

		// Get the PHP maximum execution time.
		$tofw_system_status['php_max_execution_time'] = function_exists( 'ini_get' ) ? ini_get( 'max_execution_time' ) : __( 'N/A (ini_get function does not exist)', 'track-orders-for-woocommerce' );

		// Get outgoing IP address.
		$tofw_system_status['outgoing_ip'] = __( 'N/A', 'track-orders-for-woocommerce' );

		$tofw_system_data['php'] = $tofw_system_status;
		$tofw_system_data['wp']  = $tofw_wordpress_status;

		return $tofw_system_data;
	}

	/**
	 * Generate html components.
	 *
	 * @param string $tofw_components html to display.
	 * @since 1.0.0
	 */
	public function wps_std_plug_generate_html( $tofw_components = array() ) {
		if ( is_array( $tofw_components ) && ! empty( $tofw_components ) ) {
			foreach ( $tofw_components as $tofw_component ) {

				if ( ! empty( $tofw_component['type'] ) && ! empty( $tofw_component['id'] ) ) {
					switch ( $tofw_component['type'] ) {

						case 'hidden':
						case 'number':
						case 'email':
						case 'text':
							?>
						<div class="wps-form-group wps-msp-<?php echo esc_attr( $tofw_component['type'] ); ?> <?php echo isset( $tofw_component['classname'] ) ? esc_attr( $tofw_component['classname'] ) : ''; ?>">
							<div class="wps-form-group__label">
								<label for="<?php echo esc_attr( $tofw_component['id'] ); ?>" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control">
								<label class="mdc-text-field mdc-text-field--outlined">
									<span class="mdc-notched-outline">
										<span class="mdc-notched-outline__leading"></span>
										<span class="mdc-notched-outline__notch">
							<?php if ( 'number' != $tofw_component['type'] ) { ?>
												<span class="mdc-floating-label" id="my-label-id" style=""><?php echo ( isset( $tofw_component['placeholder'] ) ? esc_attr( $tofw_component['placeholder'] ) : '' ); ?></span>
						<?php } ?>
										</span>
										<span class="mdc-notched-outline__trailing"></span>
									</span>
									<input
									class="mdc-text-field__input <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>" 
									name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
									id="<?php echo esc_attr( $tofw_component['id'] ); ?>"
									type="<?php echo esc_attr( $tofw_component['type'] ); ?>"
									value="<?php echo ( isset( $tofw_component['value'] ) ? esc_attr( $tofw_component['value'] ) : '' ); ?>"
									placeholder="<?php echo ( isset( $tofw_component['placeholder'] ) ? esc_attr( $tofw_component['placeholder'] ) : '' ); ?>"
									>
								</label>
								<div class="mdc-text-field-helper-line">
									<div class="mdc-text-field-helper-text--persistent wps-helper-text" id="" aria-hidden="true"><?php echo ( isset( $tofw_component['description'] ) ?  wp_kses_post( $tofw_component['description'] ) : '' ); ?></div>
								</div>
							</div>
						</div>
							<?php
							break;
						case 'custom_status':
							require_once TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/class-wps-custom-order-status.php';
							break;
						case 'password':
							?>
						<div class="wps-form-group ">
							<div class="wps-form-group__label">
								<label for="<?php echo esc_attr( $tofw_component['id'] ); ?>" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control">
								<label class="mdc-text-field mdc-text-field--outlined mdc-text-field--with-trailing-icon">
									<span class="mdc-notched-outline">
										<span class="mdc-notched-outline__leading"></span>
										<span class="mdc-notched-outline__notch">
										</span>
										<span class="mdc-notched-outline__trailing"></span>
									</span>
									<input 
									class="mdc-text-field__input <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?> wps-form__password" 
									name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
									id="<?php echo esc_attr( $tofw_component['id'] ); ?>"
									type="<?php echo esc_attr( $tofw_component['type'] ); ?>"
									value="<?php echo ( isset( $tofw_component['value'] ) ? esc_attr( $tofw_component['value'] ) : '' ); ?>"
									placeholder="<?php echo ( isset( $tofw_component['placeholder'] ) ? esc_attr( $tofw_component['placeholder'] ) : '' ); ?>"
									>
									<i class="material-icons mdc-text-field__icon mdc-text-field__icon--trailing wps-password-hidden" tabindex="0" role="button">visibility</i>
								</label>
								<div class="mdc-text-field-helper-line">
									<div class="mdc-text-field-helper-text--persistent wps-helper-text" id="" aria-hidden="true"><?php echo ( isset( $tofw_component['description'] ) ? esc_attr( $tofw_component['description'] ) : '' ); ?></div>
								</div>
							</div>
						</div>
							<?php
							break;

						case 'textarea':
							?>
						<div class="wps-form-group">
							<div class="wps-form-group__label">
								<label class="wps-form-label" for="<?php echo esc_attr( $tofw_component['id'] ); ?>"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control">
								<label class="mdc-text-field mdc-text-field--outlined mdc-text-field--textarea"      for="text-field-hero-input">
									<span class="mdc-notched-outline">
										<span class="mdc-notched-outline__leading"></span>
										<span class="mdc-notched-outline__notch">
											<span class="mdc-floating-label"><?php echo ( isset( $tofw_component['placeholder'] ) ? esc_attr( $tofw_component['placeholder'] ) : '' ); ?></span>
										</span>
										<span class="mdc-notched-outline__trailing"></span>
									</span>
									<span class="mdc-text-field__resizer">
										<textarea class="mdc-text-field__input <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>" rows="2" cols="25" aria-label="Label" name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>" id="<?php echo esc_attr( $tofw_component['id'] ); ?>" placeholder="<?php echo ( isset( $tofw_component['placeholder'] ) ? esc_attr( $tofw_component['placeholder'] ) : '' ); ?>"><?php echo ( isset( $tofw_component['value'] ) ? esc_textarea( $tofw_component['value'] ) : '' ); // WPCS: XSS ok. ?></textarea>
									</span>
								</label>
							</div>
						</div>
							<?php
							break;

						case 'select':
						case 'multiselect':
							?>
						<div class="wps-form-group <?php echo esc_attr( $pro_group_tag ); ?>">
							<div class="wps-form-group__label">
								<label class="wps-form-label" for="<?php echo esc_attr( $tofw_component['id'] ); ?>"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control">
								<div class="wps-form-select">
									<select id="<?php echo esc_attr( $tofw_component['id'] ); ?>" name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?><?php echo ( 'multiselect' === $tofw_component['type'] ) ? '[]' : ''; ?>" id="<?php echo esc_attr( $tofw_component['id'] ); ?>" class="mdl-textfield__input <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>" <?php echo 'multiselect' === $tofw_component['type'] ? 'multiple="multiple"' : ''; ?> >
							<?php
							if ( is_array( $tofw_component['options'] ) ) {
								foreach ( $tofw_component['options'] as $tofw_key => $tofw_val ) {
									?>
											<option value="<?php echo esc_attr( $tofw_key ); ?>"
												<?php
												if ( is_array( $tofw_component['value'] ) ) {
													selected( in_array( (string) $tofw_key, $tofw_component['value'], true ), true );
												} else {
													selected( $tofw_component['value'], (string) $tofw_key );
												}
												?>
												>
												<?php echo esc_html( $tofw_val ); ?>
											</option>
											<?php 
								}
							}
							?>
									</select>
									<label class="mdl-textfield__label wps-helper-text" for="<?php echo esc_attr( $tofw_component['id'] ); ?>"><?php echo ( isset( $tofw_component['description'] ) ? esc_attr( $tofw_component['description'] ) : '' ); ?></label>
								</div>
							</div>
						</div>

							<?php
							break;

						case 'checkbox':
							?>
						<div class="wps-form-group <?php echo esc_attr( $pro_group_tag ); ?>">
							<div class="wps-form-group__label">
								<label for="<?php echo esc_attr( $tofw_component['id'] ); ?>" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control wps-pl-4">
								<div class="mdc-form-field">
									<div class="mdc-checkbox">
										<input 
										name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
										id="<?php echo esc_attr( $tofw_component['id'] ); ?>"
										type="checkbox"
										class="mdc-checkbox__native-control <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>"
										value="<?php echo ( isset( $tofw_component['value'] ) ? esc_attr( $tofw_component['value'] ) : '' ); ?>"
							<?php checked( $tofw_component['value'], '1' ); ?>
										/>
										<div class="mdc-checkbox__background">
											<svg class="mdc-checkbox__checkmark" viewBox="0 0 24 24">
												<path class="mdc-checkbox__checkmark-path" fill="none" d="M1.73,12.91 8.1,19.28 22.79,4.59"/>
											</svg>
											<div class="mdc-checkbox__mixedmark"></div>
										</div>
										<div class="mdc-checkbox__ripple"></div>
									</div>
									<label for="checkbox-1"><?php echo ( isset( $tofw_component['description'] ) ? esc_attr( $tofw_component['description'] ) : '' ); ?></label>
								</div>
							</div>
						</div>
							<?php
							break;

						case 'radio':
							?>
						<div class="wps-form-group">
							<div class="wps-form-group__label">
								<label for="<?php echo esc_attr( $tofw_component['id'] ); ?>" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control wps-pl-4">
								<div class="wps-flex-col">
							<?php
							foreach ( $tofw_component['options'] as $tofw_radio_key => $tofw_radio_val ) {
								?>
										<div class="mdc-form-field">
											<div class="mdc-radio">
												<input
												name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
												value="<?php echo esc_attr( $tofw_radio_key ); ?>"
												type="radio"
												class="mdc-radio__native-control <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>"
								<?php checked( $tofw_radio_key, $tofw_component['value'] ); ?>
												>
												<div class="mdc-radio__background">
													<div class="mdc-radio__outer-circle"></div>
													<div class="mdc-radio__inner-circle"></div>
												</div>
												<div class="mdc-radio__ripple"></div>
											</div>
											<label for="radio-1"><?php echo esc_html( $tofw_radio_val ); ?></label>
										</div>    
								<?php
							}
							?>
								</div>
							</div>
						</div>
							<?php
							break;

						case 'radio-switch-copy':
							?>

							<div class="wps-form-group <?php echo esc_attr( $pro_group_tag ); ?>">
							<div class="wps-form-group__label">
								<label for="" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control">
								<div class="wps-tofw-switch-actions">
									<div class="mdc-switch">
										<div class="mdc-switch__track"></div>
										<div class="mdc-switch__thumb-underlay">
											<div class="mdc-switch__thumb"></div>
											<input name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>" type="checkbox" id="<?php echo esc_html( $tofw_component['id'] ); ?>" value="on" class="mdc-switch__native-control <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>" role="switch" aria-checked="
																<?php
																if ( 'on' == $tofw_component['value'] ) {
																	echo 'true';
																} else {
																	echo 'false';
																}
																?>
							"
											<?php checked( $tofw_component['value'], 'on' ); ?>
											>
										</div>
									</div>
								</div>
								<div class="tofw-shortcode-container">
								<span class="tofw-shortcode"><?php echo ( isset( $tofw_component['shortcode'] ) ? esc_attr( $tofw_component['shortcode'] ) : '' ); ?></span>
								<span class="tofw-copy-shortcode dashicons dashicons-admin-page"></span>
								<span class="tofw-copy-feedback" style="display: none;">Copied!</span>
								<span><?php echo ( isset( $tofw_component['description'] ) ? esc_attr( $tofw_component['description'] ) : '' ); ?></span>
							</div>
							</div>
						</div>

							<?php
							break;

						case 'radio-switch':
							?>

						<div class="wps-form-group <?php echo esc_attr( $pro_group_tag ); ?>">
							<div class="wps-form-group__label">
								<label for="" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
							</div>
							<div class="wps-form-group__control">
								<div>
									<div class="mdc-switch">
										<div class="mdc-switch__track"></div>
										<div class="mdc-switch__thumb-underlay">
											<div class="mdc-switch__thumb"></div>
											<input name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>" type="checkbox" id="<?php echo esc_html( $tofw_component['id'] ); ?>" value="on" class="mdc-switch__native-control <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>" role="switch" aria-checked="
																	<?php
																	if ( 'on' == $tofw_component['value'] ) {
																		echo 'true';
																	} else {
																		echo 'false';
																	}
																	?>
							"
											<?php checked( $tofw_component['value'], 'on' ); ?>
											>
										</div>
									</div>
									<?php if ( isset( $tofw_component['configure'] ) && 'yes' === $tofw_component['configure'] && 'on' === get_option( 'wps_tofw_enable_order_delay_notification' ) ) { ?>
										<button class="button button-primary  <?php echo esc_attr( $tofw_component['configure-class'] ); ?>"><?php esc_html_e( 'Configure', 'track-orders-for-woocommerce' ); ?></button>
									<?php } ?>
								</div>
								<div class="mdc-text-field-helper-line">
									<div class="mdc-text-field-helper-text--persistent wps-helper-text" id="" aria-hidden="true"><?php echo ( isset( $tofw_component['description'] ) ? esc_attr( $tofw_component['description'] ) : '' ); ?></div>
								</div>
							</div>
						</div>
							<?php
							break;

						case 'button':
							?>
						<div class="wps-form-group <?php echo ( isset( $tofw_component['main-class'] ) ? esc_html( $tofw_component['main-class'] ) : '' ); ?>" style="display: flex; justify-content: flex-end !important;">
							<div class="wps-form-group__label"></div>
							<div class="wps-form-group__control">
								<button class="mdc-button mdc-button--raised" name= "<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
									id="<?php echo esc_attr( $tofw_component['id'] ); ?>"> <span class="mdc-button__ripple"></span>
									<span class="mdc-button__label <?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>"><?php echo ( isset( $tofw_component['button_text'] ) ? esc_html( $tofw_component['button_text'] ) : '' ); ?></span>
								</button>
							</div>
						</div>

							<?php
							break;

						case 'temp-select':
							?>
									<div class="wps-form-group wps-wpg-<?php echo esc_attr( array_key_exists( 'type', $tofw_component ) ? $tofw_component['type'] : '' ); ?>">
										<div class="wps-form-group__label">
											<label for="<?php echo esc_attr( array_key_exists( 'id', $tofw_component ) ? $tofw_component['id'] : '' ); ?>" class="wps-form-label"><?php echo esc_html( array_key_exists( 'title', $tofw_component ) ? $tofw_component['title'] : '' ); ?></label>
										</div>
										<div class="wps-form-group__control">
									<?php
										?>
											<div class="wpg_invoice_preview_options">
										<?php
										foreach ( $tofw_component['value'] as $tofw_sub_component ) {
											$preview_title = isset( $tofw_sub_component['title'] ) ? $tofw_sub_component['title'] : '';
											?>
												<label class="wpg_invoice_preview_wrap" for="<?php echo esc_attr( array_key_exists( 'id', $tofw_sub_component ) ? $tofw_sub_component['id'] : '' ); ?>">
													<span class="wpg_invoice_preview_card">
														<img src="<?php echo ( isset( $tofw_sub_component['src'] ) ? esc_attr( $tofw_sub_component['src'] ) : '' ); ?>" alt="<?php echo esc_attr( $preview_title ); ?>" loading="lazy">
													</span>
													<span class="wpg_invoice_preview_meta">
														<input 
														class="<?php echo esc_attr( array_key_exists( 'class', $tofw_sub_component ) ? $tofw_sub_component['class'] : '' ); ?>" 
														name="<?php echo esc_attr( array_key_exists( 'name', $tofw_sub_component ) ? $tofw_sub_component['name'] : '' ); ?>"
														id="<?php echo esc_attr( array_key_exists( 'id', $tofw_sub_component ) ? $tofw_sub_component['id'] : '' ); ?>"
														type="<?php echo esc_attr( array_key_exists( 'type', $tofw_sub_component ) ? $tofw_sub_component['type'] : '' ); ?>"
														value="<?php echo esc_attr( array_key_exists( 'value', $tofw_sub_component ) ? $tofw_sub_component['value'] : '' ); ?>"
													<?php checked( $tofw_component['selected'], $tofw_sub_component['value'] ); ?>
	
														>
														<span class="screen-reader-text"><?php echo esc_html( $preview_title ); ?></span>
													</span>
												</label>
										<?php } ?>
											</div>
											<div class="mdc-text-field-helper-line">
												<div class="mdc-text-field-helper-text--persistent wps-helper-text" id="" aria-hidden="true"><?php echo wp_kses_post( array_key_exists( 'description', $tofw_component ) ? $tofw_component['description'] : '' ); ?></div>
											</div>
										</div>
									</div>
										<?php
							break;
						case 'color':
						case 'date':
						case 'file':
							?>
							<div class="wps-form-group wps-msp-<?php echo esc_attr( $tofw_component['type'] ); ?>">
								<div class="wps-form-group__label">
									<label for="<?php echo esc_attr( $tofw_component['id'] ); ?>" class="wps-form-label"><?php echo ( isset( $tofw_component['title'] ) ? esc_html( $tofw_component['title'] ) : '' ); // WPCS: XSS ok. ?></label>
								</div>
								<div class="wps-form-group__control">
									<label>
										<input 
										class="<?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>" 
										name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
										id="<?php echo esc_attr( $tofw_component['id'] ); ?>"
										type="<?php echo esc_attr( $tofw_component['type'] ); ?>"
										value="<?php echo ( isset( $tofw_component['value'] ) ? esc_attr( $tofw_component['value'] ) : '' ); ?>"
									<?php echo esc_html( ( 'date' === $tofw_component['type'] ) ? 'max=' . gmdate( 'Y-m-d', strtotime( gmdate( 'Y-m-d', mktime() ) . ' + 365 day' ) ) . 'min=' . gmdate( 'Y-m-d' ) . '' : '' ); ?>
										>
									</label>
									<div class="mdc-text-field-helper-line">
										<div class="mdc-text-field-helper-text--persistent wps-helper-text" id="" aria-hidden="true"><?php echo ( isset( $tofw_component['description'] ) ? esc_attr( $tofw_component['description'] ) : '' ); ?></div>
									</div>
								</div>
							</div>
							<?php
							break;

						case 'submit':
							?>
						<tr valign="top">
							<td scope="row">
								<input type="submit" class="button button-primary" 
								name="<?php echo ( isset( $tofw_component['name'] ) ? esc_html( $tofw_component['name'] ) : esc_html( $tofw_component['id'] ) ); ?>"
								id="<?php echo esc_attr( $tofw_component['id'] ); ?>"
								class="<?php echo ( isset( $tofw_component['class'] ) ? esc_attr( $tofw_component['class'] ) : '' ); ?>"
								value="<?php echo esc_attr( $tofw_component['button_text'] ); ?>"
								/>
							</td>
						</tr>
							<?php
							break;

						default:
							break;
					}
				}
			}
		}

	}
}
