<?php
/**
 * Minimal replacement for WooCommerce's OrderUtil, loaded only in an isolated test process.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Automattic\WooCommerce\Utilities;

if ( ! class_exists( __NAMESPACE__ . '\OrderUtil', false ) ) {
	/**
	 * Lets a test switch HPOS on or off.
	 */
	class OrderUtil {

		/**
		 * Whether HPOS is enabled.
		 *
		 * @var bool
		 */
		public static $hpos = false;

		/**
		 * HPOS flag.
		 *
		 * @return bool
		 */
		public static function custom_orders_table_usage_is_enabled() {
			return self::$hpos;
		}
	}
}
