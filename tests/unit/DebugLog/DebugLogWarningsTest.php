<?php
/**
 * WPS-8391 (#130): no PHP warnings / deprecation notices from the plugin during normal use.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\DebugLog;

use Brain\Monkey\Functions;
use Tests\Unit\TestCase;

/**
 * Renders the settings fields and runs the order save hooks with warnings turned into
 * exceptions, and scans the source for the legacy patterns that filled debug.log.
 */
class DebugLogWarningsTest extends TestCase {

	/**
	 * Set up stubs.
	 */
	protected function set_up() {
		parent::set_up();
		$this->stubCommonWpFunctions();
		$this->setOptions( array() );

		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce.php' );
		$this->requirePluginFile( 'common/class-track-orders-for-woocommerce-common.php' );

		set_error_handler(
			static function ( $severity, $message, $file, $line ) {
				throw new \ErrorException( $message, 0, $severity, $file, $line );
			}
		);
	}

	/**
	 * Restore the error handler.
	 */
	protected function tear_down() {
		restore_error_handler();
		parent::tear_down();
	}

	/**
	 * Read a plugin file.
	 *
	 * @param string $relative Relative path.
	 * @return string
	 */
	private function source( $relative ) {
		return (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . $relative );
	}

	/**
	 * Render settings components through wps_std_plug_generate_html().
	 *
	 * @param array $components Components.
	 * @return string
	 */
	private function render( array $components ) {
		Functions\when( 'checked' )->alias(
			static function ( $a, $b = true, $display = true ) {
				$out = ( (string) $a === (string) $b ) ? ' checked=\'checked\'' : '';
				if ( $display ) {
					echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				return $out;
			}
		);
		Functions\when( 'selected' )->alias(
			static function ( $a, $b = true, $display = true ) {
				$out = ( (string) $a === (string) $b ) ? ' selected=\'selected\'' : '';
				if ( $display ) {
					echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				return $out;
			}
		);

		$plugin = ( new \ReflectionClass( 'Track_Orders_For_Woocommerce' ) )->newInstanceWithoutConstructor();
		ob_start();
		try {
			$plugin->wps_std_plug_generate_html( $components );
		} finally {
			$html = ob_get_clean();
		}
		return $html;
	}

	/**
	 * Field types that echoed the never-defined $pro_group_tag.
	 *
	 * @return array
	 */
	public function field_provider() {
		$switch = array(
			'on'  => 'ON',
			'off' => 'OFF',
		);
		return array(
			'select'            => array( array( 'type' => 'select', 'id' => 'f_select', 'title' => 'Select', 'value' => 'b', 'options' => array( 'a' => 'A', 'b' => 'B' ) ) ),
			'multiselect'       => array( array( 'type' => 'multiselect', 'id' => 'f_multi', 'title' => 'Multi', 'value' => array( 'a' ), 'options' => array( 'a' => 'A', 'b' => 'B' ) ) ),
			'checkbox'          => array( array( 'type' => 'checkbox', 'id' => 'f_check', 'title' => 'Check', 'value' => '1' ) ),
			'radio-switch'      => array( array( 'type' => 'radio-switch', 'id' => 'f_switch', 'title' => 'Switch', 'value' => 'on', 'options' => $switch ) ),
			'radio-switch-copy' => array( array( 'type' => 'radio-switch-copy', 'id' => 'f_switch_copy', 'title' => 'Switch copy', 'value' => '', 'options' => $switch ) ),
		);
	}

	/**
	 * Each field renders without an "Undefined variable" warning and with a clean wrapper class.
	 *
	 * @dataProvider field_provider
	 *
	 * @param array $component Settings component.
	 */
	public function test_settings_field_renders_without_warnings( array $component ) {
		$html = $this->render( array( $component ) );

		$this->assertStringContainsString( 'class="wps-form-group"', $html );
		$this->assertStringContainsString( 'id="' . $component['id'] . '"', $html );
	}

	/**
	 * A whole settings page of mixed fields renders without warnings.
	 */
	public function test_all_settings_fields_together_render_without_warnings() {
		$components = array_map(
			static function ( $row ) {
				return $row[0];
			},
			array_values( $this->field_provider() )
		);
		$html       = $this->render( $components );

		$this->assertSame( count( $components ), substr_count( $html, 'class="wps-form-group"' ) );
	}

	/**
	 * The settings renderer no longer references $pro_group_tag at all.
	 */
	public function test_pro_group_tag_not_referenced() {
		$this->assertStringNotContainsString( '$pro_group_tag', $this->source( 'includes/class-track-orders-for-woocommerce.php' ) );
	}

	/**
	 * Item meta for the status emails comes from wc_display_item_meta() as returned flat text.
	 */
	public function test_item_meta_text_uses_wc_display_item_meta_without_echo() {
		$item = new \stdClass();
		$args = null;
		Functions\expect( 'wc_display_item_meta' )
			->once()
			->andReturnUsing(
				static function ( $passed_item, $passed_args ) use ( $item, &$args ) {
					$args = $passed_args;
					return $passed_item === $item ? 'Color: Red, Size: M' : '';
				}
			);

		$common = new \Track_Orders_For_Woocommerce_Common( 'track-orders-for-woocommerce', '1.2.9' );
		ob_start();
		$text   = $common->wps_tofw_get_item_meta_text( $item );
		$echoed = ob_get_clean();

		$this->assertSame( 'Color: Red, Size: M', $text );
		$this->assertSame( '', $echoed, 'Item meta must not be echoed while the email is built' );
		$this->assertFalse( $args['echo'] );
		$this->assertSame( ', ', $args['separator'] );
		$this->assertSame( '', $args['label_before'] );
		$this->assertSame( ': ', $args['label_after'] );
	}

	/**
	 * Invalid items give an empty string instead of a fatal/warning.
	 */
	public function test_item_meta_text_with_invalid_item_is_empty() {
		Functions\expect( 'wc_display_item_meta' )->never();
		$common = new \Track_Orders_For_Woocommerce_Common( 'track-orders-for-woocommerce', '1.2.9' );

		$this->assertSame( '', $common->wps_tofw_get_item_meta_text( null ) );
		$this->assertSame( '', $common->wps_tofw_get_item_meta_text( '' ) );
	}

	/**
	 * Deprecated / legacy calls are gone from the files that run on every order save and settings page.
	 *
	 * @dataProvider legacy_pattern_provider
	 *
	 * @param string $pattern Regex that must not match.
	 * @param string $label   Description.
	 */
	public function test_no_legacy_calls_in_runtime_files( $pattern, $label ) {
		foreach ( array( 'admin/class-track-orders-for-woocommerce-admin.php', 'common/class-track-orders-for-woocommerce-common.php', 'public/class-track-orders-for-woocommerce-public.php', 'includes/class-track-orders-for-woocommerce.php' ) as $file ) {
			$this->assertDoesNotMatchRegularExpression( $pattern, $this->source( $file ), "$label in $file" );
		}
	}

	/**
	 * Legacy patterns.
	 *
	 * @return array
	 */
	public function legacy_pattern_provider() {
		return array(
			'WC_Order_Item_Meta'       => array( '/new\s+WC_Order_Item_Meta\b/', 'Deprecated WC_Order_Item_Meta' ),
			'order->id'                => array( '/\$order->id\b(?!\s*\()/', 'Direct $order->id access' ),
			'total_tax accumulation'   => array( '/\$total_tax\s*\+=/', 'Uninitialised $total_tax' ),
			'echoing item meta in mail' => array( '/wc_display_item_meta\(\s*\$item\s*\)/', 'wc_display_item_meta() echoing while the email is built' ),
		);
	}

	/**
	 * The order meta box save hooks use the $order_id argument (the 2nd argument is a WP_Post
	 * without HPOS, which has no ->id and no get_status()).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_save_hooks_use_order_id_with_wp_post_argument() {
		require_once __DIR__ . '/Fixtures/OrderUtilStub.php';
		\Automattic\WooCommerce\Utilities\OrderUtil::$hpos = false;
		$this->requirePluginFile( 'admin/class-track-orders-for-woocommerce-admin.php' );

		$order = $this->mockOrder( array( 'id' => 42 ) );
		$this->stubWcGetOrder();
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );

		$saved = array();
		Functions\when( 'update_post_meta' )->alias(
			static function ( $post_id, $key, $value ) use ( &$saved ) {
				$saved[] = array( $post_id, $key, $value );
				return true;
			}
		);

		$post     = new \stdClass();
		$post->ID = 42;

		$_POST = array(
			'wps_tofw_est_delivery_date'       => '2026-12-24',
			'wps_tofw_est_delivery_time'       => '10:00',
			'wps_tofw_selected_shipping_service' => '',
		);

		$admin = new \Track_Orders_For_Woocommerce_Admin( 'track-orders-for-woocommerce', '1.2.9' );
		$admin->wps_tofw_save_delivery_date_meta( 42, $post );

		$this->assertContains( array( 42, 'wps_tofw_estimated_delivery_date', '2026-12-24' ), $saved );
		$this->assertContains( array( 42, 'wps_tofw_estimated_delivery_time', '10:00' ), $saved );
		$_POST = array();
	}

	/**
	 * With HPOS the save hook writes through the order object loaded from $order_id,
	 * and an unknown order id is ignored instead of fataling.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_save_hook_hpos_and_missing_order() {
		require_once __DIR__ . '/Fixtures/OrderUtilStub.php';
		\Automattic\WooCommerce\Utilities\OrderUtil::$hpos = true;
		$this->requirePluginFile( 'admin/class-track-orders-for-woocommerce-admin.php' );

		$order = $this->mockOrder( array( 'id' => 7 ) );
		$order->shouldReceive( 'save' )->andReturn( 7 );
		$this->stubWcGetOrder();
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
		Functions\expect( 'update_post_meta' )->never();

		$_POST = array( 'wps_tofw_est_delivery_date' => '2026-12-31' );

		$admin = new \Track_Orders_For_Woocommerce_Admin( 'track-orders-for-woocommerce', '1.2.9' );
		$admin->wps_tofw_save_delivery_date_meta( 7, $order );
		$this->assertSame( '2026-12-31', $this->getOrderMeta( 7, 'wps_tofw_estimated_delivery_date' ) );
		$this->assertFalse( $this->getOrderMeta( 7, 'wps_tofw_estimated_delivery_time' ) );

		// Unknown order: no fatal, nothing saved.
		$admin->wps_tofw_save_delivery_date_meta( 999, new \stdClass() );
		$admin->wps_tofw_save_shipping_services_meta( 999, new \stdClass() );
		$_POST = array();
	}
}
