<?php
/**
 * WPS-8403 (#138): the assistant never shows the site admin e-mail once the
 * "Support e-mail" setting has been cleared.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\Wismo;

/**
 * Track_Orders_For_Woocommerce_Wismo::support() and the replies that use it.
 */
class WismoSupportEmailTest extends WismoTestCase {

	public function test_configured_support_email_is_used() {
		$this->assertSame( 'help@shop.test', $this->wismo()->support()['email'] );
	}

	/**
	 * @dataProvider cleared_values
	 *
	 * @param string $value Saved (cleared) value.
	 */
	public function test_cleared_support_email_never_falls_back_to_admin_email( $value ) {
		$this->setOptions( array( 'wps_tofw_wismo_support_email' => $value ) );

		$support = $this->wismo()->support();

		$this->assertSame( '', $support['email'] );
		$this->assertSame( 'https://shop.test/contact', $support['url'] );
	}

	/**
	 * Values stored when the field is cleared (or holds an invalid address).
	 *
	 * @return array
	 */
	public function cleared_values() {
		return array(
			'empty string'    => array( '' ),
			'whitespace only' => array( '   ' ),
		);
	}

	public function test_admin_email_is_only_the_default_before_the_settings_are_saved() {
		delete_option( 'wps_tofw_wismo_support_email' );

		$this->assertSame( 'admin@shop.test', $this->wismo()->support()['email'] );
	}

	public function test_failed_verification_shows_no_email_when_support_email_is_cleared() {
		$this->setOptions( array( 'wps_tofw_wismo_support_email' => '' ) );
		$this->wismoOrder( array( 'id' => 503 ) );

		$response = $this->verifyByEmail( 503, 'someone-else@example.com' );

		$this->assertFalse( $response->success );
		$this->assertSame( 'not_verified', $response->data['code'] );
		$json = wp_json_encode( $response->data );
		$this->assertStringNotContainsString( 'admin@shop.test', $json );
		$this->assertStringNotContainsString( 'mailto:', $json );
		$this->assertContains( 'https://shop.test/contact', array_column( (array) $response->data['links'], 'url' ), 'Support page link still shown.' );
	}

	public function test_failed_verification_shows_no_contact_at_all_when_both_are_cleared() {
		$this->setOptions(
			array(
				'wps_tofw_wismo_support_email' => '',
				'wps_tofw_wismo_support_url'   => '',
			)
		);
		$this->wismoOrder( array( 'id' => 503 ) );

		$response = $this->verifyByEmail( 503, 'someone-else@example.com' );

		$this->assertStringNotContainsString( 'admin@shop.test', wp_json_encode( $response->data ) );
		$this->assertEmpty( isset( $response->data['links'] ) ? $response->data['links'] : array(), 'No support links at all.' );
	}
}
