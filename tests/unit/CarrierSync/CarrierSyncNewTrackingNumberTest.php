<?php
/**
 * Carrier sync re-checks an order when a new tracking number is added and only
 * auto-completes once every shipment is delivered (WPS-8397, GitHub #114).
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\CarrierSync;

use Brain\Monkey\Functions;
use Mockery;
use Track_Orders_For_Woocommerce_Carrier_Sync as Carrier_Sync;
use Track_Orders_For_Woocommerce_Tracking_Service as Tracking_Service;

require_once __DIR__ . '/CarrierSyncTestSupport.php';
require_once TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'includes/class-track-orders-for-woocommerce-tracking-service.php';

/**
 * Tests for reset_on_tracking_change() and the multi-shipment auto-complete rules.
 */
class CarrierSyncNewTrackingNumberTest extends CarrierSyncTestCase {

	/**
	 * Order notes added to the mocked order.
	 *
	 * @var string[]
	 */
	private $notes = array();

	protected function set_up() {
		parent::set_up();
		$this->setOptions( array( 'wps_tofw_carrier_sync_auto_complete' => 'on' ) );
	}

	/**
	 * Shipment entry as stored by the tracking service.
	 *
	 * @param string $number Tracking number.
	 * @param array  $items  Items ( item_id => qty ).
	 * @return array
	 */
	private function shipment( $number, array $items = array() ) {
		$list = array();
		foreach ( $items as $item_id => $qty ) {
			$list[] = array(
				'item_id' => $item_id,
				'sku'     => '',
				'name'    => 'Item ' . $item_id,
				'qty'     => $qty,
			);
		}
		return array(
			'id'              => 'shp_' . strtolower( $number ),
			'carrier'         => 'ups',
			'carrier_label'   => 'UPS',
			'tracking_number' => $number,
			'ship_date'       => '2026-11-20',
			'items'           => $list,
			'source'          => 'csv',
		);
	}

	/**
	 * Line item double.
	 *
	 * @param int $qty Quantity.
	 * @return \Mockery\MockInterface
	 */
	private function lineItem( $qty ) {
		$item = Mockery::mock( 'WC_Order_Item_Product' );
		$item->shouldReceive( 'get_quantity' )->andReturn( $qty );
		return $item;
	}

	/**
	 * Order whose latest tracking number is $number.
	 *
	 * @param string $number Latest tracking number.
	 * @param array  $meta   Extra meta.
	 * @param array  $props  Extra mockOrder() props.
	 * @return \Mockery\MockInterface
	 */
	private function order( $number, array $meta = array(), array $props = array() ) {
		$notes = &$this->notes;
		return $this->mockOrder(
			array_merge(
				array(
					'id'                         => 31,
					'meta'                       => array_merge(
						array(
							'wps_tofw_package_tracking_number'   => $number,
							'wps_tofw_selected_shipping_service' => 'ups',
						),
						$meta
					),
					'add_order_note'             => static function ( $note ) use ( &$notes ) {
						$notes[] = $note;
						return count( $notes );
					},
					'has_status'                 => false,
					'get_items'                  => array(),
					'get_qty_refunded_for_item'  => 0,
				),
				$props
			)
		);
	}

	/*
	 * reset_on_tracking_change().
	 */

	public function test_new_tracking_number_resets_delivered_status() {
		$order = $this->order(
			'B2',
			array(
				Carrier_Sync::META_STATUS       => 'delivered',
				Carrier_Sync::META_EVENTS       => array( array( 'time' => 1, 'description' => 'Delivered (A)' ) ),
				Carrier_Sync::META_LAST_CHECKED => 100,
				Carrier_Sync::META_UPDATED      => 100,
				Carrier_Sync::META_NUMBER       => 'A1',
				Carrier_Sync::META_NUMBERS      => array( 'A1' => 'delivered' ),
				Carrier_Sync::META_RECHECK      => '1',
			)
		);
		$order->shouldReceive( 'save' )->once();

		$this->assertTrue( ( new Carrier_Sync() )->reset_on_tracking_change( $order, 'ups', 'B2' ) );

		foreach ( array( Carrier_Sync::META_STATUS, Carrier_Sync::META_EVENTS, Carrier_Sync::META_LAST_CHECKED, Carrier_Sync::META_UPDATED, Carrier_Sync::META_NUMBER, Carrier_Sync::META_RECHECK ) as $key ) {
			$this->assertNull( $this->getOrderMeta( 31, $key ), $key . ' is cleared' );
		}
		$this->assertSame( array( 'A1' => 'delivered' ), $this->getOrderMeta( 31, Carrier_Sync::META_NUMBERS ), 'per-number history is kept' );
	}

	public function test_same_tracking_number_does_not_reset_status() {
		$order = $this->order(
			'A1',
			array(
				Carrier_Sync::META_STATUS => 'delivered',
				Carrier_Sync::META_NUMBER => 'A1',
			)
		);
		$order->shouldReceive( 'save' )->never();

		$this->assertFalse( ( new Carrier_Sync() )->reset_on_tracking_change( $order, 'ups', ' a1 ' ), 'comparison ignores case and spaces' );
		$this->assertSame( 'delivered', $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ) );
	}

	public function test_never_synced_order_is_not_touched() {
		$order = $this->order( 'B2' );
		$order->shouldReceive( 'save' )->never();

		$this->assertFalse( ( new Carrier_Sync() )->reset_on_tracking_change( $order, 'ups', 'B2' ) );
	}

	public function test_empty_tracking_number_or_missing_order_is_ignored() {
		$order = $this->order( 'A1', array( Carrier_Sync::META_STATUS => 'delivered' ) );
		$order->shouldReceive( 'save' )->never();
		$sync = new Carrier_Sync();

		$this->assertFalse( $sync->reset_on_tracking_change( $order, 'ups', '' ) );
		$this->assertFalse( $sync->reset_on_tracking_change( 999, 'ups', 'B2' ) );
		$this->assertSame( 'delivered', $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ) );
	}

	public function test_order_id_is_accepted_and_legacy_status_without_number_is_reset() {
		$this->order( 'B2', array( Carrier_Sync::META_STATUS => 'delivered' ) );

		$this->assertTrue( ( new Carrier_Sync() )->reset_on_tracking_change( 31, 'ups', 'B2' ) );
		$this->assertNull( $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ) );
	}

	public function test_failed_lookup_without_status_is_reset_so_new_number_is_checked_now() {
		$this->order(
			'B2',
			array(
				Carrier_Sync::META_LAST_CHECKED => time(),
				Carrier_Sync::META_ERROR        => 'Not found',
			)
		);

		$this->assertTrue( ( new Carrier_Sync() )->reset_on_tracking_change( 31, 'ups', 'B2' ) );
		$this->assertNull( $this->getOrderMeta( 31, Carrier_Sync::META_LAST_CHECKED ) );
		$this->assertNull( $this->getOrderMeta( 31, Carrier_Sync::META_ERROR ) );
	}

	/*
	 * sync_order() with a new tracking number.
	 */

	public function test_sync_of_new_number_replaces_old_delivered_status_and_timeline() {
		$provider = new FakeProvider( 'fake', true, null, array( array( 'status' => 'in_transit', 'events' => array() ) ) );
		$this->useProviders( array( 'fake' => $provider ) );
		$order = $this->order(
			'B2',
			array(
				Carrier_Sync::META_STATUS  => 'delivered',
				Carrier_Sync::META_EVENTS  => array( array( 'time' => 1, 'description' => 'Delivered (A)' ) ),
				Carrier_Sync::META_NUMBER  => 'A1',
				Carrier_Sync::META_NUMBERS => array( 'A1' => 'delivered' ),
			)
		);
		$order->shouldReceive( 'update_status' )->never();

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertSame( array( array( 'ups', 'B2' ) ), $provider->calls );
		$this->assertSame( 'in_transit', $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ) );
		$this->assertSame( array(), $this->getOrderMeta( 31, Carrier_Sync::META_EVENTS ), "A's history is not shown for B" );
		$this->assertSame( 'B2', $this->getOrderMeta( 31, Carrier_Sync::META_NUMBER ) );
		$this->assertSame(
			array(
				'A1' => 'delivered',
				'B2' => 'in_transit',
			),
			$this->getOrderMeta( 31, Carrier_Sync::META_NUMBERS )
		);
	}

	public function test_pending_reply_for_new_number_is_not_masked_by_old_status() {
		$this->useProviders( array( 'fake' => new FakeProvider( 'fake', true, null, array( array( 'status' => 'pending' ) ) ) ) );
		$this->order(
			'B2',
			array(
				Carrier_Sync::META_STATUS => 'delivered',
				Carrier_Sync::META_NUMBER => 'A1',
			)
		);

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertSame( 'pending', $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ) );
	}

	/*
	 * Auto-complete with several shipments.
	 */

	public function test_completes_when_every_tracking_number_is_delivered() {
		$provider = new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) );
		$this->useProviders( array( 'fake' => $provider ) );
		$order = $this->order(
			'B2',
			array(
				Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1' ), $this->shipment( 'B2' ) ),
				Carrier_Sync::META_NUMBERS       => array( 'A1' => 'delivered' ),
			)
		);
		$order->shouldReceive( 'update_status' )->once()->with( 'completed', Mockery::type( 'string' ) );

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertCount( 1, $provider->calls, 'known delivered numbers are not looked up again' );
		$this->assertNull( $this->getOrderMeta( 31, Carrier_Sync::META_RECHECK ) );
	}

	public function test_does_not_complete_while_another_tracking_number_is_in_transit() {
		$provider = new FakeProvider(
			'fake',
			true,
			null,
			array(
				array( 'status' => 'delivered' ),
				array( 'status' => 'in_transit' ),
			)
		);
		$this->useProviders( array( 'fake' => $provider ) );
		$order = $this->order(
			'B2',
			array( Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1' ), $this->shipment( 'B2' ) ) )
		);
		$order->shouldReceive( 'update_status' )->never();

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertSame( array( array( 'ups', 'B2' ), array( 'ups', 'A1' ) ), $provider->calls, 'the other shipment is looked up' );
		$this->assertSame( 'delivered', $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ), 'tracking page shows the latest shipment' );
		$this->assertSame( '1', $this->getOrderMeta( 31, Carrier_Sync::META_RECHECK ), 'order stays in the sync queue' );
		$this->assertSame(
			array(
				'B2' => 'delivered',
				'A1' => 'in_transit',
			),
			$this->getOrderMeta( 31, Carrier_Sync::META_NUMBERS )
		);
		$this->assertSame( $this->usage( 2 ), $this->getOption( Carrier_Sync::USAGE_OPTION ), 'every lookup counts' );
	}

	public function test_recheck_run_completes_once_the_other_shipment_is_delivered() {
		$this->useProviders( array( 'fake' => new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) ) ) );
		$order = $this->order(
			'B2',
			array(
				Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1' ), $this->shipment( 'B2' ) ),
				Carrier_Sync::META_STATUS        => 'delivered',
				Carrier_Sync::META_NUMBER        => 'B2',
				Carrier_Sync::META_NUMBERS       => array(
					'B2' => 'delivered',
					'A1' => 'in_transit',
				),
				Carrier_Sync::META_RECHECK       => '1',
			)
		);
		$order->shouldReceive( 'update_status' )->once()->with( 'completed', Mockery::type( 'string' ) );

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertNull( $this->getOrderMeta( 31, Carrier_Sync::META_RECHECK ) );
		$this->assertSame( array(), $this->notes, 'no duplicate "Delivered" note for an unchanged status' );
	}

	public function test_other_shipment_is_counted_undelivered_when_quota_is_used_up() {
		$this->setOptions( array( Carrier_Sync::USAGE_OPTION => $this->usage( 49 ) ) );
		$provider = new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) );
		$this->useProviders( array( 'fake' => $provider ) );
		$order = $this->order(
			'B2',
			array( Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1' ), $this->shipment( 'B2' ) ) )
		);
		$order->shouldReceive( 'update_status' )->never();

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertCount( 1, $provider->calls );
		$this->assertSame( '1', $this->getOrderMeta( 31, Carrier_Sync::META_RECHECK ) );
	}

	public function test_other_shipment_lookup_error_blocks_auto_complete() {
		$provider = new FakeProvider(
			'fake',
			true,
			null,
			array(
				array( 'status' => 'delivered' ),
				new \WP_Error( 'down', 'API down' ),
			)
		);
		$this->useProviders( array( 'fake' => $provider ) );
		$order = $this->order(
			'B2',
			array( Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1' ), $this->shipment( 'B2' ) ) )
		);
		$order->shouldReceive( 'update_status' )->never();

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertSame( '1', $this->getOrderMeta( 31, Carrier_Sync::META_RECHECK ) );
	}

	public function test_partial_shipment_with_unshipped_items_is_not_completed() {
		$this->useProviders( array( 'fake' => new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) ) ) );
		$order = $this->order(
			'A1',
			array( Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1', array( 5 => 1 ) ) ) ),
			array(
				'get_items' => array(
					5 => $this->lineItem( 2 ),
					6 => $this->lineItem( 1 ),
				),
			)
		);
		$order->shouldReceive( 'update_status' )->never();

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertSame( 'delivered', $this->getOrderMeta( 31, Carrier_Sync::META_STATUS ) );
	}

	public function test_completes_when_every_item_is_shipped_and_delivered() {
		$this->useProviders( array( 'fake' => new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) ) ) );
		$order = $this->order(
			'B2',
			array(
				Tracking_Service::META_SHIPMENTS => array(
					$this->shipment( 'A1', array( 5 => 1 ) ),
					$this->shipment( 'B2', array( 5 => 1, 6 => 1 ) ),
				),
				Carrier_Sync::META_NUMBERS       => array( 'A1' => 'delivered' ),
			),
			array(
				'get_items' => array(
					5 => $this->lineItem( 2 ),
					6 => $this->lineItem( 1 ),
				),
			)
		);
		$order->shouldReceive( 'update_status' )->once()->with( 'completed', Mockery::type( 'string' ) );

		( new Carrier_Sync() )->sync_order( 31 );
	}

	public function test_refunded_quantity_does_not_count_as_unshipped() {
		$this->useProviders( array( 'fake' => new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) ) ) );
		$order = $this->order(
			'A1',
			array( Tracking_Service::META_SHIPMENTS => array( $this->shipment( 'A1', array( 5 => 1 ) ) ) ),
			array(
				'get_items'                 => array( 5 => $this->lineItem( 2 ) ),
				'get_qty_refunded_for_item' => -1,
			)
		);
		$order->shouldReceive( 'update_status' )->once()->with( 'completed', Mockery::type( 'string' ) );

		( new Carrier_Sync() )->sync_order( 31 );
	}

	public function test_recheck_flag_is_cleared_when_auto_complete_is_turned_off() {
		$this->setOptions( array( 'wps_tofw_carrier_sync_auto_complete' => 'off' ) );
		$this->useProviders( array( 'fake' => new FakeProvider( 'fake', true, null, array( array( 'status' => 'delivered' ) ) ) ) );
		$order = $this->order(
			'B2',
			array(
				Carrier_Sync::META_STATUS  => 'delivered',
				Carrier_Sync::META_NUMBER  => 'B2',
				Carrier_Sync::META_RECHECK => '1',
			)
		);
		$order->shouldReceive( 'update_status' )->never();

		( new Carrier_Sync() )->sync_order( 31 );

		$this->assertNull( $this->getOrderMeta( 31, Carrier_Sync::META_RECHECK ) );
	}

	public function test_recheck_orders_are_included_in_the_sync_query() {
		$query = null;
		Functions\when( 'wc_get_order_statuses' )->justReturn( array( 'wc-processing' => 'Processing' ) );
		Functions\when( 'wc_get_orders' )->alias(
			static function ( $args ) use ( &$query ) {
				$query = $args;
				return array();
			}
		);

		( new Carrier_Sync() )->get_orders_to_sync( 5 );

		$this->assertContains(
			array(
				'key'   => Carrier_Sync::META_RECHECK,
				'value' => '1',
			),
			$query['meta_query'][1]
		);
	}
}
