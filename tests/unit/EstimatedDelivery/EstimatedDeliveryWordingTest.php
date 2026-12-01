<?php
/**
 * WPS-8400 / #120: one label, one date format and correct grammar for the estimated
 * delivery date on the product page, emails, order pages and all tracking templates.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\EstimatedDelivery;

use Tests\Unit\TestCase;
use Track_Orders_For_Woocommerce_Estimated_Delivery as Edd;

require_once __DIR__ . '/Support/EddTestStubs.php';

/**
 * Tests for the shared EDD wording / formatting helpers and their use in the templates.
 */
class EstimatedDeliveryWordingTest extends TestCase {

	/**
	 * Load the class and stub WordPress.
	 */
	protected function set_up() {
		parent::set_up();
		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce-estimated-delivery.php' );
		$this->stubCommonWpFunctions();
		EddTestStubs::install( $this );
		$this->setOptions(
			array(
				'wps_tofw_is_plugin_enable' => 'on',
				'date_format'               => 'F j, Y',
				Edd::OPTION                 => array( 'enable' => 'on' ),
			)
		);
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
	 * Template source.
	 *
	 * @param string $file Template file name.
	 * @return string
	 */
	private function template( $file ) {
		return (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/' . $file );
	}

	public function test_hand_typed_date_uses_the_same_format_as_the_computed_estimate() {
		// Product page / cart text for a computed one-day range on 2026-12-05.
		$this->assertSame( 'Sat, Dec 5', Edd::format_range( '2026-12-05', '2026-12-05' ) );
		// Hand-typed date: same format (was "December 5, 2026" / "December 05, 2026").
		$this->assertSame( 'Sat, Dec 5', Edd::format_manual_date( '2026-12-05' ) );
	}

	public function test_manual_date_follows_the_configured_date_format() {
		$this->eddSettings( array( 'date_format' => 'd/m/Y' ) );
		$this->assertSame( '05/12/2026', Edd::format_manual_date( '2026-12-05' ) );
		$this->assertSame( '05/12/2026', Edd::format_range( '2026-12-05', '2026-12-05' ) );
	}

	public function test_manual_date_with_time_and_edge_cases() {
		$this->assertSame( 'Sat, Dec 5 10:00', Edd::format_manual_date( '2026-12-05', '10:00' ) );
		$this->assertSame( 'Sat, Dec 5', Edd::format_manual_date( '2026-12-05', '   ' ) );
		$this->assertSame( 'Sat, Dec 5', Edd::format_manual_date( ' 2026-12-05 ' ) );
		$this->assertSame( 'Sat, Dec 5', Edd::format_manual_date( 'December 5, 2026' ), 'Other parseable formats are normalised.' );
		$this->assertSame( 'not-a-date', Edd::format_manual_date( 'not-a-date' ), 'Unparseable values are shown as entered.' );
		$this->assertSame( '', Edd::format_manual_date( '' ) );
		$this->assertSame( '', Edd::format_manual_date( '   ', '10:00' ) );
	}

	public function test_order_edd_text_for_a_manual_date_matches_emails_and_order_pages() {
		$order = $this->mockOrder( array( 'id' => 5, 'meta' => array( 'wps_tofw_estimated_delivery_date' => '2026-12-05' ) ) );

		$edd = Edd::get_order_edd( $order );

		$this->assertSame( 'Sat, Dec 5', $edd['text'] );
		$this->assertSame( 'Estimated delivery: Sat, Dec 5', Edd::display_text( $edd['text'] ) );
	}

	public function test_expected_delivery_message_grammar() {
		$this->assertSame( 'Your order is expected to be delivered by Sat, Dec 5', Edd::expected_delivery_message( 'Sat, Dec 5' ) );
		$this->assertSame( '', Edd::expected_delivery_message( '' ) );
	}

	public function test_label_is_shared() {
		$this->assertSame( 'Estimated delivery', Edd::get_label() );

		$this->eddSettings( array( 'label' => 'Arrives' ) );
		$this->assertSame( 'Arrives', Edd::get_label() );
		$this->assertSame( 'Arrives: Sat, Dec 5', Edd::display_text( 'Sat, Dec 5' ) );

		$this->eddSettings( array( 'label' => ' ' ) );
		$this->assertSame( 'Estimated delivery', Edd::get_label() );
	}

	public function test_tracking_display_text() {
		$computed = $this->mockOrder( array( 'id' => 6, 'meta' => array( Edd::META_FROM => '2026-12-08', Edd::META_TO => '2026-12-10' ) ) );
		$this->assertSame( 'Tue, Dec 8 – Thu, Dec 10', Edd::tracking_display_text( $computed, '' ) );
		$this->assertSame( 'Sat, Dec 5 10:00', Edd::tracking_display_text( $computed, '2026-12-05', '10:00' ), 'Manual date wins.' );

		$none = $this->mockOrder( array( 'id' => 7 ) );
		$this->assertSame( '', Edd::tracking_display_text( $none, '' ) );

		$this->eddSettings( array( 'show_tracking' => 'off' ) );
		$this->assertSame( '', Edd::tracking_display_text( $computed, '' ), 'Computed range follows the tracking toggle.' );
		$this->assertSame( 'Sat, Dec 5', Edd::tracking_display_text( $computed, '2026-12-05' ), 'Manual date is always shown.' );
	}

	/**
	 * @dataProvider tracking_templates
	 *
	 * @param string $file Template.
	 */
	public function test_tracking_templates_use_the_shared_text( $file ) {
		$src = $this->template( $file );

		$this->assertStringNotContainsString( 'expected to delivered', $src, 'Grammar: "expected to be delivered by".' );
		$this->assertStringContainsString( 'Track_Orders_For_Woocommerce_Estimated_Delivery::tracking_display_text(', $src );
		$this->assertDoesNotMatchRegularExpression( "/date_i18n\\(\\s*'[^']*',\\s*strtotime\\(\\s*\\\$expected_delivery_date/", $src, 'No template-specific date format for the estimate.' );
	}

	/**
	 * Tracking templates.
	 *
	 * @return array
	 */
	public function tracking_templates() {
		return array(
			'template 1' => array( 'wps-track-order-myaccount-page-template1.php' ),
			'template 2' => array( 'wps-track-order-myaccount-page-template2.php' ),
			'template 3' => array( 'wps-track-order-myaccount-page-template3.php' ),
			'map'        => array( 'wps-map-new-template.php' ),
		);
	}

	/**
	 * @dataProvider heading_templates
	 *
	 * @param string $file Template.
	 */
	public function test_delivered_heading_only_after_delivery( $file ) {
		$src = $this->template( $file );

		$this->assertStringContainsString( 'Track_Orders_For_Woocommerce_Estimated_Delivery::expected_delivery_message(', $src );
		// The heading above the "expected to be delivered" message is the EDD label unless the order is completed.
		$this->assertMatchesRegularExpression( "/'wc-completed' == \\\$order_status \\? __\\( 'Delivered', 'track-orders-for-woocommerce' \\) : Track_Orders_For_Woocommerce_Estimated_Delivery::get_label\\(\\)/", $src );
		$this->assertDoesNotMatchRegularExpression( "/<h3><\\?php esc_html_e\\(\\s*'Delivered', 'track-orders-for-woocommerce'\\s*\\); \\?><\\/h3>\\s*<p class=\"order-info\">/", $src );
	}

	/**
	 * Templates with the delivery heading + message.
	 *
	 * @return array
	 */
	public function heading_templates() {
		return array(
			'template 1' => array( 'wps-track-order-myaccount-page-template1.php' ),
			'template 2' => array( 'wps-track-order-myaccount-page-template2.php' ),
		);
	}
}
