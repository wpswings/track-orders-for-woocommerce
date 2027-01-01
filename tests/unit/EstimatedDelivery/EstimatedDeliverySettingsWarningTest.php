<?php
/**
 * WPS-8400 / #121: holidays in the wrong format and "all 7 days non-working" are no
 * longer dropped / ignored silently when the settings are saved.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\EstimatedDelivery;

use Brain\Monkey\Functions;
use Tests\Unit\TestCase;
use Track_Orders_For_Woocommerce_Estimated_Delivery as Edd;

require_once __DIR__ . '/Support/EddTestStubs.php';

/**
 * Tests for the settings save warnings.
 */
class EstimatedDeliverySettingsWarningTest extends TestCase {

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
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'sanitize_textarea_field' )->returnArg();
		Edd::$settings_saved = false;
		Edd::$save_problems  = array();
	}

	/**
	 * Reset static state.
	 */
	protected function tear_down() {
		$_POST               = array();
		Edd::$settings_saved = false;
		Edd::$save_problems  = array();
		parent::tear_down();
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
	 * Submit the settings form.
	 *
	 * @param array $post Extra POST fields.
	 * @return array Saved settings.
	 */
	private function save( array $post ) {
		$_POST = array_merge( array( 'wps_tofw_edd_save' => '1', 'wps_tofw_edd_enable' => 'on' ), $post );
		( new Edd() )->wps_tofw_edd_save_settings();
		$_POST = array();
		return $this->getOption( Edd::OPTION );
	}

	/**
	 * Render the settings tab.
	 *
	 * @return string
	 */
	private function renderTab() {
		Functions\when( 'checked' )->justReturn( '' );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'wp_timezone_string' )->justReturn( 'UTC' );
		Functions\when( 'esc_textarea' )->alias( 'htmlspecialchars' );
		ob_start();
		include TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-estimated-delivery.php';
		return (string) ob_get_clean();
	}

	public function test_invalid_holidays_are_reported() {
		$saved = $this->save( array( 'wps_tofw_edd_holidays' => "2026-12-01\n25/12/2026\nnot-a-date" ) );

		$this->assertSame( array( '2026-12-01' ), $saved['holidays'], 'Valid dates are still saved.' );
		$this->assertSame( array( '25/12/2026', 'not-a-date' ), Edd::$save_problems['invalid_holidays'] );
		$this->assertSame(
			array( '2 holiday lines were not saved (25/12/2026, not-a-date). Holidays must use the YYYY-MM-DD format, for example 2026-12-25.' ),
			Edd::get_save_warnings()
		);
	}

	public function test_single_invalid_holiday_uses_singular_and_impossible_dates_are_rejected() {
		$this->save( array( 'wps_tofw_edd_holidays' => "2026-02-30\r\n2026-12-25" ) );

		$this->assertSame(
			array( '1 holiday line was not saved (2026-02-30). Holidays must use the YYYY-MM-DD format, for example 2026-12-25.' ),
			Edd::get_save_warnings()
		);
	}

	public function test_valid_or_empty_holidays_give_no_warning() {
		$saved = $this->save( array( 'wps_tofw_edd_holidays' => "2026-12-25\n\n  \n2026-01-01,\n" ) );

		$this->assertSame( array( '2026-01-01', '2026-12-25' ), $saved['holidays'] );
		$this->assertSame( array(), Edd::get_save_warnings(), 'Blank lines and trailing separators are not errors.' );

		$this->save( array() );
		$this->assertSame( array(), Edd::get_save_warnings(), 'No holidays field.' );
	}

	public function test_all_seven_non_working_days_are_reported() {
		$saved = $this->save( array( 'wps_tofw_edd_non_working_days' => array( '0', '1', '2', '3', '4', '5', '6' ) ) );

		$this->assertCount( 7, $saved['non_working_days'], 'The choice is saved as entered.' );
		$warnings = Edd::get_save_warnings();
		$this->assertCount( 1, $warnings );
		$this->assertStringContainsString( 'All 7 days are marked as non-working', $warnings[0] );
	}

	public function test_six_non_working_days_give_no_warning() {
		$this->save( array( 'wps_tofw_edd_non_working_days' => array( '0', '1', '2', '3', '4', '6', '6' ) ) );

		$this->assertSame( array(), Edd::get_save_warnings() );
	}

	public function test_both_problems_are_reported_together() {
		$this->save(
			array(
				'wps_tofw_edd_non_working_days' => array( '0', '1', '2', '3', '4', '5', '6' ),
				'wps_tofw_edd_holidays'         => 'bad',
			)
		);

		$this->assertCount( 2, Edd::get_save_warnings() );
	}

	public function test_no_warnings_before_saving() {
		$this->assertSame( array(), Edd::get_save_warnings() );
	}

	public function test_settings_tab_shows_escaped_warnings_after_saving() {
		$this->save( array( 'wps_tofw_edd_holidays' => "2026-12-01\n<script>x</script>" ) );

		$html = $this->renderTab();

		$this->assertStringContainsString( 'Settings saved.', $html );
		$this->assertStringContainsString( 'notice notice-warning', $html );
		$this->assertStringContainsString( '1 holiday line was not saved', $html );
		$this->assertStringNotContainsString( '<script>x</script>', $html, 'Rejected values are escaped.' );
	}

	public function test_settings_tab_without_problems_has_no_warning() {
		$this->save( array( 'wps_tofw_edd_holidays' => '2026-12-01' ) );

		$html = $this->renderTab();

		$this->assertStringContainsString( 'Settings saved.', $html );
		$this->assertStringNotContainsString( 'notice-warning', $html );
	}
}
