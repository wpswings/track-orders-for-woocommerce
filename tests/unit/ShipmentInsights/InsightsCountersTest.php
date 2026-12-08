<?php
/**
 * WPS-8404: tracking page visit / upsell click counters cannot be inflated by replaying the
 * beacon request (GitHub #132).
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\ShipmentInsights;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

/**
 * Dedupe, daily cap, nonce and upsell integration checks of the beacon endpoint.
 */
class InsightsCountersTest extends InsightsTestCase {

	/**
	 * Transients.
	 *
	 * @var array
	 */
	protected $transients = array();

	/**
	 * Counter increments recorded through $wpdb ( metric => count ).
	 *
	 * @var array
	 */
	protected $counted = array();

	/**
	 * Previous $wpdb.
	 *
	 * @var mixed
	 */
	private $previous_wpdb;

	/**
	 * Previous $_SERVER / $_POST.
	 *
	 * @var array
	 */
	private $previous_globals;

	protected function set_up() {
		parent::set_up();
		$this->previous_globals = array( $_SERVER, $_POST, $_REQUEST );
		$this->transients       = array();
		$this->counted          = array();
		$transients             = &$this->transients;
		$counted                = &$this->counted;

		Functions\when( 'get_transient' )->alias(
			static function ( $key ) use ( &$transients ) {
				return isset( $transients[ $key ] ) ? $transients[ $key ] : false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( $key, $value ) use ( &$transients ) {
				$transients[ $key ] = $value;
				return true;
			}
		);
		Functions\when( 'check_ajax_referer' )->justReturn( true );
		Functions\when( 'current_time' )->justReturn( '2026-11-30' );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'shortcode_exists' )->justReturn( false );
		Functions\when( 'wp_send_json_success' )->alias(
			static function () {
				throw new \RuntimeException( 'json_success' );
			}
		);
		Functions\when( 'wp_parse_url' )->alias(
			static function ( $url, $component = -1 ) {
				return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
			}
		);
		$this->setOptions( array( 'wps_tofw_insights_db_version' => '1.0.0' ) );
		$this->order( array( 'id' => 77 ) );
		$this->order( array( 'id' => 78 ) );

		global $wpdb;
		$this->previous_wpdb = isset( $wpdb ) ? $wpdb : null;
		$wpdb                = new class( $counted ) {
			public $prefix = 'wp_';
			private $counted;
			public function __construct( &$counted ) {
				$this->counted = &$counted;
			}
			public function prepare( $sql, $table, $date, $metric ) {
				return $metric;
			}
			public function query( $metric ) {
				$this->counted[ $metric ] = ( isset( $this->counted[ $metric ] ) ? $this->counted[ $metric ] : 0 ) + 1;
				return 1;
			}
		};

		$_SERVER['REMOTE_ADDR']     = '203.0.113.5';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome';
	}

	protected function tear_down() {
		global $wpdb;
		$wpdb = $this->previous_wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		list( $_SERVER, $_POST, $_REQUEST ) = $this->previous_globals;
		parent::tear_down();
	}

	/**
	 * Call the beacon endpoint.
	 *
	 * @param string $metric   Metric.
	 * @param int    $order_id Order id posted.
	 */
	private function beacon( $metric, $order_id = 77 ) {
		$_POST = array(
			'metric'   => $metric,
			'order_id' => (string) $order_id,
		);
		try {
			$this->insights->wps_tofw_ajax_record_upsell_click();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'json_success', $e->getMessage() );
		}
	}

	/**
	 * Number of increments for a metric.
	 *
	 * @param string $metric Metric.
	 * @return int
	 */
	private function counted( $metric ) {
		return isset( $this->counted[ $metric ] ) ? $this->counted[ $metric ] : 0;
	}

	public function test_replayed_visit_counts_once() {
		for ( $i = 0; $i < 500; $i++ ) {
			$this->beacon( 'tracking_visit' );
		}
		$this->assertSame( 1, $this->counted( 'tracking_visit' ) );
	}

	public function test_other_visitor_and_other_order_are_counted() {
		$this->beacon( 'tracking_visit', 77 );
		$this->beacon( 'tracking_visit', 78 );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
		$this->beacon( 'tracking_visit', 77 );

		$this->assertSame( 3, $this->counted( 'tracking_visit' ) );
	}

	public function test_visit_counts_again_after_the_window() {
		$this->beacon( 'tracking_visit' );
		// Window transient expired.
		foreach ( array_keys( $this->transients ) as $key ) {
			if ( 0 === strpos( $key, 'wps_tofw_ins_' ) ) {
				unset( $this->transients[ $key ] );
			}
		}
		$this->beacon( 'tracking_visit' );

		$this->assertSame( 2, $this->counted( 'tracking_visit' ) );
	}

	public function test_fake_order_ids_share_one_slot() {
		for ( $id = 1000; $id < 1100; $id++ ) {
			$this->beacon( 'tracking_visit', $id );
		}
		$this->beacon( 'tracking_visit', 0 );
		$this->beacon( 'tracking_visit', -5 );

		$this->assertSame( 1, $this->counted( 'tracking_visit' ) );
	}

	public function test_daily_cap_per_visitor() {
		Filters\expectApplied( 'wps_tofw_insights_daily_cap' )->andReturn( 1 );
		$this->beacon( 'tracking_visit', 77 );
		$this->beacon( 'tracking_visit', 78 );

		$this->assertSame( 1, $this->counted( 'tracking_visit' ) );
	}

	public function test_forwarded_for_header_cannot_bypass_dedupe() {
		$this->beacon( 'tracking_visit' );
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.44';
		$this->beacon( 'tracking_visit' );

		$this->assertSame( 1, $this->counted( 'tracking_visit' ) );
	}

	public function test_visitor_ip_is_not_stored_in_clear() {
		$this->beacon( 'tracking_visit' );
		foreach ( $this->transients as $key => $value ) {
			$this->assertStringNotContainsString( '203.0.113.5', $key . (string) $value );
		}
	}

	public function test_upsell_click_ignored_without_upsell_integration() {
		for ( $i = 0; $i < 50; $i++ ) {
			$this->beacon( 'upsell_click' );
		}
		$this->assertSame( 0, $this->counted( 'upsell_click' ) );
	}

	public function test_upsell_click_counted_once_with_integration() {
		Functions\when( 'shortcode_exists' )->alias(
			static function ( $tag ) {
				return 'wps_bump_offer_shortcode' === $tag;
			}
		);
		for ( $i = 0; $i < 50; $i++ ) {
			$this->beacon( 'upsell_click' );
		}
		$this->assertSame( 1, $this->counted( 'upsell_click' ) );
	}

	public function test_integration_filter_enables_upsell_counting() {
		Filters\expectApplied( 'wps_tofw_upsell_integration_active' )->andReturn( true );
		$this->beacon( 'upsell_click' );
		$this->assertSame( 1, $this->counted( 'upsell_click' ) );
	}

	public function test_invalid_nonce_counts_nothing() {
		Functions\when( 'check_ajax_referer' )->justReturn( false );
		Functions\when( 'wp_send_json_error' )->alias(
			static function () {
				throw new \RuntimeException( 'json_error' );
			}
		);
		$_POST = array( 'metric' => 'tracking_visit' );
		try {
			$this->insights->wps_tofw_ajax_record_upsell_click();
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'json_error', $e->getMessage() );
		}
		$this->assertSame( array(), $this->counted );
	}

	public function test_bot_requests_do_not_use_a_slot() {
		$_SERVER['HTTP_USER_AGENT'] = 'curl/8.0';
		$this->beacon( 'tracking_visit' );
		$this->assertSame( 0, $this->counted( 'tracking_visit' ) );
		$this->assertSame( array(), $this->transients );
	}

	public function test_server_side_visit_count_is_deduped() {
		Filters\expectApplied( 'wps_tofw_insights_count_visits_server_side' )->andReturn( true );
		Filters\expectApplied( 'wps_tofw_tracking_page_ids' )->andReturn( array( 5 ) );
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'is_preview' )->justReturn( false );
		Functions\when( 'is_page' )->justReturn( true );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_SERVER['REQUEST_URI']    = '/track-your-order/77/';

		for ( $i = 0; $i < 10; $i++ ) {
			$this->insights->wps_tofw_count_tracking_visit();
		}
		$_SERVER['REQUEST_URI'] = '/track-your-order/78/';
		$this->insights->wps_tofw_count_tracking_visit();

		$this->assertSame( 2, $this->counted( 'tracking_visit' ) );
	}

	public function test_beacon_settings_hide_upsell_selectors_without_integration() {
		$localized = null;
		Filters\expectApplied( 'wps_tofw_tracking_page_ids' )->andReturn( array( 5 ) );
		Functions\when( 'is_page' )->justReturn( true );
		Functions\when( 'wp_enqueue_script' )->justReturn( true );
		Functions\when( 'wp_create_nonce' )->justReturn( 'n' );
		Functions\when( 'admin_url' )->justReturn( 'admin-ajax.php' );
		Functions\when( 'wp_localize_script' )->alias(
			static function ( $handle, $name, $data ) use ( &$localized ) {
				$localized = $data;
				return true;
			}
		);
		$_REQUEST['order_id'] = '77';

		$this->insights->wps_tofw_enqueue_beacon();

		$this->assertSame( 77, $localized['order_id'] );
		$this->assertSame( '', $localized['selectors'] );
		$this->assertSame( '', $localized['inputs'] );
	}
}
