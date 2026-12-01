<?php
/**
 * WPS-8391 (#131): opening the track order page with an order number that does not
 * exist (e.g. /track-your-order/?99999999) must show a friendly "Order not found"
 * message instead of a fatal error (new WC_Order() throws for a missing order).
 *
 * The templates are included for real with WordPress stubbed and their output captured.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\TrackingPage;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tests\Unit\TestCase;

/**
 * Track order page with a missing order.
 */
class OrderNotFoundTest extends TestCase {

	const GUEST_PAGE_ID     = 11;
	const TRACK_PAGE_ID     = 12;
	const MYACCOUNT_PAGE_ID = 13;

	/**
	 * Current user id returned by get_current_user_id().
	 *
	 * @var int
	 */
	private $user_id = 0;

	/**
	 * Set up.
	 */
	protected function set_up() {
		parent::set_up();
		$this->stubCommonWpFunctions();
		$this->setOptions(
			array(
				'tofw_enable_track_order'         => 'on',
				'wps_tofw_activated_template'     => 'template1',
				'woocommerce_myaccount_page_id'   => self::MYACCOUNT_PAGE_ID,
				'wps_tofw_tracking_page'          => array(
					'pages' => array(
						'wps_track_order_page'       => self::TRACK_PAGE_ID,
						'wps_guest_track_order_page' => self::GUEST_PAGE_ID,
					),
				),
			)
		);
		$this->stubWcGetOrder();
		$this->user_id = 0;
		$user_id       = &$this->user_id;
		Functions\when( 'get_current_user_id' )->alias(
			static function () use ( &$user_id ) {
				return $user_id;
			}
		);
		Functions\when( 'get_permalink' )->alias(
			static function ( $id ) {
				return 'http://example.org/page-' . (int) $id . '/';
			}
		);
		Functions\when( 'absint' )->alias(
			static function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'is_page' )->alias(
			static function ( $id ) {
				return self::TRACK_PAGE_ID === (int) $id;
			}
		);
		Functions\when( 'wc_get_order_statuses' )->justReturn( array( 'wc-processing' => 'Processing' ) );
		Functions\when( 'get_header' )->justReturn( null );
		// The page header/footer go through the theme helper (#116); a classic theme calls get_header().
		$this->requirePluginFile( 'includes/class-wps-tofw-theme-compat.php' );
		Functions\when( 'wp_is_block_theme' )->justReturn( false );
		Functions\when( 'get_footer' )->justReturn( null );
		Functions\when( 'wp_verify_nonce' )->justReturn( false );
		Functions\when( 'wps_tofw_can_view_order' )->alias(
			static function () {
				// Reaching the regular template flow means the not-found guard let the order through.
				throw new \RuntimeException( 'regular-template-flow' );
			}
		);
		$_POST                  = array();
		$_SERVER['REQUEST_URI'] = '/track-your-order/?99999999';
	}

	/**
	 * Tear down.
	 */
	protected function tear_down() {
		$_POST = array();
		unset( $_SERVER['REQUEST_URI'] );
		parent::tear_down();
	}

	/**
	 * Include a template and return its output.
	 *
	 * @param string $template Template path relative to the plugin root.
	 * @return string
	 */
	private function render( $template ) {
		ob_start();
		try {
			include TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . $template;
		} catch ( \Throwable $e ) {
			ob_end_clean();
			throw $e;
		}
		return (string) ob_get_clean();
	}

	/**
	 * Track order page templates that load the order.
	 *
	 * @return array
	 */
	public function templates() {
		return array(
			'template1'  => array( 'template/wps-track-order-myaccount-page-template1.php' ),
			'template2'  => array( 'template/wps-track-order-myaccount-page-template2.php' ),
			'template3'  => array( 'template/wps-track-order-myaccount-page-template3.php' ),
			'google map' => array( 'template/wps-map-new-template.php' ),
		);
	}

	/**
	 * @dataProvider templates
	 * @param string $template Template.
	 */
	public function test_guest_with_missing_order_in_url_sees_order_not_found( $template ) {
		Actions\expectDone( 'woocommerce_before_main_content' )->once();
		Actions\expectDone( 'woocommerce_after_main_content' )->once();

		$html = $this->render( $template );

		$this->assertStringContainsString( 'Order not found. Please check the order number and try again.', $html );
		$this->assertStringContainsString( 'href="http://example.org/page-' . self::GUEST_PAGE_ID . '/"', $html );
		$this->assertStringNotContainsString( '99999999', $html );
	}

	/**
	 * @dataProvider templates
	 * @param string $template Template.
	 */
	public function test_logged_in_user_with_missing_order_is_linked_to_my_account( $template ) {
		$this->user_id = 5;

		$html = $this->render( $template );

		$this->assertStringContainsString( 'Order not found.', $html );
		$this->assertStringContainsString( 'href="http://example.org/page-' . self::MYACCOUNT_PAGE_ID . '/"', $html );
	}

	/**
	 * @dataProvider templates
	 * @param string $template Template.
	 */
	public function test_missing_order_id_posted_from_the_form_sees_order_not_found( $template ) {
		$_SERVER['REQUEST_URI'] = '/track-your-order/';
		$_POST['order_id']      = '424242';

		$this->assertStringContainsString( 'Order not found.', $this->render( $template ) );
	}

	/**
	 * @dataProvider templates
	 * @param string $template Template.
	 */
	public function test_refund_id_is_treated_as_not_found( $template ) {
		$refund = \Mockery::mock( 'WC_Order_Refund' );
		Functions\when( 'wc_get_order' )->justReturn( $refund );

		$this->assertStringContainsString( 'Order not found.', $this->render( $template ) );
	}

	/**
	 * @dataProvider templates
	 * @param string $template Template.
	 */
	public function test_existing_order_skips_the_not_found_page( $template ) {
		$this->mockOrder( array( 'id' => 99999999 ) );

		$this->expectException( \RuntimeException::class );
		$this->expectExceptionMessage( 'regular-template-flow' );
		$this->render( $template );
	}

	public function test_not_found_message_is_filterable() {
		Filters\expectApplied( 'wps_tofw_track_order_not_found_message' )->once()->andReturn( 'Custom not found' );

		$html = $this->render( 'template/wps-tofw-order-not-found.php' );

		$this->assertStringContainsString( 'Custom not found', $html );
		$this->assertStringNotContainsString( 'Order not found.', $html );
	}

	public function test_not_found_page_without_guest_page_has_no_link() {
		$this->setOptions( array( 'wps_tofw_tracking_page' => false ) );

		$html = $this->render( 'template/wps-tofw-order-not-found.php' );

		$this->assertStringContainsString( 'Order not found.', $html );
		$this->assertStringNotContainsString( '<a ', $html );
	}

	/**
	 * Both template_include callbacks (common + public).
	 *
	 * @return array
	 */
	public function template_routers() {
		return array(
			'common' => array( 'common/class-track-orders-for-woocommerce-common.php', 'Track_Orders_For_Woocommerce_Common' ),
			'public' => array( 'public/class-track-orders-for-woocommerce-public.php', 'Track_Orders_For_Woocommerce_Public' ),
		);
	}

	/**
	 * @dataProvider template_routers
	 * @param string $file  Class file.
	 * @param string $class Class name.
	 */
	public function test_router_sends_missing_numeric_order_to_not_found_template( $file, $class ) {
		$this->requirePluginFile( $file );
		$router = new $class( 'track-orders-for-woocommerce', '1.2.9' );

		$this->assertSame(
			TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-tofw-order-not-found.php',
			$router->wps_tofw_include_track_order_page( 'theme/page.php' )
		);
	}

	/**
	 * @dataProvider template_routers
	 * @param string $file  Class file.
	 * @param string $class Class name.
	 */
	public function test_router_keeps_theme_template_without_order_number( $file, $class ) {
		$this->requirePluginFile( $file );
		$router                 = new $class( 'track-orders-for-woocommerce', '1.2.9' );
		$_SERVER['REQUEST_URI'] = '/track-your-order/';

		$this->assertSame( 'theme/page.php', $router->wps_tofw_include_track_order_page( 'theme/page.php' ) );
	}

	/**
	 * @dataProvider template_routers
	 * @param string $file  Class file.
	 * @param string $class Class name.
	 */
	public function test_router_uses_selected_template_for_existing_order( $file, $class ) {
		$this->requirePluginFile( $file );
		$router = new $class( 'track-orders-for-woocommerce', '1.2.9' );
		$this->mockOrder( array( 'id' => 99999999 ) );

		$this->assertSame(
			TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-track-order-myaccount-page-template1.php',
			$router->wps_tofw_include_track_order_page( 'theme/page.php' )
		);
	}

	/**
	 * @dataProvider template_routers
	 * @param string $file  Class file.
	 * @param string $class Class name.
	 */
	public function test_router_does_nothing_when_tracking_is_disabled( $file, $class ) {
		$this->requirePluginFile( $file );
		$router = new $class( 'track-orders-for-woocommerce', '1.2.9' );
		$this->setOptions( array( 'tofw_enable_track_order' => 'no' ) );

		$this->assertSame( 'theme/page.php', $router->wps_tofw_include_track_order_page( 'theme/page.php' ) );
	}
}
