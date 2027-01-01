<?php
/**
 * WPS-8400 / #119: on the order-received and My Account > View order pages the
 * estimated delivery date is shown once, and an empty "Tracking Code" label is hidden.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\EstimatedDelivery;

use Brain\Monkey\Functions;
use Tests\Unit\TestCase;
use Track_Orders_For_Woocommerce_Estimated_Delivery as Edd;

require_once __DIR__ . '/Support/EddTestStubs.php';

/**
 * Tests for the "Tracking Info" box + EDD order details output.
 *
 * Runs in separate processes: the box needs WC() and wps_tofw_get_order_meta(), and
 * defining them here would leak into tests that check function_exists( 'WC' ).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class EstimatedDeliveryOrderPageTest extends TestCase {

	/**
	 * Load the classes and stub WordPress.
	 */
	protected function set_up() {
		parent::set_up();
		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce-estimated-delivery.php' );
		$this->requirePluginFile( 'public/class-track-orders-for-woocommerce-public.php' );
		$this->stubCommonWpFunctions();
		EddTestStubs::install( $this );
		$this->setOptions(
			array(
				'wps_tofw_is_plugin_enable'                 => 'on',
				'date_format'                               => 'F j, Y',
				'tofw_enable_track_order'                   => 'on',
				'wps_tofw_enable_third_party_tracking_api' => 'on',
				'wps_tofw_tracking_page'                    => array( 'pages' => array( 'wps_track_order_page' => 7 ) ),
				Edd::OPTION                                 => array( 'enable' => 'on' ),
			)
		);
		Functions\when( 'WC' )->justReturn( (object) array( 'version' => '9.5.0' ) );
		Functions\when( 'get_permalink' )->justReturn( 'http://example.org/track-order/' );
		Functions\when( 'wps_tofw_get_order_meta' )->alias(
			static function ( $order_id, $key ) {
				$order = wc_get_order( $order_id );
				return $order ? $order->get_meta( $key, true ) : '';
			}
		);
		Functions\when( 'apply_filters' )->returnArg( 2 );
	}

	/**
	 * Site timezone for the stubs.
	 *
	 * @return string
	 */
	public function siteTimezone() {
		return 'UTC';
	}

	/**
	 * Save EDD settings (merged over enable=on).
	 *
	 * @param array $settings Settings.
	 */
	private function eddSettings( array $settings ) {
		$this->setOptions( array( Edd::OPTION => array_merge( array( 'enable' => 'on' ), $settings ) ) );
	}

	/**
	 * Render the Tracking Info box and the EDD order details for an order, like the
	 * order-received / view-order page does.
	 *
	 * @param object $order Order.
	 * @return string
	 */
	private function renderOrderPage( $order ) {
		ob_start();
		( new \Track_Orders_For_Woocommerce_Public( 'track-orders-for-woocommerce', '1.2.9' ) )->wps_tofw_track_order_info( $order );
		( new Edd() )->wps_tofw_edd_order_details( $order );
		return (string) ob_get_clean();
	}

	/**
	 * Order with tracking / EDD meta.
	 *
	 * @param array  $meta   Meta.
	 * @param string $status Status.
	 * @return object
	 */
	private function order( array $meta, $status = 'processing' ) {
		return $this->mockOrder(
			array(
				'id'     => 21,
				'status' => $status,
				'meta'   => $meta,
			)
		);
	}

	/**
	 * How often the hand-typed date 2026-12-05 appears. It is "December 5, 2026" with the site
	 * date format, or "Sat, Dec 5" once #120 (one Estimated Delivery date format everywhere) is in.
	 *
	 * @param string $html Rendered page.
	 * @return int
	 */
	private function manualDateCount( $html ) {
		return substr_count( $html, 'December 5, 2026' ) + substr_count( $html, 'Sat, Dec 5' );
	}

	public function test_computed_estimate_is_shown_once() {
		$order = $this->order(
			array(
				Edd::META_FROM => '2026-12-08',
				Edd::META_TO   => '2026-12-10',
			)
		);

		$html = $this->renderOrderPage( $order );

		$this->assertSame( 1, substr_count( $html, 'Tue, Dec 8 – Thu, Dec 10' ), $html );
		$this->assertStringContainsString( 'Estimated delivery: Tue, Dec 8 – Thu, Dec 10', $html );
		$this->assertStringNotContainsString( 'Estimated Delivery Date :', $html );
	}

	public function test_manual_estimate_is_shown_once() {
		$order = $this->order(
			array(
				'wps_tofw_estimated_delivery_date' => '2026-12-05',
				'wps_tofw_package_tracking_number' => '1Z999',
			)
		);

		$html = $this->renderOrderPage( $order );

		$this->assertSame( 1, $this->manualDateCount( $html ), $html );
		$this->assertStringContainsString( 'Tracking Code : <b>1Z999</b>', $html );
	}

	public function test_manual_date_stays_in_the_tracking_box_when_order_details_display_is_off() {
		$this->eddSettings( array( 'show_tracking' => 'off' ) );
		$order = $this->order( array( 'wps_tofw_estimated_delivery_date' => '2026-12-05' ) );

		$html = $this->renderOrderPage( $order );

		$this->assertMatchesRegularExpression( '/Estimated Delivery Date : <b>(December 5, 2026|Sat, Dec 5)<\/b>/', $html );
		$this->assertSame( 1, $this->manualDateCount( $html ) );
	}

	public function test_manual_date_stays_in_the_tracking_box_for_finished_orders() {
		$order = $this->order( array( 'wps_tofw_estimated_delivery_date' => '2026-12-05' ), 'completed' );

		$html = $this->renderOrderPage( $order );

		$this->assertSame( 1, $this->manualDateCount( $html ), $html );
		$this->assertStringContainsString( 'Estimated Delivery Date :', $html );
	}

	public function test_computed_estimate_hidden_when_tracking_display_is_off() {
		$this->eddSettings( array( 'show_tracking' => 'off' ) );
		$order = $this->order(
			array(
				Edd::META_FROM => '2026-12-08',
				Edd::META_TO   => '2026-12-10',
			)
		);

		$html = $this->renderOrderPage( $order );

		$this->assertStringNotContainsString( 'Dec 8', $html );
		$this->assertStringNotContainsString( 'Estimated', $html );
	}

	public function test_empty_tracking_code_and_carrier_labels_are_hidden() {
		$order = $this->order( array() );

		$html = $this->renderOrderPage( $order );

		$this->assertStringContainsString( 'Tracking Info', $html );
		$this->assertStringNotContainsString( 'Tracking Code', $html );
		$this->assertStringNotContainsString( 'Order picked up by', $html );
		$this->assertStringNotContainsString( 'Estimated', $html );
	}

	public function test_carrier_and_tracking_code_shown_when_set() {
		$order = $this->order(
			array(
				'wps_tofw_selected_shipping_service' => 'fedex',
				'wps_tofw_package_tracking_number'   => '7777',
			)
		);

		$html = $this->renderOrderPage( $order );

		$this->assertStringContainsString( 'Order picked up by <b>FedEx</b>', $html );
		$this->assertStringContainsString( 'Tracking Code : <b>7777</b>', $html );
	}

	public function test_shows_on_order_details() {
		$computed = $this->order( array( Edd::META_FROM => '2026-12-08', Edd::META_TO => '2026-12-10' ) );
		$this->assertTrue( Edd::shows_on_order_details( $computed ) );

		$this->assertFalse( Edd::shows_on_order_details( null ), 'Not an order.' );
		$this->assertFalse( Edd::shows_on_order_details( $this->order( array() ) ), 'No estimate.' );
		$this->assertFalse( Edd::shows_on_order_details( $this->order( array( Edd::META_FROM => '2026-12-08', Edd::META_TO => '2026-12-10' ), 'cancelled' ) ), 'Finished order.' );

		$this->eddSettings( array( 'show_tracking' => 'off' ) );
		$this->assertFalse( Edd::shows_on_order_details( $computed ), 'Location off.' );
	}
}
