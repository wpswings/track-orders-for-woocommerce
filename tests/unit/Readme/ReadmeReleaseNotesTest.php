<?php
/**
 * WPS-8392 (#125): readme changelog, upgrade notice, headings and FAQ match release 1.2.9.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\Readme;

use Tests\Unit\TestCase;

/**
 * Checks the changelog / upgrade notice for the stable version, that changelog
 * versions are unique and descending, and that the readme is focused on order tracking.
 */
class ReadmeReleaseNotesTest extends TestCase {

	/**
	 * README.txt contents.
	 *
	 * @var string
	 */
	private $readme;

	/**
	 * Load README.txt.
	 */
	protected function set_up() {
		parent::set_up();
		$this->readme = $this->readPluginFile( 'README.txt' );
	}

	/**
	 * Read a file relative to the plugin root (line endings normalised).
	 *
	 * @param string $relative Relative path.
	 * @return string
	 */
	private function readPluginFile( $relative ) {
		$path = TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . $relative;
		$this->assertFileExists( $path );
		return str_replace( "\r\n", "\n", (string) file_get_contents( $path ) );
	}

	/**
	 * Body of a top level "== Name ==" section.
	 *
	 * @param string $name Section name.
	 * @return string
	 */
	private function section( $name ) {
		$found = preg_match( '/^==\s*' . preg_quote( $name, '/' ) . '\s*==\s*$(.*?)(?=^==\s*[^=]|\z)/ms', $this->readme, $m );
		$this->assertSame( 1, $found, "Section '== $name ==' not found" );
		return $m[1];
	}

	/**
	 * Changelog entries as version => body, in file order.
	 *
	 * @param string $section Section body.
	 * @return array<int,array{0:string,1:string}>
	 */
	private function entries( $section ) {
		$parts   = preg_split( '/^=\s*(\d+(?:\.\d+)+)\b[^=\n]*=\s*$/m', $section, -1, PREG_SPLIT_DELIM_CAPTURE );
		$entries = array();
		$count   = count( $parts );
		for ( $i = 1; $i < $count; $i += 2 ) {
			$entries[] = array( $parts[ $i ], $parts[ $i + 1 ] );
		}
		return $entries;
	}

	/**
	 * Stable tag from the readme header.
	 *
	 * @return string
	 */
	private function stableTag() {
		$this->assertSame( 1, preg_match( '/^Stable tag:\s*(\S+)\s*$/m', $this->readme, $m ) );
		return $m[1];
	}

	/**
	 * Every changelog version appears once (no duplicate 1.2.6 entries).
	 */
	public function test_changelog_versions_unique() {
		$versions = array_column( $this->entries( $this->section( 'Changelog' ) ), 0 );

		$this->assertGreaterThan( 10, count( $versions ) );
		$this->assertSame( $versions, array_values( array_unique( $versions ) ), 'Duplicate changelog version' );
	}

	/**
	 * Changelog versions are listed newest first.
	 */
	public function test_changelog_versions_descending() {
		$versions = array_column( $this->entries( $this->section( 'Changelog' ) ), 0 );
		$sorted   = $versions;
		usort(
			$sorted,
			function ( $a, $b ) {
				return version_compare( $b, $a );
			}
		);
		$this->assertSame( $sorted, $versions );
	}

	/**
	 * The 1.2.7 release (guest export security fix, tagged v1.2.7) is numbered 1.2.7.
	 */
	public function test_guest_export_security_fix_is_1_2_7() {
		foreach ( $this->entries( $this->section( 'Changelog' ) ) as $entry ) {
			if ( false !== strpos( $entry[1], 'guest order-export request' ) ) {
				$this->assertSame( '1.2.7', $entry[0] );
				return;
			}
		}
		$this->fail( 'Guest order-export security fix entry not found' );
	}

	/**
	 * The stable version changelog lists every feature shipped in it.
	 *
	 * @dataProvider stable_features_provider
	 *
	 * @param string $pattern Regex the stable changelog entry must match.
	 * @param string $file    Plugin file that implements the feature.
	 */
	public function test_stable_changelog_lists_feature( $pattern, $file ) {
		$entries = $this->entries( $this->section( 'Changelog' ) );
		$this->assertSame( $this->stableTag(), $entries[0][0], 'Newest changelog entry must be the stable tag' );

		$this->assertMatchesRegularExpression( $pattern, $entries[0][1] );
		$this->assertFileExists( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . $file, 'Feature claimed in changelog has no code' );
	}

	/**
	 * Features of 1.2.9 and the file implementing each.
	 *
	 * @return array
	 */
	public function stable_features_provider() {
		return array(
			'Block'             => array( '/"Track Order" Gutenberg block/', 'includes/blocks/track-order/block.json' ),
			'HPOS'              => array( '/HPOS/', 'track-orders-for-woocommerce.php' ),
			'CSV import'        => array( '/import from CSV/i', 'includes/class-track-orders-for-woocommerce-tracking-import.php' ),
			'Tracking REST API' => array( '/Tracking REST API/', 'package/rest-api/class-track-orders-for-woocommerce-rest-api.php' ),
			'Carrier sync'      => array( '/carrier status sync via 17TRACK/i', 'includes/class-track-orders-for-woocommerce-carrier-sync.php' ),
			'Shipping apps'     => array( '/tracking import from shipping apps/i', 'includes/integrations/class-wps-tofw-integrations-manager.php' ),
			'Estimated delivery' => array( '/Estimated delivery date/i', 'includes/class-track-orders-for-woocommerce-estimated-delivery.php' ),
			'Multi-vendor'      => array( '/Multi-vendor/i', 'includes/multi-vendor/class-track-orders-for-woocommerce-multi-vendor.php' ),
			'Order assistant'   => array( '/order assistant/i', 'includes/wismo/class-track-orders-for-woocommerce-wismo.php' ),
			'Alerts/analytics'  => array( '/Delivery alerts.*Shipping Analytics/i', 'includes/class-track-orders-for-woocommerce-shipment-insights.php' ),
			'Return/Exchange'   => array( '/"Return \/ Exchange" button/', 'includes/class-wps-tofw-rma-return-link.php' ),
			'Review notice'     => array( '/Review request notice/i', 'includes/class-track-orders-for-woocommerce-review-notice.php' ),
		);
	}

	/**
	 * Upgrade Notice has exactly one entry and it is for the stable version.
	 */
	public function test_upgrade_notice_is_for_stable_version() {
		$entries = $this->entries( $this->section( 'Upgrade Notice' ) );

		$this->assertCount( 1, $entries );
		$this->assertSame( $this->stableTag(), $entries[0][0] );
		$this->assertNotSame( '', trim( $entries[0][1] ) );
		// WordPress.org shows at most 300 characters of an upgrade notice.
		$this->assertLessThanOrEqual( 300, (int) preg_match_all( '/./us', trim( $entries[0][1] ) ) );
	}

	/**
	 * Headings are about order tracking, not "WooCommerce Shipping Plugin".
	 */
	public function test_headings_focus_on_order_tracking() {
		preg_match_all( '/^={2,3}\s*(.+?)\s*={2,3}\s*$/m', $this->readme, $m );

		foreach ( $m[1] as $heading ) {
			$this->assertStringNotContainsStringIgnoringCase( 'shipping plugin', $heading );
		}
		$this->assertStringNotContainsStringIgnoringCase( 'WooCommerce shipping plugin', $this->readme );
	}

	/**
	 * The FAQ no longer explains how to set up WooCommerce shipping, and starts with a tracking question.
	 */
	public function test_faq_starts_with_tracking_question() {
		preg_match_all( '/^=\s*(.+?)\s*=\s*$/m', $this->section( 'Frequently Asked Questions' ), $m );

		$this->assertNotEmpty( $m[1] );
		$this->assertMatchesRegularExpression( '/track/i', $m[1][0] );
		foreach ( $m[1] as $question ) {
			$this->assertDoesNotMatchRegularExpression( '/set up shipping/i', $question );
		}
	}

	/**
	 * "Works with" no longer says 17TRACK is Pro only: carrier status sync uses it in Free.
	 */
	public function test_works_with_17track_free_carrier_sync() {
		$this->assertSame( 1, preg_match( '/^===\s*Works with\s*===\s*$(.*?)(?=^===?\s|\z)/ms', $this->readme, $m ) );
		$this->assertMatchesRegularExpression( '/17TRACK automatic carrier status sync \(Free/', $m[1] );
		$this->assertDoesNotMatchRegularExpression( '/Canada Post and 17TRACK \(Pro\)/', $m[1] );

		$sync = $this->readPluginFile( 'includes/class-track-orders-for-woocommerce-carrier-sync.php' );
		$this->assertStringContainsString( "'17track' => new Wps_Tofw_Tracking_Provider_17track()", $sync );
		$this->assertStringContainsString( 'const DEFAULT_MONTHLY_LIMIT = 50;', $sync, 'Readme states 50 free lookups a month' );
	}

	/**
	 * The tracking REST route documented in the FAQ is the one registered in code.
	 */
	public function test_faq_tracking_rest_route_matches_code() {
		$api = $this->readPluginFile( 'package/rest-api/class-track-orders-for-woocommerce-rest-api.php' );
		$this->assertMatchesRegularExpression( "#'tofw-route/v1',\s*'/orders/\(\?P<id>\\\\d\+\)/tracking'#", $api );
		$this->assertStringContainsString( '/wp-json/tofw-route/v1/orders/<id>/tracking', $this->section( 'Frequently Asked Questions' ) );
	}
}
