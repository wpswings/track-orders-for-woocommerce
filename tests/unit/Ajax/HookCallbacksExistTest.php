<?php
/**
 * WPS-8391 (#137): a logged-out request to
 * admin-ajax.php?action=tofw_wps_standard_save_settings_filter caused a fatal error
 * because the action (also registered as wp_ajax_nopriv_) pointed to a method that
 * no longer exists on Track_Orders_For_Woocommerce_Common.
 *
 * These tests read the hook registrations in includes/class-track-orders-for-woocommerce.php
 * and check that the removed action is gone and that every registered callback exists.
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\Ajax;

use Tests\Unit\TestCase;

/**
 * Hook callbacks registered through the loader.
 */
class HookCallbacksExistTest extends TestCase {

	const MAIN_CLASS = 'includes/class-track-orders-for-woocommerce.php';

	/**
	 * Source of the main plugin class.
	 *
	 * @return string
	 */
	private static function source() {
		return (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . self::MAIN_CLASS );
	}

	/**
	 * All loader registrations: [ hook, variable, method, line ].
	 *
	 * @return array
	 */
	private static function registrations() {
		preg_match_all(
			'/->loader->add_(?:action|filter)\(\s*[\'"]([^\'"]+)[\'"]\s*,\s*\$([a-z0-9_]+)\s*,\s*[\'"]([A-Za-z0-9_]+)[\'"]/i',
			self::source(),
			$matches,
			PREG_SET_ORDER
		);
		return $matches;
	}

	/**
	 * Map of plugin class name => file that declares it.
	 *
	 * @return array
	 */
	private static function classFiles() {
		$map      = array();
		$root     = TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH;
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			$path = $file->getPathname();
			if ( 'php' !== $file->getExtension() || preg_match( '#/(vendor|node_modules|tests)/#', substr( $path, strlen( $root ) - 1 ) ) ) {
				continue;
			}
			if ( preg_match_all( '/^\s*(?:abstract\s+|final\s+)?class\s+([A-Za-z0-9_]+)/m', (string) file_get_contents( $path ), $classes ) ) {
				foreach ( $classes[1] as $class ) {
					$map[ $class ] = $path;
				}
			}
		}
		return $map;
	}

	/**
	 * Unknown / removed actions are not registered for anyone, logged in or not.
	 *
	 * @return array
	 */
	public function removed_actions() {
		return array(
			'logged-in' => array( 'wp_ajax_tofw_wps_standard_save_settings_filter' ),
			'nopriv'    => array( 'wp_ajax_nopriv_tofw_wps_standard_save_settings_filter' ),
		);
	}

	/**
	 * @dataProvider removed_actions
	 * @param string $hook Hook name.
	 */
	public function test_removed_settings_action_is_not_registered( $hook ) {
		$this->assertStringNotContainsString( "'" . $hook . "'", self::source() );
	}

	public function test_common_class_has_no_settings_save_handler() {
		$this->requirePluginFile( 'common/class-track-orders-for-woocommerce-common.php' );
		$this->assertFalse( method_exists( 'Track_Orders_For_Woocommerce_Common', 'tofw_wps_standard_save_settings_filter' ) );
	}

	public function test_every_registered_callback_method_exists() {
		preg_match_all( '/\$([a-z0-9_]+)\s*=\s*new\s+([A-Za-z0-9_]+)\s*\(/i', self::source(), $objects, PREG_SET_ORDER );
		$var_class = array();
		foreach ( $objects as $object ) {
			$var_class[ $object[1] ] = $object[2];
		}
		$class_files = self::classFiles();

		$registrations = self::registrations();
		$this->assertGreaterThan( 50, count( $registrations ), 'Expected to find the loader registrations.' );

		$missing = array();
		$checked = 0;
		foreach ( $registrations as $registration ) {
			list( , $hook, $var, $method ) = $registration;
			if ( ! isset( $var_class[ $var ], $class_files[ $var_class[ $var ] ] ) ) {
				continue; // Not a plugin object created in this file.
			}
			$class_source = (string) file_get_contents( $class_files[ $var_class[ $var ] ] );
			if ( ! preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\(/', $class_source ) ) {
				$missing[] = $hook . ' => ' . $var_class[ $var ] . '::' . $method;
			}
			++$checked;
		}

		$this->assertGreaterThan( 50, $checked );
		$this->assertSame( array(), $missing, 'Hook callbacks pointing to methods that do not exist (fatal error when the hook fires).' );
	}

	/**
	 * Every wp_ajax_nopriv_ handler that writes data must verify a nonce.
	 */
	public function test_every_nopriv_ajax_handler_checks_a_nonce() {
		$var_class = array();
		preg_match_all( '/\$([a-z0-9_]+)\s*=\s*new\s+([A-Za-z0-9_]+)\s*\(/i', self::source(), $objects, PREG_SET_ORDER );
		foreach ( $objects as $object ) {
			$var_class[ $object[1] ] = $object[2];
		}
		$class_files = self::classFiles();

		$unchecked = array();
		foreach ( self::registrations() as $registration ) {
			list( , $hook, $var, $method ) = $registration;
			if ( 0 !== strpos( $hook, 'wp_ajax_nopriv_' ) || ! isset( $var_class[ $var ], $class_files[ $var_class[ $var ] ] ) ) {
				continue;
			}
			$class_source = (string) file_get_contents( $class_files[ $var_class[ $var ] ] );
			if ( ! preg_match( '/function\s+' . preg_quote( $method, '/' ) . '\s*\([^)]*\)\s*\{(.*?)\n\t\}/s', $class_source, $body ) ) {
				$unchecked[] = $hook . ' (method not found)';
				continue;
			}
			if ( ! preg_match( '/check_ajax_referer|wp_verify_nonce|verify_nonce|nonce/i', $body[1] ) ) {
				$unchecked[] = $hook;
			}
		}

		$this->assertSame( array(), $unchecked );
	}
}
