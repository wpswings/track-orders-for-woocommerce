<?php
/**
 * WPS-8402 (#115): the legacy "WPSwings Tracking Info" block saved the text
 * [wps_tracking_info order_id="17" align="right"], a shortcode that is not registered,
 * so visitors saw that text. The block is now rendered on the server (link for visitors
 * allowed to view the order, Track Order form otherwise) and hidden from the inserter.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\Blocks;

use Brain\Monkey\Functions;
use Tests\Unit\TestCase;

/**
 * Legacy tracking info block render.
 */
class LegacyTrackingInfoBlockTest extends TestCase {

	const TRACK_PAGE_ID = 12;
	const SAVED_CONTENT = '<div class="wp-block-wpswings-tofw-embed-block">[wps_tracking_info order_id="17" align="right"]</div>';

	/**
	 * Admin instance.
	 *
	 * @var \Track_Orders_For_Woocommerce_Admin
	 */
	private $admin;

	/**
	 * Order ids the current visitor may view.
	 *
	 * @var array
	 */
	private $viewable = array();

	/**
	 * Set up.
	 */
	protected function set_up() {
		parent::set_up();
		$this->stubCommonWpFunctions();
		$this->requirePluginFile( 'admin/class-track-orders-for-woocommerce-admin.php' );
		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce-blocks.php' );
		$this->setOptions(
			array(
				'wps_tofw_is_plugin_enable' => 'on',
				'tofw_enable_track_order'   => 'on',
				'wps_tofw_tracking_page'    => array( 'pages' => array( 'wps_track_order_page' => self::TRACK_PAGE_ID ) ),
			)
		);
		Functions\when( 'wp_create_nonce' )->justReturn( 'nonce123' );
		Functions\when( 'get_permalink' )->alias(
			static function ( $id ) {
				return self::TRACK_PAGE_ID === (int) $id ? 'http://example.org/track-your-order/' : false;
			}
		);
		Functions\when( 'absint' )->alias(
			static function ( $value ) {
				return abs( (int) $value );
			}
		);
		$this->viewable = array();
		$viewable       = &$this->viewable;
		Functions\when( 'wps_tofw_can_view_order' )->alias(
			static function ( $order_id ) use ( &$viewable ) {
				return in_array( (int) $order_id, $viewable, true );
			}
		);
		$_SESSION    = array();
		$this->admin = new \Track_Orders_For_Woocommerce_Admin( 'track-orders-for-woocommerce', '1.2.9' );
	}

	/**
	 * Tear down.
	 */
	protected function tear_down() {
		$_SESSION = array();
		parent::tear_down();
	}

	/**
	 * Render.
	 *
	 * @param array $attributes Attributes.
	 * @return string
	 */
	private function render( array $attributes ) {
		return $this->admin->render_legacy_tracking_info_block( $attributes, self::SAVED_CONTENT );
	}

	public function test_visitor_who_cannot_view_the_order_gets_the_track_form_not_shortcode_text() {
		$html = $this->render(
			array(
				'id'   => '17',
				'alig' => 'right',
			)
		);

		$this->assertStringNotContainsString( '[wps_tracking_info', $html );
		$this->assertStringNotContainsString( '17', $html );
		$this->assertStringContainsString( 'id="wps_tofw_guest_request_form_wrapper"', $html );
		$this->assertStringContainsString( 'name="wps_tofw_order_id_submit"', $html );
		$this->assertStringContainsString( 'name="track_order_nonce_name" value="nonce123"', $html );
	}

	public function test_visitor_allowed_to_view_the_order_gets_a_tracking_link() {
		$this->viewable = array( 17 );

		$html = $this->render(
			array(
				'id'   => '17',
				'alig' => 'right',
			)
		);

		$this->assertStringNotContainsString( '[wps_tracking_info', $html );
		$this->assertStringContainsString( 'href="http://example.org/track-your-order/?17"', $html );
		$this->assertStringContainsString( 'Track order #17', $html );
		$this->assertStringContainsString( 'text-align:right', $html );
		$this->assertStringNotContainsString( 'wps_tofw_guest_request_form_wrapper', $html );
	}

	/**
	 * Attribute values that are not a usable order id.
	 *
	 * @return array
	 */
	public function bad_ids() {
		return array(
			'editor default' => array( 'Order ID' ),
			'empty'          => array( '' ),
			'script'         => array( '<script>alert(1)</script>' ),
			'negative'       => array( '-17' ),
			'with suffix'    => array( '17"onmouseover="x' ),
		);
	}

	/**
	 * @dataProvider bad_ids
	 * @param string $id Attribute value.
	 */
	public function test_unusable_order_id_renders_the_form( $id ) {
		$this->viewable = array( 17 );

		$html = $this->render( array( 'id' => $id ) );

		$this->assertStringContainsString( 'id="wps_tofw_guest_request_form_wrapper"', $html );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringNotContainsString( 'onmouseover', $html );
		$this->assertStringNotContainsString( '[wps_tracking_info', $html );
	}

	public function test_invalid_alignment_falls_back_to_left() {
		$this->viewable = array( 17 );

		$html = $this->render(
			array(
				'id'   => '17',
				'alig' => 'red;background:url(x)',
			)
		);

		$this->assertStringContainsString( 'text-align:left', $html );
		$this->assertStringNotContainsString( 'background', $html );
	}

	public function test_missing_tracking_page_falls_back_to_the_form() {
		$this->viewable = array( 17 );
		$this->setOptions( array( 'wps_tofw_tracking_page' => false ) );

		$html = $this->render( array( 'id' => '17' ) );

		$this->assertStringContainsString( 'id="wps_tofw_guest_request_form_wrapper"', $html );
	}

	/**
	 * Disabled plugin or tracking feature.
	 *
	 * @return array
	 */
	public function disabled_settings() {
		return array(
			'plugin off'   => array( array( 'wps_tofw_is_plugin_enable' => 'off' ) ),
			'tracking off' => array( array( 'tofw_enable_track_order' => 'no' ) ),
		);
	}

	/**
	 * @dataProvider disabled_settings
	 * @param array $options Options.
	 */
	public function test_renders_nothing_when_disabled( array $options ) {
		$this->viewable = array( 17 );
		$this->setOptions( $options );

		$this->assertSame( '', $this->render( array( 'id' => '17' ) ) );
	}

	public function test_non_array_attributes_do_not_break_rendering() {
		$html = $this->admin->render_legacy_tracking_info_block( null, self::SAVED_CONTENT );

		$this->assertStringContainsString( 'id="wps_tofw_guest_request_form_wrapper"', $html );
	}

	public function test_block_is_hidden_from_the_inserter_and_keeps_saved_markup_valid() {
		$js = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/js/tofw-embed-block.js' );

		$this->assertMatchesRegularExpression( '/supports\s*:\s*\{\s*inserter\s*:\s*false\s*\}/', $js );
		// save() output is unchanged so existing blocks still validate in the editor.
		$this->assertStringContainsString( "return wp.element.createElement('div', useBlockProps.save(), `[wps_tracking_info order_id=\"\${props.attributes.id}\" align=\"\${props.attributes.alig}\"]`);", $js );
		$this->assertStringNotContainsString( 'Shortcode Output:', $js );
	}
}
