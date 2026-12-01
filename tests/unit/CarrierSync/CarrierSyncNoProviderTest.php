<?php
/**
 * Carrier sync refuses to run without any configured carrier account (WPS-8397, GitHub #124).
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\CarrierSync;

use Brain\Monkey\Functions;
use Track_Orders_For_Woocommerce_Carrier_Sync as Carrier_Sync;

require_once __DIR__ . '/CarrierSyncTestSupport.php';

/**
 * Tests for has_configured_provider(), run_batch(), handle_run_now() and the settings tab.
 */
class CarrierSyncNoProviderTest extends CarrierSyncTestCase {

	public function test_has_configured_provider() {
		$this->useProviders(
			array(
				'fedex'   => new FakeProvider( 'fedex', false ),
				'17track' => new FakeProvider( '17track', false ),
			)
		);
		$this->assertFalse( ( new Carrier_Sync() )->has_configured_provider() );
	}

	public function test_one_configured_provider_is_enough() {
		$this->useProviders(
			array(
				'fedex'   => new FakeProvider( 'fedex', false ),
				'17track' => new FakeProvider( '17track', true ),
			)
		);
		$this->assertTrue( ( new Carrier_Sync() )->has_configured_provider() );
	}

	public function test_no_providers_at_all_is_not_configured() {
		$this->useProviders( array() );
		$this->assertFalse( ( new Carrier_Sync() )->has_configured_provider() );
	}

	public function test_run_batch_does_nothing_without_provider() {
		$this->useProviders( array( 'offline' => new FakeProvider( 'offline', false ) ) );
		Functions\expect( 'wc_get_orders' )->never();
		Functions\expect( 'as_enqueue_async_action' )->never();

		$this->assertSame( 0, ( new Carrier_Sync() )->run_batch( 0 ) );
		$this->assertNull( $this->getOption( 'wps_tofw_carrier_sync_last_run' ) );
		$this->assertArrayNotHasKey( 'wps_tofw_carrier_sync_lock', $this->transients );
	}

	public function test_usage_summary_reports_provider_state() {
		$this->setOptions( array( 'date_format' => 'Y-m-d' ) );
		Functions\when( 'current_time' )->justReturn( time() );
		Functions\when( 'as_next_scheduled_action' )->justReturn( false );

		$this->useProviders( array( 'offline' => new FakeProvider( 'offline', false ) ) );
		$this->assertFalse( ( new Carrier_Sync() )->get_usage_summary()['has_provider'] );
	}

	public function test_usage_summary_reports_ready_provider() {
		$this->setOptions( array( 'date_format' => 'Y-m-d' ) );
		Functions\when( 'current_time' )->justReturn( time() );
		Functions\when( 'as_next_scheduled_action' )->justReturn( false );

		$this->useProviders( array( 'ready' => new FakeProvider( 'ready', true ) ) );
		$this->assertTrue( ( new Carrier_Sync() )->get_usage_summary()['has_provider'] );
	}

	public function test_run_now_redirect_flags_missing_provider() {
		$this->useProviders( array( 'offline' => new FakeProvider( 'offline', false ) ) );
		$args = null;
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $query ) use ( &$args ) {
				$args = $query;
				return 'url';
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		Functions\expect( 'as_enqueue_async_action' )->never();

		try {
			( new Carrier_Sync() )->handle_run_now();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}

		$this->assertSame( 'no_provider', $args['wps_tofw_sync_queued'] );
	}

	public function test_run_now_queues_batch_with_provider() {
		$this->useProviders( array( 'ready' => new FakeProvider( 'ready', true ) ) );
		$args = null;
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $query ) use ( &$args ) {
				$args = $query;
				return 'url';
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		Functions\expect( 'as_enqueue_async_action' )->once()->with( Carrier_Sync::BATCH_HOOK, array( 'chain' => 0 ), Carrier_Sync::GROUP );

		try {
			( new Carrier_Sync() )->handle_run_now();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}

		$this->assertSame( 1, $args['wps_tofw_sync_queued'] );
	}

	public function test_run_now_with_sync_disabled_keeps_old_message() {
		$this->setOptions( array( 'wps_tofw_carrier_sync_enable' => 'off' ) );
		$this->useProviders( array( 'offline' => new FakeProvider( 'offline', false ) ) );
		$args = null;
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'check_admin_referer' )->justReturn( 1 );
		Functions\when( 'add_query_arg' )->alias(
			static function ( $query ) use ( &$args ) {
				$args = $query;
				return 'url';
			}
		);
		Functions\when( 'wp_safe_redirect' )->alias(
			static function () {
				throw new \RuntimeException( 'redirect' );
			}
		);
		Functions\expect( 'as_enqueue_async_action' )->never();

		try {
			( new Carrier_Sync() )->handle_run_now();
		} catch ( \RuntimeException $e ) {
			unset( $e );
		}

		$this->assertSame( 0, $args['wps_tofw_sync_queued'] );
	}

	/**
	 * Render the settings tab partial.
	 *
	 * @param bool  $configured Whether the provider is configured.
	 * @param array $get        $_GET values.
	 * @return string
	 */
	private function renderTab( $configured, array $get = array() ) {
		global $wps_tofw_obj;
		$this->setOptions( array( 'date_format' => 'Y-m-d', 'time_format' => 'H:i' ) );
		$this->useProviders( array( 'p' => new FakeProvider( 'p', $configured ) ) );
		Functions\when( 'current_time' )->justReturn( time() );
		Functions\when( 'as_next_scheduled_action' )->justReturn( false );
		Functions\when( 'admin_url' )->justReturn( 'admin-post.php' );
		Functions\when( 'wp_nonce_field' )->justReturn( '' );
		Functions\when( 'disabled' )->alias(
			static function ( $disabled ) {
				if ( $disabled ) {
					echo " disabled='disabled'";
				}
			}
		);
		$wps_tofw_obj = \Mockery::mock();
		$wps_tofw_obj->shouldReceive( 'wps_std_plug_generate_html' )->andReturn( '' );

		$previous_get = $_GET;
		$_GET         = $get; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		ob_start();
		include TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'admin/partials/track-orders-for-woocommerce-carrier-sync.php';
		$html = ob_get_clean();
		$_GET = $previous_get;
		return $html;
	}

	public function test_tab_warns_and_disables_run_button_without_provider() {
		$html = $this->renderTab( false );

		$this->assertStringContainsString( 'Add a 17TRACK API key or turn on FedEx first', $html );
		$this->assertMatchesRegularExpression( "/<button[^>]*disabled='disabled'[^>]*>Run Sync Now/", $html );
	}

	public function test_tab_has_no_warning_and_enabled_button_with_provider() {
		$html = $this->renderTab( true );

		$this->assertStringNotContainsString( 'wps-tofw-carrier-sync-no-provider', $html );
		$this->assertDoesNotMatchRegularExpression( "/<button[^>]*disabled='disabled'[^>]*>Run Sync Now/", $html );
	}

	public function test_tab_shows_refused_run_message() {
		$html = $this->renderTab( false, array( 'wps_tofw_sync_queued' => 'no_provider' ) );

		$this->assertStringContainsString( 'The sync was not started: no carrier account is set up.', $html );
		$this->assertStringNotContainsString( 'has been queued', $html );
	}

	public function test_tab_shows_queued_message() {
		$html = $this->renderTab( true, array( 'wps_tofw_sync_queued' => '1' ) );

		$this->assertStringContainsString( 'A sync batch has been queued', $html );
	}
}
