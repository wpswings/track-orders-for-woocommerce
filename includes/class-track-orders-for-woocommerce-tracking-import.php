<?php
/**
 * Bulk tracking import (CSV) controller.
 *
 * Flow: upload (parse + store job) -> chunked validation (dry-run preview) ->
 * start (Action Scheduler, 50 rows per action, chained) -> progress polling ->
 * error report CSV.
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

/**
 * CSV tracking import.
 *
 * @since 1.3.0
 */
class Track_Orders_For_Woocommerce_Tracking_Import {

	/**
	 * Settings tab slug.
	 *
	 * @var string
	 */
	const TAB = 'track-orders-for-woocommerce-tracking-import';

	/**
	 * Nonce action.
	 *
	 * @var string
	 */
	const NONCE = 'wps_tofw_tracking_import';

	/**
	 * Option prefix for stored jobs.
	 *
	 * @var string
	 */
	const JOB_OPTION_PREFIX = 'wps_tofw_tracking_import_job_';

	/**
	 * Action Scheduler hook for one batch.
	 *
	 * @var string
	 */
	const BATCH_HOOK = 'wps_tofw_tracking_import_batch';

	/**
	 * Action Scheduler hook to remove an old job.
	 *
	 * @var string
	 */
	const CLEANUP_HOOK = 'wps_tofw_tracking_import_cleanup';

	/**
	 * Action Scheduler group.
	 *
	 * @var string
	 */
	const GROUP = 'wps-tofw-tracking-import';

	/**
	 * Rows per Action Scheduler action.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 50;

	/**
	 * Rows validated per AJAX request during the dry run.
	 *
	 * @var int
	 */
	const VALIDATE_CHUNK = 200;

	/**
	 * CSV columns in canonical order.
	 *
	 * @var array
	 */
	const COLUMNS = array( 'order_id', 'carrier', 'tracking_number', 'ship_date', 'items', 'status', 'notify_customer' );

	/**
	 * Days after which a job that is still queued/processing is abandoned by the cleanup.
	 *
	 * @var int
	 */
	const MAX_JOB_AGE_DAYS = 3;

	/**
	 * Option name prefix of the per-job processing lock.
	 *
	 * @var string
	 */
	const LOCK_OPTION_PREFIX = 'wps_tofw_tracking_import_lock_';

	/**
	 * Seconds after which a processing lock is considered stale (the run died).
	 *
	 * @var int
	 */
	const LOCK_TTL = 300;

	/**
	 * Plugin version (asset versioning).
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Constructor.
	 *
	 * @param string $version Plugin version.
	 */
	public function __construct( $version = '' ) {
		$this->version = $version;
	}

	/**
	 * Register the settings tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_settings_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'title'     => esc_html__( 'Bulk Tracking Import', 'track-orders-for-woocommerce' ),
			'name'      => self::TAB,
			'file_path' => TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-tracking-import.php',
		);
		return $tabs;
	}

	/**
	 * Enqueue the import screen script.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function enqueue_scripts( $hook ) {
		$tab = isset( $_GET['tofw_tab'] ) ? sanitize_key( wp_unslash( $_GET['tofw_tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::TAB !== $tab || false === strpos( (string) $hook, 'track_orders_for_woocommerce_menu' ) ) {
			return;
		}

		wp_enqueue_script(
			'wps-tofw-tracking-import',
			TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_URL . 'admin/js/track-orders-for-woocommerce-tracking-import.js',
			array( 'jquery' ),
			$this->version,
			true
		);

		wp_localize_script(
			'wps-tofw-tracking-import',
			'wps_tofw_import',
			array(
				'ajaxurl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::NONCE ),
				'report_url'   => wp_nonce_url( admin_url( 'admin-post.php?action=wps_tofw_tracking_import_report' ), self::NONCE ),
				'poll_ms'      => 3000,
				'i18n'         => array(
					'choose_file'   => __( 'Please choose a CSV file.', 'track-orders-for-woocommerce' ),
					'uploading'     => __( 'Uploading and reading file...', 'track-orders-for-woocommerce' ),
					'validating'    => __( 'Validating rows', 'track-orders-for-woocommerce' ),
					'importing'     => __( 'Importing', 'track-orders-for-woocommerce' ),
					'queued'        => __( 'Starting the import... Keep this page open to finish faster; the import also continues in the background if you leave.', 'track-orders-for-woocommerce' ),
					'completed'     => __( 'Import completed.', 'track-orders-for-woocommerce' ),
					'rows'          => __( 'Rows', 'track-orders-for-woocommerce' ),
					'valid'         => __( 'Valid', 'track-orders-for-woocommerce' ),
					'invalid'       => __( 'Invalid', 'track-orders-for-woocommerce' ),
					'imported'      => __( 'Imported', 'track-orders-for-woocommerce' ),
					'failed'        => __( 'Failed', 'track-orders-for-woocommerce' ),
					'no_valid'      => __( 'There are no valid rows to import.', 'track-orders-for-woocommerce' ),
					'request_error' => __( 'Request failed. Please try again.', 'track-orders-for-woocommerce' ),
					'confirm'       => __( 'Start importing the valid rows now?', 'track-orders-for-woocommerce' ),
					'truncated'     => __( 'Only the first rows are displayed. Download the error report for the full list of invalid rows.', 'track-orders-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * Common permission + nonce check for AJAX endpoints.
	 *
	 * The caller runs check_ajax_referer() itself, so the nonce check sits next to the request data it protects.
	 *
	 * @param bool|int $nonce_valid Result of check_ajax_referer( self::NONCE, 'nonce', false ).
	 */
	private function verify_ajax_request( $nonce_valid ) {
		if ( ! $nonce_valid ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Reload the page and try again.', 'track-orders-for-woocommerce' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to import tracking.', 'track-orders-for-woocommerce' ) ), 403 );
		}
	}

	/**
	 * Get the job id from the request.
	 *
	 * @return string
	 */
	private function get_request_job_id() {
		// Nonce verified by the caller.
		return isset( $_REQUEST['job_id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_REQUEST['job_id'] ) ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Load a job.
	 *
	 * @param string $job_id Job id.
	 * @return array|false
	 */
	public static function get_job( $job_id ) {
		if ( '' === (string) $job_id ) {
			return false;
		}
		$job = get_option( self::JOB_OPTION_PREFIX . $job_id, false );
		return is_array( $job ) ? $job : false;
	}

	/**
	 * Save a job (never autoloaded).
	 *
	 * @param array $job Job.
	 */
	public static function save_job( $job ) {
		update_option( self::JOB_OPTION_PREFIX . $job['id'], $job, false );
	}

	/**
	 * Map a CSV header row to column indexes.
	 *
	 * @param array $header Header cells.
	 * @return array|WP_Error column => index.
	 */
	public static function map_header( $header ) {
		$aliases = array(
			'order_id'        => array( 'order_id', 'order id', 'orderid', 'order' ),
			'order_number'    => array( 'order_number', 'order number', 'order_no', 'order no', 'order #', 'order_num' ),
			'carrier'         => array( 'carrier', 'shipping_service', 'shipping service', 'courier', 'provider' ),
			'tracking_number' => array( 'tracking_number', 'tracking number', 'tracking', 'tracking_no', 'tracking no', 'tracking_id' ),
			'ship_date'       => array( 'ship_date', 'ship date', 'shipped_date', 'date_shipped', 'shipping_date' ),
			'items'           => array( 'items', 'item', 'products' ),
			'status'          => array( 'status', 'order_status', 'order status' ),
			'notify_customer' => array( 'notify_customer', 'notify customer', 'notify', 'send_email', 'send email' ),
		);

		$map = array();
		foreach ( $header as $index => $cell ) {
			$cell = strtolower( trim( (string) $cell ) );
			$cell = preg_replace( '/^\xEF\xBB\xBF/', '', $cell );
			foreach ( $aliases as $column => $names ) {
				if ( ! isset( $map[ $column ] ) && in_array( $cell, $names, true ) ) {
					$map[ $column ] = $index;
				}
			}
		}

		$missing = array_diff( array( 'order_id', 'carrier', 'tracking_number' ), array_keys( $map ) );
		if ( isset( $map['order_number'] ) ) {
			// Orders can be identified by their visible order number instead of the ID.
			$missing = array_diff( $missing, array( 'order_id' ) );
		}
		if ( ! empty( $missing ) ) {
			return new WP_Error(
				'wps_tofw_csv_missing_columns',
				/* translators: %s: missing column names */
				sprintf( __( 'Missing required column(s): %s.', 'track-orders-for-woocommerce' ), implode( ', ', $missing ) )
			);
		}

		return $map;
	}

	/**
	 * Read and normalize a CSV file into rows.
	 *
	 * @param string $path File path.
	 * @param int    $max_rows Maximum data rows.
	 * @return array|WP_Error
	 */
	public static function parse_csv_file( $path, $max_rows ) {
		$handle = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $handle ) {
			return new WP_Error( 'wps_tofw_csv_unreadable', __( 'The uploaded file could not be read.', 'track-orders-for-woocommerce' ) );
		}

		$first_line = (string) fgets( $handle );
		$delimiter  = substr_count( $first_line, ';' ) > substr_count( $first_line, ',' ) ? ';' : ',';
		rewind( $handle );

		$header = fgetcsv( $handle, 0, $delimiter, '"', '\\' );
		if ( ! is_array( $header ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'wps_tofw_csv_empty', __( 'The CSV file is empty.', 'track-orders-for-woocommerce' ) );
		}

		$map = self::map_header( $header );
		if ( is_wp_error( $map ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return $map;
		}

		$rows = array();
		$line = 1;
		while ( false !== ( $cells = fgetcsv( $handle, 0, $delimiter, '"', '\\' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$line;
			if ( ! is_array( $cells ) || ( 1 === count( $cells ) && ( null === $cells[0] || '' === trim( (string) $cells[0] ) ) ) ) {
				continue; // Blank line.
			}
			if ( count( $rows ) >= $max_rows ) {
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				return new WP_Error(
					'wps_tofw_csv_too_many_rows',
					/* translators: %d: max rows */
					sprintf( __( 'The file has more than %d rows. Split it into smaller files.', 'track-orders-for-woocommerce' ), $max_rows )
				);
			}

			$data = array();
			foreach ( self::COLUMNS as $column ) {
				$data[ $column ] = isset( $map[ $column ], $cells[ $map[ $column ] ] ) ? sanitize_text_field( trim( (string) $cells[ $map[ $column ] ] ) ) : '';
			}
			$data['order_id'] = ltrim( $data['order_id'], '#' );
			if ( isset( $map['order_number'] ) ) {
				$data['order_number'] = isset( $cells[ $map['order_number'] ] ) ? ltrim( sanitize_text_field( trim( (string) $cells[ $map['order_number'] ] ) ), '#' ) : '';
			}

			$rows[] = array(
				'line'   => $line,
				'data'   => $data,
				'valid'  => null,
				'errors' => array(),
				'result' => '',
			);
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( empty( $rows ) ) {
			return new WP_Error( 'wps_tofw_csv_no_rows', __( 'The CSV file has no data rows.', 'track-orders-for-woocommerce' ) );
		}

		return $rows;
	}

	/**
	 * AJAX: upload + parse the CSV, create a job.
	 */
	public function ajax_upload() {
		$this->verify_ajax_request( check_ajax_referer( self::NONCE, 'nonce', false ) );

		if ( empty( $_FILES['wps_tofw_import_file'] ) || ! isset( $_FILES['wps_tofw_import_file']['tmp_name'], $_FILES['wps_tofw_import_file']['name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a CSV file.', 'track-orders-for-woocommerce' ) ) );
		}

		$name  = sanitize_file_name( wp_unslash( $_FILES['wps_tofw_import_file']['name'] ) );
		$tmp   = sanitize_text_field( $_FILES['wps_tofw_import_file']['tmp_name'] ); // Not slashed by PHP; checked with is_uploaded_file() below.
		$error = isset( $_FILES['wps_tofw_import_file']['error'] ) ? absint( $_FILES['wps_tofw_import_file']['error'] ) : 0;
		$size  = isset( $_FILES['wps_tofw_import_file']['size'] ) ? absint( $_FILES['wps_tofw_import_file']['size'] ) : 0;

		if ( ! empty( $error ) || ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'message' => __( 'Upload failed.', 'track-orders-for-woocommerce' ) ) );
		}
		if ( 'csv' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Only .csv files are allowed.', 'track-orders-for-woocommerce' ) ) );
		}
		if ( $size > 5 * MB_IN_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'The file is too large (max 5 MB).', 'track-orders-for-woocommerce' ) ) );
		}

		/**
		 * Maximum rows accepted in one CSV import.
		 *
		 * @since 1.3.0
		 */
		$max_rows = (int) apply_filters( 'wps_tofw_tracking_import_max_rows', 5000 );
		$rows     = self::parse_csv_file( $tmp, $max_rows );
		if ( is_wp_error( $rows ) ) {
			wp_send_json_error( array( 'message' => $rows->get_error_message() ) );
		}

		$job = array(
			'id'          => strtolower( wp_generate_password( 16, false, false ) ),
			'user_id'     => get_current_user_id(),
			'created'     => time(),
			'file_name'   => $name,
			'status'      => 'validating',
			'notify'      => 'settings',
			'rows'        => $rows,
			'validated'   => 0,
			'pending_qty' => array(),
			'seen'        => array(),
			'queue'       => array(),
			'next_batch'  => 0,
			'processed'   => 0,
			'succeeded'   => 0,
			'failed'      => 0,
		);
		self::save_job( $job );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 2 * DAY_IN_SECONDS, self::CLEANUP_HOOK, array( 'job_id' => $job['id'] ), self::GROUP );
		}

		wp_send_json_success(
			array(
				'job_id' => $job['id'],
				'total'  => count( $rows ),
			)
		);
	}

	/**
	 * AJAX: validate the next chunk of rows (dry run).
	 */
	public function ajax_validate() {
		$this->verify_ajax_request( check_ajax_referer( self::NONCE, 'nonce', false ) );

		$job = self::get_job( $this->get_request_job_id() );
		if ( ! $job || 'validating' !== $job['status'] ) {
			wp_send_json_error( array( 'message' => __( 'Import job not found or already validated.', 'track-orders-for-woocommerce' ) ) );
		}

		$total = count( $job['rows'] );
		$end   = min( $total, $job['validated'] + self::VALIDATE_CHUNK );

		for ( $i = $job['validated']; $i < $end; $i++ ) {
			$row    = $job['rows'][ $i ];
			$data   = $row['data'];
			$errors = array();

			// Visible order number (custom / sequential order numbers): resolve it to the order ID.
			$order_number = isset( $data['order_number'] ) ? trim( (string) $data['order_number'] ) : '';
			if ( '' !== $order_number ) {
				$resolved = self::resolve_order_number( $order_number );
				if ( is_wp_error( $resolved ) ) {
					$errors = array_merge( $errors, $resolved->get_error_messages() );
				} elseif ( '' !== $data['order_id'] && (string) $resolved !== $data['order_id'] ) {
					$errors[] = sprintf(
						/* translators: 1: order number, 2: order ID */
						__( 'Order number %1$s does not belong to order ID %2$s.', 'track-orders-for-woocommerce' ),
						$order_number,
						$data['order_id']
					);
				} else {
					$data['order_id']                      = (string) $resolved;
					$job['rows'][ $i ]['data']['order_id'] = $data['order_id'];
				}
			}

			if ( ! empty( $errors ) ) {
				// Order could not be identified: nothing else to check.
				$data['order_id'] = '';
			} elseif ( '' === $data['order_id'] || ! ctype_digit( $data['order_id'] ) ) {
				$errors[] = __( 'Order ID must be a number.', 'track-orders-for-woocommerce' );
			} else {
				$seen_key = $data['order_id'] . '|' . strtolower( $data['tracking_number'] );
				if ( '' !== $data['tracking_number'] && isset( $job['seen'][ $seen_key ] ) ) {
					/* translators: %d: line number */
					$errors[] = sprintf( __( 'Duplicate of line %d in this file.', 'track-orders-for-woocommerce' ), $job['seen'][ $seen_key ] );
				}

				$pending  = isset( $job['pending_qty'][ $data['order_id'] ] ) ? $job['pending_qty'][ $data['order_id'] ] : array();
				$prepared = Track_Orders_For_Woocommerce_Tracking_Service::prepare( (int) $data['order_id'], $this->row_to_args( $data ), $pending );
				if ( is_wp_error( $prepared ) ) {
					$errors = array_merge( $errors, $prepared->get_error_messages() );
				} elseif ( empty( $errors ) ) {
					$job['seen'][ $seen_key ] = $row['line'];
					foreach ( $prepared['items'] as $item ) {
						$pending[ $item['item_id'] ] = ( isset( $pending[ $item['item_id'] ] ) ? $pending[ $item['item_id'] ] : 0 ) + $item['qty'];
					}
					$job['pending_qty'][ $data['order_id'] ] = $pending;
				}
			}

			$job['rows'][ $i ]['valid']  = empty( $errors );
			$job['rows'][ $i ]['errors'] = array_values( array_unique( $errors ) );
		}

		$job['validated'] = $end;
		$done             = $end >= $total;
		if ( $done ) {
			$job['status']      = 'preview';
			$job['pending_qty'] = array();
			$job['seen']        = array();
		}
		self::save_job( $job );

		$response = array(
			'validated' => $end,
			'total'     => $total,
			'done'      => $done,
		);

		if ( $done ) {
			$response['summary'] = $this->get_summary( $job );
			$response['rows']    = $this->get_preview_rows( $job );
		}

		wp_send_json_success( $response );
	}

	/**
	 * Find the order whose visible order number (WC_Order::get_order_number()) is $number.
	 *
	 * Stores using custom or sequential order numbers show numbers that differ from the
	 * internal ID. Candidates come from the `woocommerce_shortcode_order_tracking_order_id`
	 * filter (used by sequential order number plugins to map a number to an ID), the order
	 * number meta keys those plugins store, and finally the ID itself. A candidate is only
	 * accepted when its get_order_number() equals $number, and exactly one order must match.
	 *
	 * @since 1.3.0
	 * @param string $number Order number as shown to customers ("#" prefix allowed).
	 * @return int|WP_Error Order ID or error.
	 */
	public static function resolve_order_number( $number ) {
		$number = ltrim( trim( sanitize_text_field( (string) $number ) ), '#' );
		if ( '' === $number ) {
			return new WP_Error( 'wps_tofw_missing_order_number', __( 'Order number is required.', 'track-orders-for-woocommerce' ) );
		}

		/**
		 * Short-circuit the order number lookup. Return an order ID (int) or a WP_Error.
		 *
		 * @since 1.3.0
		 * @param int|WP_Error|null $order_id Null to use the default lookup.
		 * @param string            $number   Order number.
		 */
		$pre = apply_filters( 'wps_tofw_tracking_import_pre_resolve_order_number', null, $number );
		if ( null !== $pre ) {
			return is_wp_error( $pre ) ? $pre : absint( $pre );
		}

		$candidates = array();

		/**
		 * Order number => order ID, as used by WooCommerce's order tracking shortcode.
		 * Sequential order number plugins hook here.
		 *
		 * @since 1.3.0
		 */
		$filtered = apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number );
		if ( is_numeric( $filtered ) && (int) $filtered > 0 ) {
			$candidates[] = (int) $filtered;
		}

		/**
		 * Order meta keys holding custom order numbers.
		 *
		 * @since 1.3.0
		 * @param string[] $meta_keys Meta keys.
		 */
		$meta_keys = array_filter( (array) apply_filters( 'wps_tofw_tracking_import_order_number_meta_keys', array( '_order_number', '_order_number_formatted', '_alg_wc_full_custom_order_number', '_alg_wc_custom_order_number' ) ) );
		if ( ! empty( $meta_keys ) && function_exists( 'wc_get_orders' ) ) {
			$meta_query = array( 'relation' => 'OR' );
			foreach ( $meta_keys as $meta_key ) {
				$meta_query[] = array(
					'key'   => (string) $meta_key,
					'value' => $number,
				);
			}
			$ids = wc_get_orders(
				array(
					'type'       => 'shop_order',
					'limit'      => 10,
					'return'     => 'ids',
					'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				)
			);
			foreach ( (array) $ids as $id ) {
				$candidates[] = (int) ( is_object( $id ) && method_exists( $id, 'get_id' ) ? $id->get_id() : $id );
			}
		}

		// Plain ID, only accepted when the order really shows this number.
		if ( ctype_digit( $number ) ) {
			$candidates[] = (int) $number;
		}

		$matches = array();
		foreach ( array_unique( array_filter( $candidates ) ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order || ! $order instanceof WC_Order || 'shop_order_refund' === $order->get_type() ) {
				continue;
			}
			if ( 0 === strcasecmp( ltrim( (string) $order->get_order_number(), '#' ), $number ) ) {
				$matches[ (int) $order->get_id() ] = true;
			}
		}

		if ( empty( $matches ) ) {
			return new WP_Error(
				'wps_tofw_order_number_not_found',
				/* translators: %s: order number */
				sprintf( __( 'No order found with order number %s.', 'track-orders-for-woocommerce' ), $number ),
				array( 'status' => 404 )
			);
		}

		if ( count( $matches ) > 1 ) {
			return new WP_Error(
				'wps_tofw_order_number_ambiguous',
				/* translators: 1: order number, 2: list of order IDs */
				sprintf( __( 'Order number %1$s matches more than one order (IDs %2$s). Use the order_id column instead.', 'track-orders-for-woocommerce' ), $number, implode( ', ', array_keys( $matches ) ) ),
				array( 'status' => 409 )
			);
		}

		return (int) key( $matches );
	}

	/**
	 * Convert a CSV row to service arguments.
	 *
	 * @param array $data Row data.
	 * @return array
	 */
	private function row_to_args( $data ) {
		return array(
			'carrier'         => $data['carrier'],
			'tracking_number' => $data['tracking_number'],
			'ship_date'       => $data['ship_date'],
			'items'           => $data['items'],
			'status'          => $data['status'],
		);
	}

	/**
	 * Read the optional notify_customer CSV cell.
	 *
	 * @param array $data Row data.
	 * @return bool|null Null when the cell is empty or missing.
	 */
	private function row_notify( $data ) {
		$value = isset( $data['notify_customer'] ) ? strtolower( trim( (string) $data['notify_customer'] ) ) : '';
		if ( '' === $value ) {
			return null;
		}
		return in_array( $value, array( '1', 'yes', 'y', 'true', 'on' ), true );
	}

	/**
	 * Count summary of a job.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private function get_summary( $job ) {
		$valid = 0;
		foreach ( $job['rows'] as $row ) {
			if ( true === $row['valid'] ) {
				++$valid;
			}
		}
		return array(
			'total'   => count( $job['rows'] ),
			'valid'   => $valid,
			'invalid' => count( $job['rows'] ) - $valid,
		);
	}

	/**
	 * Rows for the preview table (invalid rows first so problems are visible).
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private function get_preview_rows( $job ) {
		$invalid = array();
		$valid   = array();
		foreach ( $job['rows'] as $row ) {
			$out = array_merge(
				array( 'line' => $row['line'] ),
				$row['data'],
				array(
					'valid'  => (bool) $row['valid'],
					'errors' => $row['errors'],
				)
			);
			if ( $row['valid'] ) {
				$valid[] = $out;
			} else {
				$invalid[] = $out;
			}
		}
		return array_slice( array_merge( $invalid, $valid ), 0, 1000 );
	}

	/**
	 * AJAX: queue the import of valid rows.
	 */
	public function ajax_start() {
		$this->verify_ajax_request( check_ajax_referer( self::NONCE, 'nonce', false ) );

		$job = self::get_job( $this->get_request_job_id() );
		if ( ! $job || 'preview' !== $job['status'] ) {
			wp_send_json_error( array( 'message' => __( 'Import job not found or already started.', 'track-orders-for-woocommerce' ) ) );
		}

		$notify        = isset( $_POST['notify'] ) ? sanitize_key( wp_unslash( $_POST['notify'] ) ) : 'settings';
		$job['notify'] = in_array( $notify, array( 'settings', 'none' ), true ) ? $notify : 'settings';

		$queue = array();
		foreach ( $job['rows'] as $index => $row ) {
			if ( true === $row['valid'] ) {
				$queue[] = $index;
			}
		}
		if ( empty( $queue ) ) {
			wp_send_json_error( array( 'message' => __( 'There are no valid rows to import.', 'track-orders-for-woocommerce' ) ) );
		}

		$job['queue']      = array_chunk( $queue, self::BATCH_SIZE );
		$job['next_batch'] = 0;
		$job['status']     = 'queued';
		self::save_job( $job );

		$this->enqueue_batch( $job['id'], 0 );

		wp_send_json_success( $this->get_progress( $job ) );
	}

	/**
	 * Enqueue one batch. Batches are chained (each batch enqueues the next one) so rows of the
	 * same order are applied in file order and the job option is never written concurrently.
	 *
	 * @param string $job_id Job id.
	 * @param int    $batch Batch index.
	 */
	private function enqueue_batch( $job_id, $batch ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action(
				self::BATCH_HOOK,
				array(
					'job_id' => $job_id,
					'batch'  => (int) $batch,
				),
				self::GROUP
			);
		}
	}

	/**
	 * Action Scheduler callback: process one batch.
	 *
	 * @param string $job_id Job id.
	 * @param int    $batch Batch index.
	 */
	public function process_batch( $job_id, $batch = 0 ) {
		if ( ! self::get_job( $job_id ) ) {
			return; // Unknown job.
		}

		// The batch can be run by Action Scheduler and by the progress poll: only one at a time.
		if ( ! self::acquire_lock( $job_id ) ) {
			return;
		}

		try {
			$this->run_batch( $job_id, $batch );
		} finally {
			self::release_lock( $job_id );
		}
	}

	/**
	 * Process one batch (the caller holds the job lock).
	 *
	 * @param string $job_id Job id.
	 * @param int    $batch Batch index.
	 */
	private function run_batch( $job_id, $batch ) {
		// Read the job after taking the lock so a batch finished meanwhile is not run again.
		$job = self::get_job( $job_id );
		if ( ! $job || ! in_array( $job['status'], array( 'queued', 'processing' ), true ) || (int) $batch !== (int) $job['next_batch'] || ! isset( $job['queue'][ $batch ] ) ) {
			return; // Unknown, finished, or stale/duplicated action.
		}

		$job['status'] = 'processing';

		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 0 );
		}

		// Run as the user who started the import (order notes, capabilities in third-party hooks).
		$previous_user = get_current_user_id();
		if ( ! empty( $job['user_id'] ) ) {
			wp_set_current_user( (int) $job['user_id'] );
		}

		foreach ( $job['queue'][ $batch ] as $index ) {
			$row = $job['rows'][ $index ];
			if ( '' !== (string) $row['result'] ) {
				continue; // Already handled by an earlier, interrupted run of this batch.
			}

			// "Do not send" in the import screen wins, otherwise the row's notify_customer cell (empty = default).
			$notify = 'none' === $job['notify'] ? false : $this->row_notify( $row['data'] );
			$args   = array_merge(
				$this->row_to_args( $row['data'] ),
				array(
					'source'          => 'csv',
					'notify_customer' => $notify,
				)
			);

			try {
				$result = Track_Orders_For_Woocommerce_Tracking_Service::add_tracking( (int) $row['data']['order_id'], $args );
			} catch ( \Throwable $e ) {
				$result = new WP_Error( 'wps_tofw_import_exception', $e->getMessage() );
			}

			++$job['processed'];
			if ( is_wp_error( $result ) ) {
				++$job['failed'];
				$job['rows'][ $index ]['result'] = 'failed';
				$job['rows'][ $index ]['errors'] = $result->get_error_messages();
			} else {
				++$job['succeeded'];
				$job['rows'][ $index ]['result'] = 'success';
			}

			// Persist after each row so a fatal error / timeout does not lose or repeat finished rows.
			self::save_job( $job );
		}

		wp_set_current_user( $previous_user );

		$job['next_batch'] = (int) $batch + 1;
		if ( $job['next_batch'] >= count( $job['queue'] ) ) {
			$job['status']   = 'completed';
			$job['finished'] = time();
		}
		self::save_job( $job );

		if ( 'completed' !== $job['status'] ) {
			$this->enqueue_batch( $job['id'], $job['next_batch'] );
		} else {
			/**
			 * Fires when a CSV tracking import has finished.
			 *
			 * @since 1.3.0
			 * @param array $job Job data.
			 */
			do_action( 'wps_tofw_tracking_import_completed', $job );
		}
	}

	/**
	 * Progress payload.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private function get_progress( $job ) {
		$total = 0;
		foreach ( $job['queue'] as $chunk ) {
			$total += count( $chunk );
		}
		return array(
			'status'    => $job['status'],
			'total'     => $total,
			'processed' => (int) $job['processed'],
			'succeeded' => (int) $job['succeeded'],
			'failed'    => (int) $job['failed'],
			'invalid'   => $this->get_summary( $job )['invalid'],
			'done'      => 'completed' === $job['status'],
		);
	}

	/**
	 * AJAX: import progress (polled by the screen).
	 */
	public function ajax_progress() {
		$this->verify_ajax_request( check_ajax_referer( self::NONCE, 'nonce', false ) );

		$job = self::get_job( $this->get_request_job_id() );
		if ( ! $job ) {
			wp_send_json_error( array( 'message' => __( 'Import job not found.', 'track-orders-for-woocommerce' ) ) );
		}

		// Action Scheduler runs async actions through WP-Cron / the next admin page load, which can
		// take a minute on low-traffic sites. While the import screen is open, process the next batch
		// in this request (the job lock prevents running a batch twice). Without Action Scheduler
		// this is the only processor.
		if ( in_array( $job['status'], array( 'queued', 'processing' ), true ) ) {
			$this->process_batch( $job['id'], $job['next_batch'] );
			$job = self::get_job( $job['id'] );
		}

		wp_send_json_success( $this->get_progress( $job ) );
	}

	/**
	 * Take the processing lock of a job (atomic insert; stale locks are taken over).
	 *
	 * @param string $job_id Job id.
	 * @return bool True when the lock was acquired.
	 */
	private static function acquire_lock( $job_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return true; // No database object (e.g. isolated unit tests): nothing to lock against.
		}
		$name = self::LOCK_OPTION_PREFIX . preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $job_id ) );
		$now  = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic lock, must bypass the options cache.
		if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, (string) $now ) ) ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$since = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( '' !== $since && (int) $since > $now - self::LOCK_TTL ) {
			return false; // Another request is processing this job.
		}

		// Stale lock left by a run that died: take it over (only one request can win the update).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, $name, $since ) );
	}

	/**
	 * Release the processing lock of a job.
	 *
	 * @param string $job_id Job id.
	 */
	private static function release_lock( $job_id ) {
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION_PREFIX . preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $job_id ) ) ) );
	}

	/**
	 * Action Scheduler callback: delete an old job.
	 *
	 * @param string $job_id Job id.
	 */
	public function cleanup_job( $job_id ) {
		$job = self::get_job( $job_id );
		if ( $job && in_array( $job['status'], array( 'queued', 'processing' ), true ) ) {
			$created = isset( $job['created'] ) ? (int) $job['created'] : 0;
			if ( $created > time() - self::MAX_JOB_AGE_DAYS * DAY_IN_SECONDS ) {
				// Still running: try again later.
				if ( function_exists( 'as_schedule_single_action' ) ) {
					as_schedule_single_action( time() + DAY_IN_SECONDS, self::CLEANUP_HOOK, array( 'job_id' => $job_id ), self::GROUP );
				}
				return;
			}

			// Stuck (e.g. a batch died with a fatal error): give up instead of rescheduling forever.
			$job['status']   = 'failed';
			$job['finished'] = time();
			self::save_job( $job );

			/**
			 * Fires when a CSV tracking import is abandoned because it did not finish in time.
			 *
			 * @since 1.3.0
			 * @param array $job Job data.
			 */
			do_action( 'wps_tofw_tracking_import_failed', $job );
		}
		delete_option( self::JOB_OPTION_PREFIX . preg_replace( '/[^a-z0-9]/', '', (string) $job_id ) );
	}

	/**
	 * Escape a CSV cell against spreadsheet formula injection.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Admin-post: download the sample CSV.
	 */
	public function download_sample() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'track-orders-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$rows = array(
			self::COLUMNS,
			array( '1234', 'fedex', '794612345678', gmdate( 'Y-m-d' ), '', 'completed', '' ),
			array( '1235', 'UPS', '1Z999AA10123456784', gmdate( 'Y-m-d' ), 'TSHIRT-RED-M:2|MUG-01:1', '', 'yes' ),
			array( '1235', 'UPS', '1Z999AA10123456785', gmdate( 'Y-m-d' ), 'TSHIRT-RED-M:1', 'completed', 'yes' ),
			array( '1236', 'DHL', 'JD014600006281230704', '', '#57:1', '', 'no' ),
		);

		$this->output_csv( 'tracking-import-sample.csv', $rows );
	}

	/**
	 * Admin-post: download the error report for a job.
	 */
	public function download_report() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'track-orders-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$job = self::get_job( $this->get_request_job_id() );
		if ( ! $job ) {
			wp_die( esc_html__( 'Import job not found or expired.', 'track-orders-for-woocommerce' ) );
		}

		// The order_number column is kept so the report can be fixed and uploaded again.
		$columns = self::COLUMNS;
		array_splice( $columns, 1, 0, array( 'order_number' ) );

		$rows = array( array_merge( array( 'line' ), $columns, array( 'error' ) ) );
		foreach ( $job['rows'] as $row ) {
			if ( true === $row['valid'] && 'failed' !== $row['result'] ) {
				continue;
			}
			$out = array( $row['line'] );
			foreach ( $columns as $column ) {
				$out[] = isset( $row['data'][ $column ] ) ? $row['data'][ $column ] : '';
			}
			$out[]  = implode( ' ', $row['errors'] );
			$rows[] = $out;
		}

		$this->output_csv( 'tracking-import-errors-' . gmdate( 'Ymd-His' ) . '.csv', $rows );
	}

	/**
	 * Stream a CSV download and exit.
	 *
	 * @param string $filename File name.
	 * @param array  $rows Rows.
	 */
	private function output_csv( $filename, $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), $row ), ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
