<?php
/**
 * Minimal WooCommerce OrderUtil double (HPOS switch) for unit tests.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Automattic\WooCommerce\Utilities;

if ( ! class_exists( __NAMESPACE__ . '\OrderUtil' ) ) {
	/**
	 * OrderUtil double.
	 */
	class OrderUtil {

		/**
		 * Whether HPOS is enabled.
		 *
		 * @var bool
		 */
		public static $hpos = true;

		/**
		 * Whether HPOS is enabled.
		 *
		 * @return bool
		 */
		public static function custom_orders_table_usage_is_enabled() {
			return self::$hpos;
		}
	}
}
