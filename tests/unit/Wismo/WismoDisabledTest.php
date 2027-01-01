<?php
/**
 * WPS-8403 (#139): once the Order Assistant is turned off, every assistant
 * endpoint refuses, even for a widget left open with a valid nonce and a
 * session token issued while it was on.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\Wismo;

use Brain\Monkey\Functions;

/**
 * ajax_verify(), ajax_ask(), ajax_my_orders() and ajax_nonce() with the assistant disabled.
 */
class WismoDisabledTest extends WismoTestCase {

	/**
	 * Verify order 801 as a guest while the assistant is on and return the token.
	 *
	 * @return string
	 */
	private function tokenWhileEnabled() {
		$this->wismoOrder( array( 'id' => 801 ) );
		$response = $this->verifyByEmail( 801, 'buyer@example.com' );
		$this->assertTrue( $response->success );
		return $response->data['token'];
	}

	/**
	 * Ask a question.
	 *
	 * @param string $token Token.
	 * @return JsonResponse
	 */
	private function ask( $token ) {
		return $this->ajax(
			'ajax_ask',
			array(
				'nonce'    => 'n',
				'token'    => $token,
				'question' => 'Where is my order?',
			)
		);
	}

	/**
	 * Turn the assistant off.
	 *
	 * @param string|null $value Saved value (null = option deleted).
	 */
	private function disable( $value = '' ) {
		if ( null === $value ) {
			delete_option( 'wps_tofw_wismo_enable' );
		} else {
			$this->setOptions( array( 'wps_tofw_wismo_enable' => $value ) );
		}
	}

	/**
	 * Assert the "disabled" refusal without any order data.
	 *
	 * @param JsonResponse $response Response.
	 */
	private function assertDisabled( JsonResponse $response ) {
		$this->assertFalse( $response->success );
		$this->assertSame( 'disabled', $response->data['code'] );
		$this->assertSame( 403, $response->status );
		$this->assertArrayNotHasKey( 'token', $response->data );
		$this->assertArrayNotHasKey( 'text', $response->data );
		$this->assertStringNotContainsString( '801', wp_json_encode( $response->data ) );
	}

	/**
	 * Values meaning "off".
	 *
	 * @return array
	 */
	public function disabled_values() {
		return array(
			'cleared'        => array( '' ),
			'off'            => array( 'off' ),
			'option deleted' => array( null ),
		);
	}

	/**
	 * @dataProvider disabled_values
	 *
	 * @param string|null $value Saved value.
	 */
	public function test_open_session_stops_answering_after_the_assistant_is_turned_off( $value ) {
		$token = $this->tokenWhileEnabled();
		$this->assertTrue( $this->ask( $token )->success, 'Answers while enabled.' );

		$this->disable( $value );

		$this->assertDisabled( $this->ask( $token ) );
	}

	public function test_verify_is_refused_when_disabled() {
		$this->wismoOrder( array( 'id' => 801 ) );
		$this->disable();

		$response = $this->verifyByEmail( 801, 'buyer@example.com' );

		$this->assertDisabled( $response );
		$this->assertSame( array(), $this->transients, 'No session token or rate-limit counter is written.' );
	}

	public function test_my_orders_is_refused_when_disabled() {
		$this->current_user = 7;
		$this->wismoOrder( array( 'id' => 801, 'customer_id' => 7 ) );
		Functions\expect( 'wc_get_orders' )->never();
		$this->disable();

		$this->assertDisabled( $this->ajax( 'ajax_my_orders', array( 'nonce' => 'n' ) ) );
	}

	public function test_nonce_endpoint_is_refused_when_disabled() {
		Functions\when( 'nocache_headers' )->justReturn( null );
		$this->disable();

		$this->assertDisabled( $this->ajax( 'ajax_nonce' ) );
	}

	public function test_disabled_check_runs_before_the_nonce_check() {
		$token = $this->tokenWhileEnabled();
		$this->disable();
		$this->nonce_ok = false;

		$this->assertDisabled( $this->ask( $token ) );
	}

	public function test_llm_is_never_called_when_disabled() {
		$token = $this->tokenWhileEnabled();
		$this->setOptions(
			array(
				'wps_tofw_wismo_llm_enable'  => 'on',
				'wps_tofw_wismo_llm_api_key' => 'sk-test',
			)
		);
		Functions\expect( 'wp_remote_post' )->never();
		$this->disable();

		$this->assertDisabled( $this->ask( $token ) );
		$this->assertSame( array(), $this->http_requests );
	}

	public function test_turning_the_assistant_back_on_restores_the_session() {
		$token = $this->tokenWhileEnabled();
		$this->disable();
		$this->assertDisabled( $this->ask( $token ) );

		$this->setOptions( array( 'wps_tofw_wismo_enable' => 'on' ) );

		$this->assertTrue( $this->ask( $token )->success );
	}
}
