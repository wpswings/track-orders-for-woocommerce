<?php
/**
 * WPS-8392 (#117): readme "External Services Documentation" lists every outside service.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\Readme;

use Tests\Unit\TestCase;

/**
 * Checks that 17TRACK (carrier status sync) and the OpenAI-compatible AI service
 * (order assistant) are documented, and that the documented endpoints match the code.
 */
class ReadmeExternalServicesTest extends TestCase {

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
	 * Body of the "=== External Services Documentation ===" section.
	 *
	 * @return string
	 */
	private function section() {
		$found = preg_match( '/^===\s*External Services Documentation\s*===\s*$(.*?)(?=^===?\s|\z)/ms', $this->readme, $m );
		$this->assertSame( 1, $found, 'External Services Documentation section not found' );
		return $m[1];
	}

	/**
	 * Service entries keyed by their bold "**N. Name**" heading.
	 *
	 * @return array<string,string>
	 */
	private function services() {
		$parts    = preg_split( '/^\*\*\d+\.\s*(.+?)\*\*\s*$/m', $this->section(), -1, PREG_SPLIT_DELIM_CAPTURE );
		$services = array();
		$count    = count( $parts );
		for ( $i = 1; $i < $count; $i += 2 ) {
			$services[ $parts[ $i ] ] = $parts[ $i + 1 ];
		}
		return $services;
	}

	/**
	 * The entry whose heading matches a pattern.
	 *
	 * @param string $pattern Regex.
	 * @return string
	 */
	private function service( $pattern ) {
		foreach ( $this->services() as $name => $body ) {
			if ( preg_match( $pattern, $name ) ) {
				return $body;
			}
		}
		$this->fail( "No external service heading matches $pattern. Headings: " . implode( ' | ', array_keys( $this->services() ) ) );
		return '';
	}

	/**
	 * Every documented service and its required fields.
	 *
	 * @return array
	 */
	public function new_services_provider() {
		return array(
			'17TRACK' => array( '/17TRACK/' ),
			'AI'      => array( '/OpenAI/' ),
		);
	}

	/**
	 * Each new service documents what is sent, when, where, and links terms + privacy.
	 *
	 * @dataProvider new_services_provider
	 *
	 * @param string $pattern Heading pattern.
	 */
	public function test_service_has_required_fields( $pattern ) {
		$body = $this->service( $pattern );

		$this->assertMatchesRegularExpression( '/^\*\s*Purpose:\s*\S/m', $body );
		$this->assertMatchesRegularExpression( '/^\*\s*Data Sent:\s*\S/mi', $body );
		$this->assertMatchesRegularExpression( '/^\*\s*Trigger:\s*\S/m', $body );
		$this->assertMatchesRegularExpression( '/^\*\s*Endpoints?:\s*https:\/\//m', $body );
		$this->assertMatchesRegularExpression( '/^\*\s*Terms:\s*https:\/\/\S+/m', $body );
		$this->assertMatchesRegularExpression( '/^\*\s*Privacy:\s*https:\/\/\S+/m', $body );
	}

	/**
	 * 17TRACK endpoints documented are the ones the provider calls.
	 */
	public function test_17track_endpoints_match_code() {
		$code = $this->readPluginFile( 'includes/carrier-sync/class-wps-tofw-tracking-provider-17track.php' );
		$this->assertSame( 1, preg_match( "/'wps_tofw_17track_api_base',\s*'([^']+)'/", $code, $m ) );
		$base = $m[1];

		$this->assertStringContainsString( "'gettrackinfo'", $code );
		$this->assertStringContainsString( "'register'", $code );

		$body = $this->service( '/17TRACK/' );
		$this->assertStringContainsString( $base . 'gettrackinfo', $body );
		$this->assertStringContainsString( $base . 'register', $body );
		$this->assertStringContainsString( 'tracking number', $body );
		$this->assertStringContainsString( '17token', $body, 'API key header must be documented' );
		$this->assertStringContainsString( 'Enable Automatic Carrier Status Sync', $body );
	}

	/**
	 * The AI endpoint documented is the default in code and the sent fields are listed.
	 */
	public function test_ai_endpoint_and_data_match_code() {
		$code = $this->readPluginFile( 'includes/wismo/class-track-orders-for-woocommerce-wismo.php' );
		$this->assertSame( 1, preg_match( "/self::opt\(\s*'llm_endpoint',\s*'([^']+)'\s*\)/", $code, $m ) );

		$body = $this->service( '/OpenAI/' );
		$this->assertStringContainsString( $m[1], $body );
		$this->assertStringContainsString( 'Enable AI (LLM) answers', $body );
		$this->assertStringContainsString( "'Enable AI (LLM) answers'", $code );

		// Fields of the minimal context in llm_answer() must be named in the readme.
		$fields = array(
			'order_number'       => 'order number',
			'items'              => 'item names',
			'ship_to_city'       => 'city',
			'tracking_number'    => 'tracking number',
			'estimated_delivery' => 'estimated delivery',
			'support_email'      => 'support email',
		);
		foreach ( $fields as $key => $label ) {
			$this->assertStringContainsString( "'$key'", $code );
			$this->assertStringContainsString( $label, $body );
		}
		$this->assertStringContainsString( 'question', $body );
	}

	/**
	 * Service numbering is sequential and unique.
	 */
	public function test_services_numbered_sequentially() {
		preg_match_all( '/^\*\*(\d+)\./m', $this->section(), $m );
		$numbers = array_map( 'intval', $m[1] );

		$this->assertSame( range( 1, count( $numbers ) ), $numbers );
	}

	/**
	 * All terms / privacy links are absolute https links.
	 */
	public function test_terms_and_privacy_links_are_https() {
		preg_match_all( '/^\*\s*(?:Terms(?: of Service)?|Privacy(?: Policy)?):\s*(.+)$/mi', $this->section(), $m );
		$this->assertNotEmpty( $m[1] );
		foreach ( $m[1] as $line ) {
			foreach ( preg_split( '/\s+and\s+/', trim( $line ) ) as $url ) {
				$this->assertMatchesRegularExpression( '#^https://[a-z0-9.-]+\.[a-z]{2,}/\S*$#i', trim( $url ) );
			}
		}
	}
}
