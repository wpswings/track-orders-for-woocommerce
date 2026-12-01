<?php
/**
 * WPS-8396 / issue #123: content of the "tracking added" customer e-mail.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\TrackingImport;

require_once __DIR__ . '/fixtures.php';

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tests\Unit\TestCase;

/**
 * Subject, carrier and tracking link of the tracking e-mail (CSV / REST and manual / auto-import flows).
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class TrackingEmailTest extends TestCase {

	use TrackingFixtures;

	/**
	 * Load the classes and stub WordPress.
	 */
	protected function set_up() {
		parent::set_up();
		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce-tracking-service.php' );
		$this->requirePluginFile( 'includes/class-wps-tofw-tracking-service.php' );
		$this->stubTrackingEnvironment();
	}

	/**
	 * Order with a custom visible number.
	 *
	 * @param array $meta Meta.
	 * @return \Mockery\MockInterface
	 */
	private function order( array $meta = array() ) {
		return $this->mockTrackableOrder(
			array(
				'id'               => 17,
				'get_order_number' => 'WC-1017',
				'billing_email'    => 'buyer@example.com',
				'meta'             => $meta,
			)
		);
	}

	/**
	 * Issue #123 scenario (CSV / REST): subject says the order shipped, body has carrier and a tracking button.
	 */
	public function test_csv_rest_email_has_shipped_subject_carrier_and_button() {
		$this->order();

		\Track_Orders_For_Woocommerce_Tracking_Service::add_tracking(
			17,
			array(
				'carrier'         => 'usps',
				'tracking_number' => '9400111899223197428490',
				'ship_date'       => '2026-11-20',
				'source'          => 'csv',
			)
		);

		$this->assertCount( 1, $this->sent_mails );
		list( $to, $subject, $body ) = $this->sent_mails[0];
		$this->assertSame( 'buyer@example.com', $to );
		$this->assertSame( 'Your order #WC-1017 has shipped', $subject );
		$this->assertStringNotContainsString( 'Your Order Status', $subject );
		$this->assertStringContainsString( '#WC-1017', $body );
		$this->assertMatchesRegularExpression( '#Carrier</th><td[^>]*>USPS</td>#', $body, 'carrier key shown with its name' );
		$this->assertMatchesRegularExpression( '#Tracking number</th><td[^>]*>9400111899223197428490</td>#', $body );
		$this->assertMatchesRegularExpression( '#Ship date</th><td[^>]*>2026-11-20</td>#', $body );
		$this->assertStringContainsString( 'href="https://tools.usps.com/go/TrackConfirmAction?tLabels=9400111899223197428490"', $body );
		$this->assertStringContainsString( 'Track your package', $body );
	}

	/**
	 * Known carriers link to their tracking page; the number is URL encoded.
	 */
	public function test_tracking_url_for_known_carriers() {
		$order = $this->order();
		$this->assertSame( 'https://www.fedex.com/fedextrack/?trknbr=794612345678', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'fedex', '794612345678', $order ) );
		$this->assertSame( 'https://www.ups.com/track?tracknum=1Z999AA10123456784', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'UPS', '1Z999AA10123456784', $order ) );
		$this->assertSame( 'https://www.canadapost-postescanada.ca/track-reperage/en#/search?searchFor=A%20B%26C', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'canada_post', 'A B&C', $order ) );
		$this->assertSame( '', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'fedex', '  ', $order ), 'no number, no link' );
	}

	/**
	 * Unknown carriers: 17TRACK when enabled, else the order's enhanced tracking URL, else nothing.
	 */
	public function test_tracking_url_fallbacks() {
		$order = $this->order( array( 'wps_tofw_enhanced_order_company' => 'https://acme.example/track?n=1' ) );
		$this->assertSame( 'https://acme.example/track?n=1', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'acme', 'X1', $order ) );

		$this->setOptions( array( 'wps_tofwp_enable_17track_integration' => 'on' ) );
		$this->assertSame( 'https://t.17track.net/en#nums=X1', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'acme', 'X1', $order ) );

		$plain = $this->mockTrackableOrder( array( 'id' => 18, 'meta' => array( 'wps_tofw_enhanced_order_company' => 'Acme Couriers' ) ) );
		$this->setOptions( array( 'wps_tofwp_enable_17track_integration' => '' ) );
		$this->assertSame( '', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'acme', 'X1', $plain ), 'non-URL company name is not a link' );

		Filters\expectApplied( 'wps_tofw_tracking_url' )->once()->andReturn( 'https://custom.example/X1' );
		$this->assertSame( 'https://custom.example/X1', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_url( 'acme', 'X1', $plain ) );
	}

	/**
	 * Without a link the e-mail names the carrier instead of showing a button; values are escaped.
	 */
	public function test_body_without_link_and_escaping() {
		$order = $this->order();
		$body  = \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_email_html(
			$order,
			array(
				'carrier'         => 'acme',
				'carrier_label'   => 'Acme <b>Freight</b>',
				'tracking_number' => 'T<1>',
				'items'           => array( array( 'name' => 'Mug', 'qty' => 2 ) ),
			)
		);

		$this->assertStringNotContainsString( 'Track your package', $body );
		$this->assertStringContainsString( 'Acme &lt;b&gt;Freight&lt;/b&gt;', $body );
		$this->assertStringContainsString( 'T&lt;1&gt;', $body );
		$this->assertStringNotContainsString( '<b>Freight', $body );
		$this->assertStringContainsString( 'Mug &times; 2', $body );
		$this->assertStringNotContainsString( 'Ship date', $body, 'empty ship date row is left out' );
	}

	/**
	 * Carrier labels: lower-case keys get a readable name, real labels are kept.
	 */
	public function test_carrier_display_label() {
		$this->assertSame( 'USPS', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( 'usps', 'usps' ) );
		$this->assertSame( 'Canada Post', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( 'canada_post', 'canada_post' ) );
		$this->assertSame( 'Acme Freight', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( 'acme_freight', 'acme_freight' ) );
		$this->assertSame( 'UPS', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( 'UPS', 'UPS' ) );
		$this->assertSame( 'Royal Mail Tracked 24', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( 'royal_mail', 'Royal Mail Tracked 24' ) );
		$this->assertSame( 'bpost express', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( 'bpost', 'bpost express' ) );
		$this->assertSame( '', \Track_Orders_For_Woocommerce_Tracking_Service::get_carrier_display_label( '', '' ) );
	}

	/**
	 * The subject can be filtered.
	 */
	public function test_subject_filter() {
		$order = $this->order();
		Filters\expectApplied( 'wps_tofw_tracking_added_email_subject' )->once()->andReturn( 'Shipped!' );
		$this->assertSame( 'Shipped!', \Track_Orders_For_Woocommerce_Tracking_Service::get_tracking_email_subject( $order, array() ) );
	}

	/**
	 * Manual metabox / shipping-app flow uses the same e-mail, with a readable carrier name.
	 */
	public function test_manual_and_auto_import_email() {
		$mails = array();
		Functions\when( 'wc_mail' )->alias(
			static function ( $to, $subject, $message ) use ( &$mails ) {
				$mails[] = compact( 'to', 'subject', 'message' );
				return true;
			}
		);
		$this->order(
			array(
				'wps_tofw_selected_shipping_service' => 'usps',
				'wps_tofw_package_tracking_number'   => '9400111899223197428490',
			)
		);

		\WPS_TOFW_Tracking_Service::maybe_send_tracking_email( wc_get_order( 17 ) );

		$this->assertCount( 1, $mails );
		$this->assertSame( 'Your order #WC-1017 has shipped', $mails[0]['subject'] );
		$this->assertMatchesRegularExpression( '#Carrier</th><td[^>]*>USPS</td>#', $mails[0]['message'] );
		$this->assertStringContainsString( 'tLabels=9400111899223197428490', $mails[0]['message'] );
		$this->assertSame( 1, $this->getOrderMeta( 17, 'wps_tofw_tracking_id_sent' ) );

		// Sent once per order.
		\WPS_TOFW_Tracking_Service::maybe_send_tracking_email( wc_get_order( 17 ) );
		$this->assertCount( 1, $mails );
	}

	/**
	 * Carrier name of the current tracking: stored label first, then known services, then a readable key.
	 */
	public function test_current_shipment_carrier_label() {
		$order = $this->mockTrackableOrder(
			array(
				'id'   => 30,
				'meta' => array(
					'wps_tofw_selected_shipping_service'       => 'acme_freight',
					'wps_tofw_selected_shipping_service_label' => 'ACME Freight Co',
					'wps_tofw_package_tracking_number'         => 'AF1',
				),
			)
		);
		$this->assertSame( 'ACME Freight Co', \Track_Orders_For_Woocommerce_Tracking_Service::get_current_shipment( $order )['carrier_label'] );

		$order->update_meta_data( 'wps_tofw_selected_shipping_service_label', '' );
		$this->assertSame( 'Acme Freight', \Track_Orders_For_Woocommerce_Tracking_Service::get_current_shipment( $order )['carrier_label'] );

		Filters\expectApplied( 'wps_tofw_add_diffrent_shipping_services' )->andReturn( array( 'acme_freight' => 'Acme Express' ) );
		$this->assertSame( 'Acme Express', \Track_Orders_For_Woocommerce_Tracking_Service::get_current_shipment( $order )['carrier_label'] );
	}
}
