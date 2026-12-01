<?php
/**
 * WPS-8401 (#133): the "Select Service For Tracking Your Package" meta box must
 * output a real nonce so the admin save and the multi-vendor "admin tracking is
 * never overwritten" protection can verify it.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\MultiVendor;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Brain\Monkey\Functions;
use Tests\Unit\TestCase;
use Track_Orders_For_Woocommerce_Multi_Vendor as Manager;

require_once __DIR__ . '/Support/OrderUtil.php';

/**
 * Tests for the tracking meta box nonce and the admin save handler.
 */
class AdminTrackingNonceTest extends TestCase {

	const NONCE_ACTION = 'wps_tofw_selected_shipping_services_nonce';
	const NONCE_FIELD  = 'wps_tofw_selected_shipping_services_nonce_name';
	const VALID_NONCE  = 'abc123nonce';

	/**
	 * Whether the current user can edit orders.
	 *
	 * @var bool
	 */
	private $can_edit = true;

	/**
	 * Saved tracking calls.
	 *
	 * @var array
	 */
	private $saved = array();

	/**
	 * Load the classes and stub WordPress.
	 */
	protected function set_up() {
		parent::set_up();
		$this->requirePluginFile( 'admin/class-track-orders-for-woocommerce-admin.php' );
		$this->requirePluginFile( 'includes/class-wps-tofw-tracking-service.php' );
		foreach ( array( 'vendor-integration', 'multi-vendor', 'vendor-wcfm' ) as $file ) {
			$this->requirePluginFile( 'includes/multi-vendor/class-track-orders-for-woocommerce-' . $file . '.php' );
		}
		$this->stubCommonWpFunctions();
		OrderUtil::$hpos = true;
		$_POST           = array();
		$this->can_edit  = true;
		$this->saved     = array();

		$test = $this;
		Functions\when( 'wp_create_nonce' )->alias(
			static function ( $action = -1 ) {
				return self::NONCE_ACTION === $action ? self::VALID_NONCE : 'other';
			}
		);
		Functions\when( 'wp_verify_nonce' )->alias(
			static function ( $nonce, $action = -1 ) {
				return ( self::NONCE_ACTION === $action && self::VALID_NONCE === $nonce ) ? 1 : false;
			}
		);
		// Same markup as core wp_nonce_field() with $referer = false.
		Functions\when( 'wp_nonce_field' )->alias(
			static function ( $action = -1, $name = '_wpnonce', $referer = true, $display = true ) {
				$field = '<input type="hidden" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '" />';
				if ( $display ) {
					echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				return $field;
			}
		);
		Functions\when( 'current_user_can' )->alias(
			static function () use ( $test ) {
				return $test->canEdit();
			}
		);
		Functions\when( 'wp_parse_args' )->alias(
			static function ( $args, $defaults ) {
				return array_merge( $defaults, (array) $args );
			}
		);
		Functions\when( 'get_post_meta' )->justReturn( '' );
		Functions\when( 'update_post_meta' )->justReturn( true );
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 1 );
		Functions\when( 'wcfm_is_vendor' )->justReturn( false );
		Functions\when( 'did_action' )->justReturn( 0 );
	}

	/**
	 * Tear down.
	 */
	protected function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Capability stub value.
	 *
	 * @return bool
	 */
	public function canEdit() {
		return $this->can_edit;
	}

	/**
	 * Render the meta box and return its HTML.
	 *
	 * @param array $options Options.
	 * @return string
	 */
	private function renderMetaBox( array $options ) {
		$this->setOptions( $options );
		$order = $this->mockOrder( array( 'id' => 500 ) );
		$admin = new \Track_Orders_For_Woocommerce_Admin( 'track-orders-for-woocommerce', '1.2.9' );
		ob_start();
		$admin->wps_tofw_track_order_services_metabox( $order );
		return (string) ob_get_clean();
	}

	/**
	 * Nonce value posted by the rendered meta box.
	 *
	 * @param string $html Meta box HTML.
	 * @return string|null Null when the field is missing.
	 */
	private function postedNonce( $html ) {
		if ( ! preg_match( '/name="' . self::NONCE_FIELD . '"[^>]*value="([^"]*)"/', $html, $m ) ) {
			return null;
		}
		return $m[1];
	}

	/**
	 * Run the admin save handler.
	 *
	 * @param array $post Posted fields.
	 */
	private function adminSave( array $post ) {
		$_POST = $post;
		$admin = new \Track_Orders_For_Woocommerce_Admin( 'track-orders-for-woocommerce', '1.2.9' );
		$admin->wps_tofw_save_shipping_services_meta( 500, (object) array( 'id' => 500 ) );
	}

	/**
	 * Order already flagged as "tracking email sent" so save_tracking() does not mail.
	 *
	 * @param array $meta Extra meta.
	 */
	private function order( array $meta = array() ) {
		$test = $this;
		return $this->mockOrder(
			array(
				'id'            => 500,
				'meta'          => array_merge( array( 'wps_tofw_tracking_id_sent' => 1 ), $meta ),
				'get_meta_data' => static function () use ( $test ) {
					$rows = array();
					foreach ( (array) $test->liveMeta() as $key => $value ) {
						$row = \Mockery::mock();
						$row->shouldReceive( 'get_data' )->andReturn( array( 'key' => $key, 'value' => $value ) );
						$rows[] = $row;
					}
					return $rows;
				},
			)
		);
	}

	/**
	 * Live meta of order 500.
	 *
	 * @return array
	 */
	public function liveMeta() {
		return $this->getOrderMeta( 500 );
	}

	public function test_meta_box_outputs_a_non_empty_verifiable_nonce() {
		$html = $this->renderMetaBox( array( 'wps_tofw_enable_third_party_tracking_api' => 'on' ) );

		$nonce = $this->postedNonce( $html );
		$this->assertNotNull( $nonce, 'Nonce field is rendered.' );
		$this->assertNotSame( '', $nonce, 'Nonce field has a value (was value="").' );
		$this->assertSame( 1, wp_verify_nonce( $nonce, self::NONCE_ACTION ) );
		$this->assertSame( 1, substr_count( $html, 'name="' . self::NONCE_FIELD . '"' ), 'Exactly one nonce field.' );
	}

	public function test_17track_meta_box_also_outputs_the_nonce() {
		$html = $this->renderMetaBox( array( 'wps_tofwp_enable_17track_integration' => 'on' ) );

		$this->assertSame( self::VALID_NONCE, $this->postedNonce( $html ) );
	}

	public function test_meta_box_disabled_outputs_nothing() {
		$html = $this->renderMetaBox( array() );

		$this->assertNull( $this->postedNonce( $html ) );
		$this->assertStringNotContainsString( 'wps_tofw_tracking_number', $html );
	}

	public function test_admin_save_with_valid_nonce_saves_tracking() {
		$this->order();

		$this->adminSave(
			array(
				self::NONCE_FIELD                      => self::VALID_NONCE,
				'wps_tofw_selected_shipping_services' => 'fedex',
				'wps_tofw_tracking_number'            => 'ADMIN-1',
			)
		);

		$this->assertSame( 'ADMIN-1', $this->getOrderMeta( 500, 'wps_tofw_package_tracking_number' ) );
		$this->assertSame( 'fedex', $this->getOrderMeta( 500, 'wps_tofw_selected_shipping_service' ) );
	}

	/**
	 * Invalid, empty or missing nonce: nothing changes.
	 *
	 * @dataProvider bad_nonces
	 * @param array $post Posted nonce field (or none).
	 */
	public function test_admin_save_without_valid_nonce_changes_nothing( $post ) {
		$this->order( array( 'wps_tofw_package_tracking_number' => 'OLD-1' ) );

		$this->adminSave(
			array_merge(
				$post,
				array(
					'wps_tofw_selected_shipping_services' => 'fedex',
					'wps_tofw_tracking_number'            => 'NEW-1',
				)
			)
		);

		$this->assertSame( 'OLD-1', $this->getOrderMeta( 500, 'wps_tofw_package_tracking_number' ) );
		$this->assertNull( $this->getOrderMeta( 500, 'wps_tofw_selected_shipping_service' ) );
	}

	/**
	 * Bad nonce cases.
	 *
	 * @return array
	 */
	public function bad_nonces() {
		return array(
			'empty (the bug)' => array( array( self::NONCE_FIELD => '' ) ),
			'wrong'           => array( array( self::NONCE_FIELD => 'forged' ) ),
			'missing'         => array( array() ),
		);
	}

	public function test_admin_save_without_capability_changes_nothing() {
		$this->order( array( 'wps_tofw_package_tracking_number' => 'OLD-1' ) );
		$this->can_edit = false;

		$this->adminSave(
			array(
				self::NONCE_FIELD                      => self::VALID_NONCE,
				'wps_tofw_selected_shipping_services' => 'fedex',
				'wps_tofw_tracking_number'            => 'NEW-1',
			)
		);

		$this->assertSame( 'OLD-1', $this->getOrderMeta( 500, 'wps_tofw_package_tracking_number' ) );
	}

	public function test_rendered_nonce_lets_the_admin_tracking_replace_the_mirrored_vendor_tracking() {
		$html = $this->renderMetaBox( array( 'wps_tofw_enable_third_party_tracking_api' => 'on' ) );
		$this->order(
			array(
				'wps_tofw_vendor_shipments_11'       => array(
					's1' => array(
						'id'              => 's1',
						'carrier'         => 'fedex',
						'tracking_number' => 'V-1',
					),
				),
				'wps_tofw_selected_shipping_service' => 'fedex',
				'wps_tofw_package_tracking_number'   => 'V-1',
				Manager::MIRRORED_META_KEY           => 'yes',
			)
		);

		$this->adminSave(
			array(
				self::NONCE_FIELD                      => $this->postedNonce( $html ),
				'wps_tofw_selected_shipping_services' => 'usps',
				'wps_tofw_tracking_number'            => 'ADMIN-9',
			)
		);
		$manager = new Manager( '1.3.0' );
		$manager->wps_tofw_release_mirrored_tracking( 500 );

		$this->assertSame( 'ADMIN-9', $this->getOrderMeta( 500, 'wps_tofw_package_tracking_number' ) );
		$this->assertNull( $this->getOrderMeta( 500, Manager::MIRRORED_META_KEY ), 'Admin tracking is no longer treated as vendor tracking.' );
	}
}
