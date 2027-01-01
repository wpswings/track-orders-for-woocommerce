<?php
/**
 * WPS-8402 (#136): the guest Track Order form (also used by the Track Order block)
 * must give the same message for an unknown order number and a wrong e-mail, and
 * must lock a visitor out (per IP) after a few failed attempts.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\GuestTrackForm;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tests\Unit\TestCase;
use Wps_Tofw_Guest_Track_Form;

/**
 * Guest track order form handler.
 */
class GuestTrackFormTest extends TestCase {

	const TRACK_PAGE_ID = 12;

	/**
	 * In-memory transients.
	 *
	 * @var array
	 */
	private $transients = array();

	/**
	 * Redirect URLs.
	 *
	 * @var string[]
	 */
	private $redirects = array();

	/**
	 * Set up.
	 */
	protected function set_up() {
		parent::set_up();
		$this->stubCommonWpFunctions();
		$this->requirePluginFile( 'includes/class-wps-tofw-guest-track-form.php' );
		$this->setOptions(
			array(
				'wps_tofw_tracking_page' => array( 'pages' => array( 'wps_track_order_page' => self::TRACK_PAGE_ID ) ),
			)
		);
		$this->stubWcGetOrder();
		$this->mockOrder(
			array(
				'id'            => 17,
				'billing_email' => 'Jane@Example.com',
			)
		);

		$this->transients = array();
		$transients       = &$this->transients;
		Functions\when( 'get_transient' )->alias(
			static function ( $key ) use ( &$transients ) {
				return array_key_exists( $key, $transients ) ? $transients[ $key ] : false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			static function ( $key, $value ) use ( &$transients ) {
				$transients[ $key ] = $value;
				return true;
			}
		);
		$this->redirects = array();
		$redirects       = &$this->redirects;
		Functions\when( 'wp_safe_redirect' )->alias(
			static function ( $url ) use ( &$redirects ) {
				$redirects[] = $url;
				return true;
			}
		);
		Functions\when( 'get_permalink' )->alias(
			static function ( $id ) {
				return 'http://example.org/track-your-order/' . ( self::TRACK_PAGE_ID === (int) $id ? '' : 'wrong/' );
			}
		);
		Functions\when( 'absint' )->alias(
			static function ( $value ) {
				return abs( (int) $value );
			}
		);

		$_SESSION              = array();
		$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
	}

	/**
	 * Tear down.
	 */
	protected function tear_down() {
		$_SESSION = array();
		unset( $_SERVER['REMOTE_ADDR'] );
		parent::tear_down();
	}

	/**
	 * Submit the form.
	 *
	 * @param string $order_id Order id.
	 * @param string $email    E-mail.
	 * @return string
	 */
	private function submit( $order_id, $email = '' ) {
		return Wps_Tofw_Guest_Track_Form::handle(
			array(
				'order_id'    => $order_id,
				'order_email' => $email,
			)
		);
	}

	public function test_unknown_order_and_wrong_email_get_the_same_message() {
		$this->submit( '999999', 'jane@example.com' );
		$unknown = $_SESSION['wps_tofw_notification'];
		$_SESSION = array();

		$this->submit( '17', 'someone@else.com' );
		$wrong_email = $_SESSION['wps_tofw_notification'];

		$this->assertSame( $unknown, $wrong_email );
		$this->assertSame( Wps_Tofw_Guest_Track_Form::generic_message(), $unknown );
		$this->assertStringNotContainsString( 'Invalid', $unknown );
		$this->assertArrayNotHasKey( 'wps_tofw_email', $_SESSION );
		$this->assertSame( array(), $this->redirects );
	}

	/**
	 * Invalid inputs that must all fail with the generic message.
	 *
	 * @return array
	 */
	public function failing_inputs() {
		return array(
			'unknown order'      => array( '999999', 'jane@example.com' ),
			'wrong email'        => array( '17', 'other@example.com' ),
			'empty email'        => array( '17', '' ),
			'empty order id'     => array( '', 'jane@example.com' ),
			'non-numeric id'     => array( 'abc', 'jane@example.com' ),
			'id with suffix'     => array( '17abc', 'jane@example.com' ),
			'negative id'        => array( '-17', 'jane@example.com' ),
			'email with padding' => array( '17', 'jane@example.com.evil' ),
		);
	}

	/**
	 * @dataProvider failing_inputs
	 * @param string $order_id Order id.
	 * @param string $email    E-mail.
	 */
	public function test_failing_inputs_get_the_generic_message( $order_id, $email ) {
		$this->assertSame( 'failed', $this->submit( $order_id, $email ) );
		$this->assertSame( Wps_Tofw_Guest_Track_Form::generic_message(), $_SESSION['wps_tofw_notification'] );
		$this->assertSame( array(), $this->redirects );
	}

	public function test_refund_id_is_treated_as_unknown_order() {
		Functions\when( 'wc_get_order' )->justReturn( \Mockery::mock( 'WC_Order_Refund' ) );

		$this->assertSame( 'failed', $this->submit( '18', 'jane@example.com' ) );
	}

	public function test_correct_email_redirects_to_tracking_page_and_stores_email() {
		$this->assertSame( 'redirect', $this->submit( '17', ' jane@EXAMPLE.com ' ) );

		$this->assertSame( array( 'http://example.org/track-your-order/?17' ), $this->redirects );
		$this->assertSame( 'Jane@Example.com', $_SESSION['wps_tofw_email'] );
		$this->assertArrayNotHasKey( 'wps_tofw_notification', $_SESSION );
	}

	public function test_track_by_order_id_only_redirects_without_email() {
		$this->setOptions( array( 'wps_tofw_enable_track_order_using_order_id' => 'on' ) );

		$this->assertSame( 'redirect', $this->submit( '17' ) );
		$this->assertSame( array( 'http://example.org/track-your-order/?17' ), $this->redirects );
		$this->assertArrayNotHasKey( 'wps_tofw_email', $_SESSION );
	}

	public function test_track_by_order_id_only_still_hides_unknown_orders_and_counts_failures() {
		$this->setOptions( array( 'wps_tofw_enable_track_order_using_order_id' => 'on' ) );

		$this->assertSame( 'failed', $this->submit( '999999' ) );
		$this->assertSame( Wps_Tofw_Guest_Track_Form::generic_message(), $_SESSION['wps_tofw_notification'] );
		$this->assertCount( 1, $this->transients );
	}

	public function test_visitor_is_locked_out_after_five_failures() {
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->assertSame( 'failed', $this->submit( '17', 'guess' . $i . '@example.com' ) );
		}
		$this->assertSame( 'locked', $this->submit( '17', 'guess5@example.com' ) );
		$this->assertSame( Wps_Tofw_Guest_Track_Form::generic_message(), $_SESSION['wps_tofw_notification'] );

		// Even the right e-mail is refused while locked, without looking the order up.
		Functions\expect( 'wc_get_order' )->never();
		$this->assertSame( 'locked', $this->submit( '17', 'jane@example.com' ) );
		$this->assertSame( Wps_Tofw_Guest_Track_Form::locked_message(), $_SESSION['wps_tofw_notification'] );
		$this->assertSame( array(), $this->redirects );
	}

	public function test_lock_message_is_the_same_for_existing_and_unknown_orders() {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->submit( '999999', 'x@example.com' );
		}
		$this->submit( '999999', 'x@example.com' );
		$unknown = $_SESSION['wps_tofw_notification'];
		$this->submit( '17', 'x@example.com' );

		$this->assertSame( $unknown, $_SESSION['wps_tofw_notification'] );
	}

	public function test_successful_attempts_are_not_counted() {
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->assertSame( 'redirect', $this->submit( '17', 'jane@example.com' ) );
		}
		$this->assertSame( array(), $this->transients );
		$this->assertFalse( Wps_Tofw_Guest_Track_Form::is_locked() );
	}

	public function test_lockout_is_per_ip() {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->submit( '999999' );
		}
		$this->assertTrue( Wps_Tofw_Guest_Track_Form::is_locked() );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
		$this->assertFalse( Wps_Tofw_Guest_Track_Form::is_locked() );
		$this->assertSame( 'redirect', $this->submit( '17', 'jane@example.com' ) );
	}

	public function test_lockout_expires_after_the_window() {
		for ( $i = 1; $i <= 5; $i++ ) {
			$this->submit( '999999' );
		}
		$this->assertTrue( Wps_Tofw_Guest_Track_Form::is_locked() );

		foreach ( $this->transients as $key => $data ) {
			$this->transients[ $key ]['start'] = time() - 601;
		}
		$this->assertFalse( Wps_Tofw_Guest_Track_Form::is_locked() );
		$this->assertSame( 'redirect', $this->submit( '17', 'jane@example.com' ) );
	}

	public function test_counter_is_stored_in_a_transient_that_expires_with_the_window() {
		$set = array();
		Functions\when( 'set_transient' )->alias(
			static function ( $key, $value, $expiration ) use ( &$set ) {
				$set[] = array( $key, $value, $expiration );
				return true;
			}
		);

		$this->submit( '999999' );

		$this->assertCount( 1, $set );
		$this->assertSame( Wps_Tofw_Guest_Track_Form::TRANSIENT_PREFIX . md5( '203.0.113.5' ), $set[0][0] );
		$this->assertSame( 1, $set[0][1]['count'] );
		$this->assertGreaterThan( 590, $set[0][2] );
		$this->assertLessThanOrEqual( 600, $set[0][2] );
	}

	public function test_limit_window_and_ip_are_filterable() {
		Filters\expectApplied( 'wps_tofw_track_order_form_limit' )->andReturn( 2 );
		Filters\expectApplied( 'wps_tofw_track_order_form_client_ip' )->andReturn( '10.0.0.1' );

		$this->assertSame( 'failed', $this->submit( '999999' ) );
		$this->assertSame( 'locked', $this->submit( '999999' ) );
		$this->assertArrayHasKey( Wps_Tofw_Guest_Track_Form::TRANSIENT_PREFIX . md5( '10.0.0.1' ), $this->transients );
	}

	public function test_limit_filter_cannot_disable_lockout_with_zero() {
		Filters\expectApplied( 'wps_tofw_track_order_form_limit' )->andReturn( 0 );

		$this->assertSame( 'locked', $this->submit( '999999' ) );
	}

	public function test_main_plugin_file_uses_the_handler_and_old_messages_are_gone() {
		$main = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'track-orders-for-woocommerce.php' );

		$this->assertStringContainsString( 'Wps_Tofw_Guest_Track_Form::handle(', $main );
		$this->assertStringContainsString( "includes/class-wps-tofw-guest-track-form.php'", $main );
		$this->assertStringNotContainsString( 'Invalidss', $main );
		$this->assertStringNotContainsString( 'OrderId is Invalid', $main );
	}
}
