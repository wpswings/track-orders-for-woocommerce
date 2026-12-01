<?php
/**
 * Registers the shipping-plugin tracking auto import integrations.
 *
 * @link       https://wpswings.com/
 * @since      1.3.0
 *
 * @package    Track_Orders_For_Woocommerce
 * @subpackage Track_Orders_For_Woocommerce/includes/integrations
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPS_TOFW_Integrations_Manager' ) ) {

	/**
	 * Integrations manager.
	 *
	 * Owns the shared listeners (order notes, order meta), the carrier
	 * mapping, de-duplication and the settings rows.
	 *
	 * @since 1.3.0
	 */
	class WPS_TOFW_Integrations_Manager {

		/**
		 * Order meta holding tracking numbers already imported (de-duplication).
		 */
		const IMPORTED_META = 'wps_tofw_auto_imported_tracking_numbers';

		/**
		 * Option holding carriers seen by the auto import (key => label).
		 */
		const SEEN_CARRIERS_OPTION = 'wps_tofw_auto_import_seen_carriers';

		/**
		 * Integration instances keyed by ID.
		 *
		 * @var WPS_TOFW_Shipping_Integration_Interface[]|null
		 */
		protected $integrations = null;

		/**
		 * True while this manager is saving, to ignore events it triggers itself.
		 *
		 * @var bool
		 */
		protected $importing = false;

		/**
		 * Comment IDs already handled in this request.
		 *
		 * @var int[]
		 */
		protected $handled_notes = array();

		/**
		 * Get all registered integrations.
		 *
		 * @return WPS_TOFW_Shipping_Integration_Interface[]
		 */
		public function get_integrations() {
			if ( null !== $this->integrations ) {
				return $this->integrations;
			}

			$classes = array(
				'WPS_TOFW_Integration_ShipStation',
				'WPS_TOFW_Integration_WooCommerce_Shipping',
				'WPS_TOFW_Integration_Shipment_Tracking',
				'WPS_TOFW_Integration_Shippo',
				'WPS_TOFW_Integration_Sendcloud',
				'WPS_TOFW_Integration_Printful',
				'WPS_TOFW_Integration_Printify',
			);

			/**
			 * Filter the integration classes. Each class must implement
			 * WPS_TOFW_Shipping_Integration_Interface and accept the manager in
			 * its constructor.
			 *
			 * @since 1.3.0
			 * @param string[] $classes Class names.
			 */
			$classes = apply_filters( 'wps_tofw_shipping_integration_classes', $classes );

			$this->integrations = array();
			foreach ( (array) $classes as $class ) {
				if ( ! is_string( $class ) || ! class_exists( $class ) ) {
					continue;
				}
				$integration = new $class( $this );
				if ( $integration instanceof WPS_TOFW_Shipping_Integration_Interface ) {
					$this->integrations[ $integration->get_id() ] = $integration;
				}
			}
			return $this->integrations;
		}

		/**
		 * Enabled integrations whose plugin is active.
		 *
		 * @return WPS_TOFW_Shipping_Integration_Interface[]
		 */
		public function get_active_integrations() {
			$active = array();
			foreach ( $this->get_integrations() as $id => $integration ) {
				if ( $integration->is_enabled() && $integration->is_plugin_active() ) {
					$active[ $id ] = $integration;
				}
			}
			return $active;
		}

		/**
		 * Hook listeners for enabled integrations. Runs on "init".
		 *
		 * @return void
		 */
		public function init() {
			$active = $this->get_active_integrations();
			if ( empty( $active ) ) {
				return;
			}

			$has_meta = false;
			foreach ( $active as $integration ) {
				$integration->register_hooks();
				if ( $integration->get_watched_meta_keys() ) {
					$has_meta = true;
				}
			}

			// Order note fallback (all integrations without a dedicated hook).
			add_action( 'woocommerce_order_note_added', array( $this, 'handle_order_note_added' ), 20, 2 );
			add_action( 'wp_insert_comment', array( $this, 'handle_insert_comment' ), 20, 2 );
			// Notes created through the WooCommerce REST API (Shippo, Printful, Printify ...).
			add_action( 'woocommerce_rest_insert_order_note', array( $this, 'handle_rest_insert_order_note' ), 20, 1 );

			if ( $has_meta ) {
				// CRUD saves (HPOS and posts storage).
				add_action( 'woocommerce_after_order_object_save', array( $this, 'handle_order_saved' ), 20, 1 );
				// Direct update_post_meta() calls (posts storage).
				add_action( 'added_post_meta', array( $this, 'handle_post_meta' ), 20, 4 );
				add_action( 'updated_post_meta', array( $this, 'handle_post_meta' ), 20, 4 );
			}
		}

		/**
		 * Handler for woocommerce_order_note_added.
		 *
		 * @param int      $comment_id Note ID.
		 * @param WC_Order $order      Order.
		 * @return void
		 */
		public function handle_order_note_added( $comment_id, $order ) {
			$comment = get_comment( $comment_id );
			if ( $comment ) {
				$this->process_note( $comment, $order );
			}
		}

		/**
		 * Handler for wp_insert_comment (fallback for notes inserted without the WC action).
		 *
		 * @param int        $comment_id Comment ID.
		 * @param WP_Comment $comment    Comment.
		 * @return void
		 */
		public function handle_insert_comment( $comment_id, $comment ) {
			if ( ! $comment || 'order_note' !== $comment->comment_type ) {
				return;
			}
			$this->process_note( $comment, null );
		}

		/**
		 * Parse an order note with every active integration.
		 *
		 * @param WP_Comment    $comment Note.
		 * @param WC_Order|null $order   Order if known.
		 * @return void
		 */
		protected function process_note( $comment, $order ) {
			if ( $this->importing || in_array( (int) $comment->comment_ID, $this->handled_notes, true ) ) {
				return;
			}
			$this->handled_notes[] = (int) $comment->comment_ID;

			$active      = $this->get_active_integrations();
			$note_based  = array();
			$attributed  = array();
			$client_text = $this->get_rest_client_text();
			foreach ( $active as $id => $integration ) {
				if ( method_exists( $integration, 'uses_order_notes' ) && $integration->uses_order_notes() ) {
					$note_based[ $id ] = true;
					if ( method_exists( $integration, 'matches_brand' ) && $integration->matches_brand( $client_text ) ) {
						$attributed[ $id ] = true;
					}
				}
			}

			foreach ( $active as $id => $integration ) {
				$context  = array(
					// Added through the REST API by this app's key / user (and no other app matches).
					'attributed' => isset( $attributed[ $id ] ) && 1 === count( $attributed ),
					// Only note-based integration enabled.
					'single'     => isset( $note_based[ $id ] ) && 1 === count( $note_based ),
				);
				$shipment = $integration->extract_from_note( $comment->comment_content, $context );
				if ( empty( $shipment['tracking_number'] ) ) {
					continue;
				}
				$order = ( $order instanceof WC_Order ) ? $order : wc_get_order( $comment->comment_post_ID );
				if ( ! $order ) {
					return;
				}
				$this->import_tracking( $order, $shipment['tracking_number'], isset( $shipment['carrier'] ) ? $shipment['carrier'] : '', $id );
				return; // One integration per note.
			}
		}

		/**
		 * Handle an order note created through the WooCommerce REST API.
		 *
		 * Hooked to `woocommerce_rest_insert_order_note`.
		 *
		 * @param WP_Comment $note Note.
		 * @return void
		 */
		public function handle_rest_insert_order_note( $note ) {
			if ( $note instanceof WP_Comment ) {
				$this->process_note( $note, null );
			}
		}

		/**
		 * Lowercase text identifying the current WooCommerce REST API client: API key
		 * description and the API user's login, name and e-mail. Empty outside REST requests.
		 *
		 * @return string
		 */
		protected function get_rest_client_text() {
			if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
				return '';
			}

			global $wpdb;
			$parts = array();

			// Consumer key of the current request (basic auth, query string or OAuth 1.0a).
			$consumer_key = '';
			if ( ! empty( $_SERVER['PHP_AUTH_USER'] ) ) {
				$consumer_key = sanitize_text_field( wp_unslash( $_SERVER['PHP_AUTH_USER'] ) );
			} elseif ( ! empty( $_GET['consumer_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$consumer_key = sanitize_text_field( wp_unslash( $_GET['consumer_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			} elseif ( ! empty( $_REQUEST['oauth_consumer_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$consumer_key = sanitize_text_field( wp_unslash( $_REQUEST['oauth_consumer_key'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			if ( '' !== $consumer_key && function_exists( 'wc_api_hash' ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$parts[] = (string) $wpdb->get_var( $wpdb->prepare( "SELECT description FROM {$wpdb->prefix}woocommerce_api_keys WHERE consumer_key = %s", wc_api_hash( $consumer_key ) ) );
			}

			$user = wp_get_current_user();
			if ( $user && $user->exists() ) {
				$parts[] = $user->user_login;
				$parts[] = $user->display_name;
				$parts[] = $user->user_email;
			}

			/**
			 * Filter the text used to attribute REST API notes to an integration.
			 *
			 * @since 1.3.0
			 * @param string $text Client text (API key description, user names).
			 */
			return strtolower( (string) apply_filters( 'wps_tofw_auto_import_rest_client_text', implode( ' ', $parts ) ) );
		}

		/**
		 * Handler for woocommerce_after_order_object_save.
		 *
		 * @param WC_Order $order Order.
		 * @return void
		 */
		public function handle_order_saved( $order ) {
			if ( $this->importing || ! ( $order instanceof WC_Order ) || 'shop_order_refund' === $order->get_type() ) {
				return;
			}
			foreach ( $this->get_active_integrations() as $integration ) {
				foreach ( $integration->get_watched_meta_keys() as $meta_key ) {
					$value = $order->get_meta( $meta_key, true );
					if ( ! empty( $value ) ) {
						$this->import_meta_shipments( $order, $integration, $meta_key, $value );
					}
				}
			}
		}

		/**
		 * Handler for added_post_meta / updated_post_meta.
		 *
		 * @param int    $meta_id    Meta ID.
		 * @param int    $object_id  Post ID.
		 * @param string $meta_key   Meta key.
		 * @param mixed  $meta_value Meta value.
		 * @return void
		 */
		public function handle_post_meta( $meta_id, $object_id, $meta_key, $meta_value ) {
			if ( $this->importing || empty( $meta_value ) ) {
				return;
			}
			foreach ( $this->get_active_integrations() as $integration ) {
				if ( ! in_array( $meta_key, $integration->get_watched_meta_keys(), true ) ) {
					continue;
				}
				$order = wc_get_order( $object_id );
				if ( $order && 'shop_order_refund' !== $order->get_type() ) {
					$this->import_meta_shipments( $order, $integration, $meta_key, $meta_value );
				}
			}
		}

		/**
		 * Import every shipment found in a meta value.
		 *
		 * @param WC_Order                                $order       Order.
		 * @param WPS_TOFW_Shipping_Integration_Interface $integration Integration.
		 * @param string                                  $meta_key    Meta key.
		 * @param mixed                                   $meta_value  Meta value.
		 * @return void
		 */
		protected function import_meta_shipments( $order, $integration, $meta_key, $meta_value ) {
			$shipments = $integration->extract_from_meta( $meta_key, maybe_unserialize( $meta_value ) );
			foreach ( (array) $shipments as $shipment ) {
				if ( ! empty( $shipment['tracking_number'] ) ) {
					$this->import_tracking( $order, $shipment['tracking_number'], isset( $shipment['carrier'] ) ? $shipment['carrier'] : '', $integration->get_id() );
				}
			}
		}

		/**
		 * Save an imported tracking number through the manual tracking code path.
		 *
		 * @param WC_Order $order           Order.
		 * @param string   $tracking_number Tracking number.
		 * @param string   $carrier         Carrier name as reported by the integration.
		 * @param string   $source          Integration ID.
		 * @return bool True when saved.
		 */
		public function import_tracking( $order, $tracking_number, $carrier, $source ) {
			$tracking_number = strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( (string) $tracking_number ) ) );
			$carrier         = sanitize_text_field( (string) $carrier );
			if ( '' === $tracking_number || ! ( $order instanceof WC_Order ) || $this->importing ) {
				return false;
			}

			// Cheap de-duplication on the object we were given (runs on every order save).
			if ( in_array( $tracking_number, array_map( 'strtoupper', array_filter( (array) $order->get_meta( self::IMPORTED_META, true ), 'strlen' ) ), true ) ) {
				return false;
			}

			// Fresh instance so we never save over a stale object held by the caller.
			$order = wc_get_order( $order->get_id() );
			if ( ! $order ) {
				return false;
			}

			$imported = array_map( 'strtoupper', array_filter( (array) $order->get_meta( self::IMPORTED_META, true ), 'strlen' ) );
			if ( in_array( $tracking_number, $imported, true ) ) {
				return false;
			}

			// Already on the order from another source (manual, tracking API, CSV import):
			// remember it so it is skipped cheaply next time, but never make it current again.
			if ( in_array( $tracking_number, $this->get_order_tracking_numbers( $order ), true ) ) {
				$imported[]      = $tracking_number;
				$this->importing = true;
				try {
					$order->update_meta_data( self::IMPORTED_META, array_values( array_unique( $imported ) ) );
					$order->save();
				} finally {
					$this->importing = false;
				}
				return false;
			}

			$service = $this->map_carrier( $carrier );
			$data    = array(
				'tracking_number' => $tracking_number,
				'carrier'         => $this->get_carrier_display_name( $carrier, $service ),
				'service'         => $service,
				'source'          => $source,
			);

			/**
			 * Filter tracking data before it is saved. Return an empty value to skip.
			 *
			 * @since 1.3.0
			 * @param array    $data  tracking_number, carrier, service, source.
			 * @param WC_Order $order Order.
			 */
			$data = apply_filters( 'wps_tofw_auto_import_tracking_data', $data, $order );
			if ( empty( $data ) || empty( $data['tracking_number'] ) ) {
				return false;
			}

			$this->importing = true;
			try {
				$saved = false;
				// The filter may have changed the number: check it against the order again.
				if ( ! in_array( $this->normalize_tracking_number( $data['tracking_number'] ), $this->get_order_tracking_numbers( $order ), true ) ) {
					$saved = WPS_TOFW_Tracking_Service::save_tracking(
						$order,
						$data['service'],
						$data['tracking_number'],
						array(
							'source'       => $data['source'],
							'carrier_name' => $data['carrier'],
						)
					);
				}

				$imported[] = $data['tracking_number'];
				$order->update_meta_data( self::IMPORTED_META, array_values( array_unique( $imported ) ) );
				if ( $saved ) {
					$order->update_meta_data( 'wps_tofw_auto_import_source', $data['source'] );
					$order->update_meta_data( 'wps_tofw_auto_import_carrier_name', $data['carrier'] );
					$this->remember_carrier( $data['service'], $data['carrier'] );

					$integrations = $this->get_integrations();
					$label        = isset( $integrations[ $data['source'] ] ) ? $integrations[ $data['source'] ]->get_label() : $data['source'];
					$order->add_order_note(
						sprintf(
							/* translators: 1: tracking number, 2: carrier, 3: integration name. */
							__( 'Track Orders: tracking number %1$s (%2$s) imported automatically from %3$s.', 'track-orders-for-woocommerce' ),
							$data['tracking_number'],
							'' !== $data['carrier'] ? $data['carrier'] : __( 'unknown carrier', 'track-orders-for-woocommerce' ),
							$label
						)
					);
				}
				$order->save();
			} finally {
				$this->importing = false;
			}

			return $saved;
		}

		/**
		 * Normalise a tracking number for comparisons (upper case, no whitespace).
		 *
		 * @param string $tracking_number Tracking number.
		 * @return string
		 */
		protected function normalize_tracking_number( $tracking_number ) {
			return strtoupper( (string) preg_replace( '/\s+/', '', (string) $tracking_number ) );
		}

		/**
		 * Every tracking number already stored on the order, whatever added it: the current
		 * number (manual metabox or previous import) and the shipments list written by the
		 * tracking API and the CSV import.
		 *
		 * @param WC_Order $order Order.
		 * @return string[] Normalised tracking numbers.
		 */
		protected function get_order_tracking_numbers( $order ) {
			$numbers   = array( $order->get_meta( 'wps_tofw_package_tracking_number', true ) );
			$shipments = $order->get_meta( 'wps_tofw_tracking_shipments', true );
			foreach ( is_array( $shipments ) ? $shipments : array() as $shipment ) {
				if ( is_array( $shipment ) && isset( $shipment['tracking_number'] ) ) {
					$numbers[] = $shipment['tracking_number'];
				}
			}
			return array_values( array_filter( array_map( array( $this, 'normalize_tracking_number' ), $numbers ), 'strlen' ) );
		}

		/**
		 * Carrier map: normalised carrier name => shipping service key used by
		 * this plugin (see the "wps_tofw_add_diffrent_shipping_services" filter).
		 *
		 * @return array
		 */
		public function get_carrier_map() {
			$map = array(
				'fedex'                     => 'fedex',
				'federalexpress'            => 'fedex',
				'fdx'                       => 'fedex',
				'usps'                      => 'usps',
				'stampscom'                 => 'usps',
				'stamps'                    => 'usps',
				'endicia'                   => 'usps',
				'unitedstatespostalservice' => 'usps',
				'uspostalservice'           => 'usps',
				'canadapost'                => 'canada_post',
				'postescanada'              => 'canada_post',
				'ups'                       => 'ups',
				'dhl'                       => 'dhl',
				'royalmail'                 => 'royal_mail',
				'australiapost'             => 'australia_post',
				'auspost'                   => 'australia_post',
				'postnl'                    => 'postnl',
				'dpd'                       => 'dpd',
				'gls'                       => 'gls',
				'ontrac'                    => 'ontrac',
				'purolator'                 => 'purolator',
				'colissimo'                 => 'colissimo',
				'bpost'                     => 'bpost',
				'hermes'                    => 'evri',
				'evri'                      => 'evri',
				'parcelforce'               => 'parcelforce',
				'asendia'                   => 'asendia',
			);

			/**
			 * Filter the carrier name => shipping service key mapping.
			 * Keys are lower-case with all non alphanumeric characters removed.
			 *
			 * @since 1.3.0
			 * @param array $map Carrier map.
			 */
			return (array) apply_filters( 'wps_tofw_auto_import_carrier_map', $map );
		}

		/**
		 * Map a carrier name to a shipping service key.
		 *
		 * Exact normalised match first, then "starts with" (e.g. "FedEx Ground"
		 * => fedex, "USPS Priority Mail" => usps). Unknown carriers fall back to
		 * a sanitized slug of the name.
		 *
		 * @param string $carrier Carrier name.
		 * @return string
		 */
		public function map_carrier( $carrier ) {
			$normalised = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $carrier ) );
			if ( '' === $normalised ) {
				return '';
			}
			$map = $this->get_carrier_map();
			if ( isset( $map[ $normalised ] ) ) {
				return $map[ $normalised ];
			}
			// Longest key first so "dhlexpress" style keys win over "dhl".
			$keys = array_keys( $map );
			usort(
				$keys,
				function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
			foreach ( $keys as $key ) {
				if ( strlen( $key ) >= 3 && 0 === strpos( $normalised, (string) $key ) ) {
					return $map[ $key ];
				}
			}
			return str_replace( '-', '_', sanitize_title( $carrier ) );
		}

		/**
		 * Display names of the carriers in the carrier map (service key => name).
		 *
		 * @return array
		 */
		public function get_carrier_display_names() {
			$names = array(
				'fedex'          => 'FedEx',
				'usps'           => 'USPS',
				'canada_post'    => 'Canada Post',
				'ups'            => 'UPS',
				'dhl'            => 'DHL',
				'royal_mail'     => 'Royal Mail',
				'australia_post' => 'Australia Post',
				'postnl'         => 'PostNL',
				'dpd'            => 'DPD',
				'gls'            => 'GLS',
				'ontrac'         => 'OnTrac',
				'purolator'      => 'Purolator',
				'colissimo'      => 'Colissimo',
				'bpost'          => 'bpost',
				'evri'           => 'Evri',
				'parcelforce'    => 'Parcelforce',
				'asendia'        => 'Asendia',
			);

			/**
			 * Filter the carrier display names (service key => name) used for
			 * carriers reported in lower case or as a slug (e.g. Shippo "usps").
			 *
			 * @since 1.3.0
			 * @param array $names Display names.
			 */
			return (array) apply_filters( 'wps_tofw_auto_import_carrier_display_names', $names );
		}

		/**
		 * Display name for a carrier reported by a shipping app.
		 *
		 * Shipping apps often send carrier tokens ("usps", "canada_post"). When the
		 * name is just the carrier, or is written all in lower case, the proper name
		 * of the mapped carrier is used; other names keep their original spelling
		 * (e.g. "USPS Priority Mail", "Acme Freight").
		 *
		 * @param string $carrier Carrier name as reported.
		 * @param string $service Mapped shipping service key.
		 * @return string
		 */
		public function get_carrier_display_name( $carrier, $service ) {
			$carrier = trim( (string) $carrier );
			if ( '' === $carrier ) {
				return '';
			}

			$is_lowercase = strtolower( $carrier ) === $carrier;
			$names        = $this->get_carrier_display_names();
			if ( '' !== (string) $service && isset( $names[ $service ] ) && '' !== (string) $names[ $service ] ) {
				$normalised = preg_replace( '/[^a-z0-9]/', '', strtolower( $carrier ) );
				$is_exact   = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $service ) ) === $normalised
					|| preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $names[ $service ] ) ) === $normalised;
				if ( $is_exact || $is_lowercase ) {
					return (string) $names[ $service ];
				}
			}

			// Unknown carrier sent as a lower-case slug, e.g. "acme_freight".
			if ( $is_lowercase && preg_match( '/[a-z]/', $carrier ) ) {
				return ucwords( trim( (string) preg_replace( '/[\s_\-]+/', ' ', $carrier ) ) );
			}

			return $carrier;
		}

		/**
		 * Remember carriers seen by the auto import so they are selectable in
		 * the order metabox (otherwise saving the order would drop them).
		 *
		 * @param string $service Service key.
		 * @param string $carrier Carrier name.
		 * @return void
		 */
		protected function remember_carrier( $service, $carrier ) {
			if ( '' === $service ) {
				return;
			}
			$seen  = (array) get_option( self::SEEN_CARRIERS_OPTION, array() );
			$label = $this->get_carrier_display_name( '' !== $carrier ? $carrier : $service, $service );
			// Also replace a lower-case label stored before display names were normalised.
			if ( ! isset( $seen[ $service ] ) || ( strtolower( (string) $seen[ $service ] ) === (string) $seen[ $service ] && $label !== $seen[ $service ] ) ) {
				$seen[ $service ] = $label;
				update_option( self::SEEN_CARRIERS_OPTION, $seen, false );
			}
		}

		/**
		 * Add carriers seen by the auto import to the metabox service list.
		 * Hooked to "wps_tofw_add_diffrent_shipping_services".
		 *
		 * @param array $services Services key => label.
		 * @return array
		 */
		public function add_seen_carriers_to_services( $services ) {
			$seen = (array) get_option( self::SEEN_CARRIERS_OPTION, array() );
			foreach ( $seen as $key => $label ) {
				if ( ! isset( $services[ $key ] ) ) {
					$services[ $key ] = $this->get_carrier_display_name( (string) $label, (string) $key );
				}
			}
			return $services;
		}

		/**
		 * Append one switch per integration to the Shipping Services settings.
		 * Hooked to "tofw_shipping_services_settings_array_filter".
		 *
		 * @param array $settings Settings rows.
		 * @return array
		 */
		public function add_settings( $settings ) {
			foreach ( $this->get_integrations() as $integration ) {
				$option     = method_exists( $integration, 'get_option_name' ) ? $integration->get_option_name() : 'wps_tofw_auto_import_' . $integration->get_id();
				$settings[] = array(
					'title'       => sprintf(
						/* translators: %s: integration name. */
						__( 'Auto-import tracking from %s', 'track-orders-for-woocommerce' ),
						$integration->get_label()
					),
					'type'        => 'radio-switch',
					'description' => $integration->get_status_text(),
					'id'          => $option,
					'value'       => get_option( $option, '' ),
					'class'       => 'tofw-radio-switch-class',
					'options'     => array(
						'yes' => __( 'YES', 'track-orders-for-woocommerce' ),
						'no'  => __( 'NO', 'track-orders-for-woocommerce' ),
					),
				);
			}
			return $settings;
		}
	}
}
