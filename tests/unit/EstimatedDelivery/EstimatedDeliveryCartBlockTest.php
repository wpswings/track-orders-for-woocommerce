<?php
/**
 * WPS-8400 / #113: the estimated delivery date must show on the block-based Cart,
 * not only on the block Checkout.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\EstimatedDelivery;

use Brain\Monkey\Functions;
use Tests\Unit\TestCase;
use Track_Orders_For_Woocommerce_Estimated_Delivery as Edd;

require_once __DIR__ . '/Support/EddTestStubs.php';

/**
 * Tests for the Cart block estimate script.
 */
class EstimatedDeliveryCartBlockTest extends TestCase {

	/**
	 * Scripts enqueued during the test.
	 *
	 * @var array
	 */
	private $enqueued = array();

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
				Edd::OPTION                 => array( 'enable' => 'on' ),
			)
		);
		$this->enqueued = array();
		$enqueued       = &$this->enqueued;
		Functions\when( 'wp_enqueue_script' )->alias(
			static function ( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) use ( &$enqueued ) {
				$enqueued[ $handle ] = compact( 'src', 'deps', 'ver', 'in_footer' );
			}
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
	 * Stub the page conditionals.
	 *
	 * @param bool $is_cart   is_cart().
	 * @param bool $has_block has_block( 'woocommerce/cart' ).
	 */
	private function page( $is_cart, $has_block = false ) {
		Functions\when( 'is_cart' )->justReturn( $is_cart );
		Functions\when( 'has_block' )->justReturn( $has_block );
	}

	public function test_cart_page_enqueues_the_cart_block_script() {
		$this->page( true );

		( new Edd() )->wps_tofw_edd_enqueue_cart_block_script();

		$this->assertArrayHasKey( 'wps-tofw-edd-cart-block', $this->enqueued );
		$script = $this->enqueued['wps-tofw-edd-cart-block'];
		$this->assertStringEndsWith( 'public/js/wps-tofw-edd-cart-block.js', $script['src'] );
		$this->assertContains( 'wc-blocks-checkout', $script['deps'] );
		$this->assertContains( 'wp-plugins', $script['deps'] );
		$this->assertContains( 'wp-element', $script['deps'] );
		$this->assertTrue( $script['in_footer'] );
		$this->assertFileExists( dirname( __DIR__, 3 ) . '/public/js/wps-tofw-edd-cart-block.js' );
	}

	public function test_page_with_the_cart_block_enqueues_the_script() {
		$this->page( false, true );

		( new Edd() )->wps_tofw_edd_enqueue_cart_block_script();

		$this->assertArrayHasKey( 'wps-tofw-edd-cart-block', $this->enqueued );
	}

	public function test_other_pages_do_not_load_the_script() {
		$this->page( false, false );

		( new Edd() )->wps_tofw_edd_enqueue_cart_block_script();

		$this->assertSame( array(), $this->enqueued );
	}

	public function test_cart_display_off_does_not_load_the_script() {
		$this->page( true );
		$this->setOptions( array( Edd::OPTION => array( 'enable' => 'on', 'show_cart' => 'off' ) ) );

		( new Edd() )->wps_tofw_edd_enqueue_cart_block_script();

		$this->assertSame( array(), $this->enqueued );
	}

	/**
	 * @dataProvider disabled_options
	 *
	 * @param array $options Options.
	 */
	public function test_feature_or_plugin_disabled_does_not_load_the_script( array $options ) {
		$this->page( true );
		$this->setOptions( $options );

		( new Edd() )->wps_tofw_edd_enqueue_cart_block_script();

		$this->assertSame( array(), $this->enqueued );
	}

	/**
	 * Disabled configurations (option names as strings: data providers run before
	 * set_up() loads the class).
	 *
	 * @return array
	 */
	public function disabled_options() {
		return array(
			'feature off' => array( array( 'wps_tofw_edd_settings' => array( 'enable' => 'off' ) ) ),
			'plugin off'  => array( array( 'wps_tofw_is_plugin_enable' => 'off' ) ),
		);
	}

	public function test_is_block_cart_page() {
		$this->page( true );
		$this->assertTrue( Edd::is_block_cart_page() );

		$this->page( false, true );
		$this->assertTrue( Edd::is_block_cart_page() );

		$this->page( false, false );
		$this->assertFalse( Edd::is_block_cart_page() );
	}

	public function test_register_hooks_adds_the_cart_script_hook() {
		Functions\when( 'is_admin' )->justReturn( false );
		$hooks  = array();
		$loader = \Mockery::mock();
		$loader->shouldReceive( 'add_action', 'add_filter' )->andReturnUsing(
			static function ( $hook, $component, $callback ) use ( &$hooks ) {
				$hooks[ $hook ] = $callback;
			}
		);

		( new Edd() )->register_hooks( $loader );

		$this->assertSame( 'wps_tofw_edd_enqueue_cart_block_script', $hooks['wp_enqueue_scripts'] );
	}

	public function test_cart_script_renders_only_in_the_cart_context_from_selected_rates() {
		$js = (string) file_get_contents( dirname( __DIR__, 3 ) . '/public/js/wps-tofw-edd-cart-block.js' );

		$this->assertStringContainsString( "'woocommerce/cart' !== props.context", $js, 'Checkout already prints delivery_time; only the Cart renders it.' );
		$this->assertStringContainsString( 'ExperimentalOrderMeta', $js );
		$this->assertStringContainsString( 'rate.selected', $js, 'Only the selected rate estimate is shown.' );
		$this->assertStringContainsString( 'delivery_time', $js );
		$this->assertStringContainsString( "scope: 'woocommerce-checkout'", $js );
	}
}
