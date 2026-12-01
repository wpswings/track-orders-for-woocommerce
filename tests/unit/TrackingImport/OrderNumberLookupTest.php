<?php
/**
 * WPS-8396 / issue #135: CSV "order_number" column is resolved by the visible order number.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\TrackingImport;

require_once __DIR__ . '/fixtures.php';

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tests\Unit\TestCase;

/**
 * Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number() and its use in the import.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class OrderNumberLookupTest extends TestCase {

	use TrackingFixtures;

	/**
	 * Arguments passed to wc_get_orders().
	 *
	 * @var array
	 */
	private $queries = array();

	/**
	 * Temporary files.
	 *
	 * @var string[]
	 */
	private $files = array();

	/**
	 * Load the classes and stub WordPress.
	 */
	protected function set_up() {
		parent::set_up();
		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce-tracking-service.php' );
		$this->requirePluginFile( 'includes/class-track-orders-for-woocommerce-tracking-import.php' );
		$this->stubTrackingEnvironment();
		$this->stubJsonResponses();
		Functions\when( 'check_ajax_referer' )->justReturn( 1 );
		Functions\when( 'current_user_can' )->justReturn( true );
		$_REQUEST      = array();
		$this->queries = array();
		$this->stubOrderNumberMeta( array() );
	}

	/**
	 * Clean up.
	 */
	protected function tear_down() {
		$_REQUEST = array();
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		parent::tear_down();
	}

	/**
	 * Stub wc_get_orders(): order number meta value => order IDs.
	 *
	 * @param array $index Number => IDs.
	 */
	private function stubOrderNumberMeta( array $index ) {
		$queries = &$this->queries;
		Functions\when( 'wc_get_orders' )->alias(
			static function ( $args ) use ( $index, &$queries ) {
				$queries[] = $args;
				$value     = $args['meta_query'][0]['value'];
				return isset( $index[ $value ] ) ? $index[ $value ] : array();
			}
		);
	}

	/**
	 * Order whose visible number differs from its ID.
	 *
	 * @param int    $id     Order ID.
	 * @param string $number Order number.
	 * @return \Mockery\MockInterface
	 */
	private function orderWithNumber( $id, $number ) {
		return $this->mockTrackableOrder(
			array(
				'id'               => $id,
				'get_order_number' => $number,
			)
		);
	}

	/**
	 * Issue #135: on a store with custom numbers, number 17 is order ID 245 even though order ID 17 exists.
	 */
	public function test_custom_number_resolves_to_its_order_not_the_same_id() {
		$this->orderWithNumber( 245, '17' );
		$this->orderWithNumber( 17, '3' );
		$this->stubOrderNumberMeta( array( '17' => array( 245 ) ) );

		$this->assertSame( 245, \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '17' ) );
		$this->assertSame( 245, \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '#17' ) );

		$query = $this->queries[0];
		$this->assertSame( 'shop_order', $query['type'] );
		$this->assertSame( 'ids', $query['return'] );
		$this->assertSame( 'OR', $query['meta_query']['relation'] );
		$this->assertContains( '_order_number', array_column( array_slice( $query['meta_query'], 1 ), 'key' ) );
	}

	/**
	 * Without a custom number plugin the ID is used, because get_order_number() equals it.
	 */
	public function test_falls_back_to_id_when_number_matches() {
		$this->mockTrackableOrder( array( 'id' => 50 ) );
		$this->assertSame( 50, \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '50' ) );
	}

	/**
	 * The ID is NOT used when that order shows another number.
	 */
	public function test_id_with_other_number_is_rejected() {
		$this->orderWithNumber( 60, 'WC-1001' );
		$result = \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '60' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wps_tofw_order_number_not_found', $result->get_error_code() );
	}

	/**
	 * Alphanumeric numbers (prefix/suffix) are matched case-insensitively.
	 */
	public function test_alphanumeric_number() {
		$this->orderWithNumber( 70, 'WC-1001' );
		$this->stubOrderNumberMeta( array( 'wc-1001' => array( 70 ) ) );
		$this->assertSame( 70, \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( 'wc-1001' ) );
	}

	/**
	 * Sequential Order Numbers style filter mapping number => ID is honoured (verified by get_order_number()).
	 */
	public function test_order_tracking_filter_is_used() {
		$this->orderWithNumber( 245, '17' );
		$this->orderWithNumber( 17, '3' );
		Filters\expectApplied( 'woocommerce_shortcode_order_tracking_order_id' )->once()->with( '17' )->andReturn( 245 );

		$this->assertSame( 245, \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '17' ) );
	}

	/**
	 * Two orders showing the same number are rejected as ambiguous.
	 */
	public function test_ambiguous_number_is_rejected() {
		$this->orderWithNumber( 80, '900' );
		$this->orderWithNumber( 81, '900' );
		$this->stubOrderNumberMeta( array( '900' => array( 80, 81 ) ) );

		$result = \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '900' );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wps_tofw_order_number_ambiguous', $result->get_error_code() );
		$this->assertStringContainsString( '80, 81', $result->get_error_message() );
	}

	/**
	 * Unknown, empty and refund-only numbers are rejected.
	 */
	public function test_unknown_empty_and_refund() {
		$this->assertSame( 'wps_tofw_order_number_not_found', \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '12345' )->get_error_code() );
		$this->assertSame( 'wps_tofw_missing_order_number', \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( ' # ' )->get_error_code() );

		$this->mockTrackableOrder( array( 'id' => 90, 'get_type' => 'shop_order_refund' ) );
		$this->assertSame( 'wps_tofw_order_number_not_found', \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( '90' )->get_error_code() );
	}

	/**
	 * The lookup can be short-circuited by a filter.
	 */
	public function test_pre_filter() {
		Filters\expectApplied( 'wps_tofw_tracking_import_pre_resolve_order_number' )->once()->andReturn( '321' );
		$this->assertSame( 321, \Track_Orders_For_Woocommerce_Tracking_Import::resolve_order_number( 'X' ) );
	}

	/**
	 * "Order Number" is its own column; order_id is not required when it is present.
	 */
	public function test_csv_order_number_column() {
		$path          = tempnam( sys_get_temp_dir(), 'tofw135' );
		$this->files[] = $path;
		file_put_contents( $path, "Order Number,carrier,tracking_number\n#17,UPS,1Z1\n" );

		$rows = \Track_Orders_For_Woocommerce_Tracking_Import::parse_csv_file( $path, 10 );
		$this->assertSame( '', $rows[0]['data']['order_id'] );
		$this->assertSame( '17', $rows[0]['data']['order_number'] );

		$this->assertSame( 'wps_tofw_csv_missing_columns', \Track_Orders_For_Woocommerce_Tracking_Import::map_header( array( 'carrier', 'tracking_number' ) )->get_error_code() );
		$this->assertSame(
			array(
				'order_number'    => 0,
				'order_id'        => 1,
				'carrier'         => 2,
				'tracking_number' => 3,
			),
			\Track_Orders_For_Woocommerce_Tracking_Import::map_header( array( 'order_number', 'order_id', 'carrier', 'tracking_number' ) )
		);
	}

	/**
	 * Validation resolves order numbers to IDs, rejects unknown / ambiguous / conflicting rows, and the
	 * import then writes to the resolved order.
	 */
	public function test_import_uses_resolved_order() {
		$this->orderWithNumber( 245, '17' );
		$wrong = $this->orderWithNumber( 17, '3' );
		$this->orderWithNumber( 80, '900' );
		$this->orderWithNumber( 81, '900' );
		$this->stubOrderNumberMeta(
			array(
				'17'  => array( 245 ),
				'900' => array( 80, 81 ),
			)
		);

		$rows = array(
			array( 'order_number' => '17', 'carrier' => 'UPS', 'tracking_number' => '1Z17' ),
			array( 'order_number' => '404', 'carrier' => 'UPS', 'tracking_number' => '1Z404' ),
			array( 'order_number' => '900', 'carrier' => 'UPS', 'tracking_number' => '1Z900' ),
			array( 'order_number' => '17', 'order_id' => '17', 'carrier' => 'UPS', 'tracking_number' => '1Z99' ),
		);
		$job_rows = array();
		foreach ( $rows as $i => $data ) {
			$job_rows[] = array(
				'line'   => $i + 2,
				'data'   => array_merge( array_fill_keys( \Track_Orders_For_Woocommerce_Tracking_Import::COLUMNS, '' ), $data ),
				'valid'  => null,
				'errors' => array(),
				'result' => '',
			);
		}
		$this->setOptions(
			array(
				'wps_tofw_tracking_import_job_job1' => array(
					'id'          => 'job1',
					'user_id'     => 1,
					'created'     => time(),
					'status'      => 'validating',
					'notify'      => 'none',
					'rows'        => $job_rows,
					'validated'   => 0,
					'pending_qty' => array(),
					'seen'        => array(),
					'queue'       => array(),
					'next_batch'  => 0,
					'processed'   => 0,
					'succeeded'   => 0,
					'failed'      => 0,
				),
			)
		);
		$_REQUEST['job_id'] = 'job1';

		try {
			( new \Track_Orders_For_Woocommerce_Tracking_Import( '1.0.0' ) )->ajax_validate();
			$this->fail( 'no JSON response' );
		} catch ( JsonResponse $response ) {
			$this->assertSame( array( 'total' => 4, 'valid' => 1, 'invalid' => 3 ), $response->data['summary'] );
			$by_line = array_column( $response->data['rows'], null, 'line' );
			$this->assertSame( '245', $by_line[2]['order_id'] );
			$this->assertSame( '17', $by_line[2]['order_number'] );
			$this->assertSame( array( 'No order found with order number 404.' ), $by_line[3]['errors'] );
			$this->assertStringContainsString( 'more than one order', $by_line[4]['errors'][0] );
			$this->assertSame( array( 'Order number 17 does not belong to order ID 17.' ), $by_line[5]['errors'] );
		}

		$job           = $this->getOption( 'wps_tofw_tracking_import_job_job1' );
		$job['status'] = 'queued';
		$job['queue']  = array( array( 0 ) );
		$this->setOptions( array( 'wps_tofw_tracking_import_job_job1' => $job ) );
		Functions\when( 'wp_set_current_user' )->justReturn( null );

		$wrong->shouldNotReceive( 'save' );
		( new \Track_Orders_For_Woocommerce_Tracking_Import( '1.0.0' ) )->process_batch( 'job1', 0 );

		$this->assertSame( '1Z17', $this->getOrderMeta( 245, 'wps_tofw_package_tracking_number' ) );
		$this->assertSame( 1, $this->getOption( 'wps_tofw_tracking_import_job_job1' )['succeeded'] );
	}
}
