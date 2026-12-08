<?php
/**
 * WPS-8402 (#116): on block themes (Twenty Twenty-Five) the tracking page templates called
 * get_header() / get_footer(), which print "Deprecated: File Theme without header.php" and
 * output no site header, menu or footer. They now go through Wps_Tofw_Theme_Compat, which
 * renders the block theme's header / footer template parts. Template1 also fired
 * woocommerce_before_main_content twice (duplicated breadcrumb).
 *
 * @package Track_Orders_For_Woocommerce
 */

namespace Tests\Unit\ThemeCompat;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Tests\Unit\TestCase;
use Wps_Tofw_Theme_Compat;

/**
 * Theme compatibility of the full-page templates.
 */
class ThemeCompatTest extends TestCase {

	/**
	 * Templates rendered as a full page by template_include.
	 */
	const PAGE_TEMPLATES = array(
		'template/wps-track-order-myaccount-page-template1.php',
		'template/wps-track-order-myaccount-page-template2.php',
		'template/wps-track-order-myaccount-page-template3.php',
		'template/wps-map-new-template.php',
		'template/wps-guest-track-order-page.php',
		'template/wps-order-tracking-page.php',
	);

	/**
	 * wp_kses() calls: array( html, allowed ).
	 *
	 * @var array
	 */
	public $kses_calls = array();

	/**
	 * Set up.
	 */
	protected function set_up() {
		parent::set_up();
		$this->requirePluginFile( 'includes/class-wps-tofw-theme-compat.php' );
		Wps_Tofw_Theme_Compat::reset();
		Functions\when( 'sanitize_key' )->alias(
			static function ( $key ) {
				return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
			}
		);
		Functions\when( 'language_attributes' )->alias(
			static function () {
				echo 'lang="en-US"';
			}
		);
		Functions\when( 'bloginfo' )->alias(
			static function () {
				echo 'UTF-8';
			}
		);
		Functions\when( 'wp_head' )->alias(
			static function () {
				echo '<!--wp_head-->';
			}
		);
		Functions\when( 'wp_body_open' )->alias(
			static function () {
				echo '<!--wp_body_open-->';
			}
		);
		Functions\when( 'wp_footer' )->alias(
			static function () {
				echo '<!--wp_footer-->';
			}
		);
		Functions\when( 'body_class' )->alias(
			static function ( $class = '' ) {
				echo 'class="page ' . $class . '"'; // phpcs:ignore
			}
		);
		Functions\when( 'wp_kses_allowed_html' )->justReturn(
			array(
				'header' => array( 'class' => true ),
				'footer' => array( 'class' => true ),
				'a'      => array( 'href' => true ),
			)
		);
		Functions\when( '_wp_add_global_attributes' )->alias(
			static function ( $value ) {
				return array_merge(
					(array) $value,
					array(
						'class'  => true,
						'id'     => true,
						'style'  => true,
						'data-*' => true,
					)
				);
			}
		);
		$this->kses_calls = array();
		$test             = $this;
		Functions\when( 'wp_kses' )->alias(
			static function ( $html, $allowed ) use ( $test ) {
				$test->kses_calls[] = array( $html, $allowed );
				return $html;
			}
		);
		Functions\when( 'do_blocks' )->alias(
			static function ( $content ) {
				if ( preg_match( '/"slug":"([a-z]+)","tagName":"([a-z]+)"/', $content, $m ) ) {
					return '<' . $m[2] . ' class="wp-block-template-part">' . $m[1] . '-part</' . $m[2] . '>';
				}
				return '';
			}
		);
	}

	/**
	 * The rendered header and footer parts are printed through wp_kses() with an allow list
	 * that keeps what the Navigation / Search / Site Logo blocks output.
	 */
	public function test_block_theme_template_parts_are_printed_through_wp_kses() {
		Functions\when( 'wp_is_block_theme' )->justReturn( true );

		$html = $this->capture(
			static function () {
				Wps_Tofw_Theme_Compat::header();
				Wps_Tofw_Theme_Compat::footer();
			}
		);

		$this->assertStringContainsString( 'header-part', $html );
		$this->assertStringContainsString( 'footer-part', $html );
		$this->assertCount( 2, $this->kses_calls );
		$this->assertStringContainsString( 'header-part', $this->kses_calls[0][0] );
		$this->assertStringContainsString( 'footer-part', $this->kses_calls[1][0] );

		$allowed = $this->kses_calls[0][1];
		foreach ( array( 'header', 'footer', 'a', 'svg', 'path', 'form', 'input', 'button', 'label' ) as $tag ) {
			$this->assertArrayHasKey( $tag, $allowed, $tag . ' must be allowed' );
		}
		$this->assertTrue( $allowed['svg']['viewbox'] );
		$this->assertTrue( $allowed['path']['d'] );
		$this->assertTrue( $allowed['input']['placeholder'] );
		$this->assertTrue( $allowed['button']['data-*'] );
		$this->assertTrue( $allowed['img']['srcset'] );
		$this->assertTrue( $allowed['a']['href'], 'post tags are kept' );
	}

	/**
	 * The allow list can be filtered.
	 */
	public function test_allowed_html_is_filterable() {
		\Brain\Monkey\Filters\expectApplied( 'wps_tofw_block_theme_allowed_html' )->once()->andReturn( array( 'p' => array() ) );
		$this->assertSame( array( 'p' => array() ), Wps_Tofw_Theme_Compat::allowed_html() );
	}

	/**
	 * Tear down.
	 */
	protected function tear_down() {
		Wps_Tofw_Theme_Compat::reset();
		parent::tear_down();
	}

	/**
	 * Capture output.
	 *
	 * @param callable $callback Callback.
	 * @return string
	 */
	private function capture( callable $callback ) {
		ob_start();
		$callback();
		return (string) ob_get_clean();
	}

	public function test_classic_theme_uses_get_header_and_get_footer() {
		Functions\when( 'wp_is_block_theme' )->justReturn( false );
		Functions\expect( 'get_header' )->once()->with( 'shop' );
		Functions\expect( 'get_footer' )->once()->with( 'shop' );
		Functions\expect( 'do_blocks' )->never();

		$html = $this->capture(
			static function () {
				Wps_Tofw_Theme_Compat::header( 'shop' );
				Wps_Tofw_Theme_Compat::footer( 'shop' );
			}
		);

		$this->assertSame( '', $html );
	}

	public function test_block_theme_renders_template_parts_instead_of_get_header() {
		Functions\when( 'wp_is_block_theme' )->justReturn( true );
		Functions\expect( 'get_header' )->never();
		Functions\expect( 'get_footer' )->never();

		$html = $this->capture(
			static function () {
				Wps_Tofw_Theme_Compat::header( 'shop' );
				echo '<p>tracking content</p>';
				Wps_Tofw_Theme_Compat::footer( 'shop' );
			}
		);

		$this->assertStringStartsWith( '<!DOCTYPE html>', ltrim( $html ) );
		$this->assertStringContainsString( '<html lang="en-US">', $html );
		$this->assertStringContainsString( '<!--wp_head-->', $html );
		$this->assertStringContainsString( 'class="page wps-tofw-block-theme"', $html );
		$this->assertStringContainsString( '<!--wp_body_open-->', $html );
		$this->assertStringContainsString( '<div class="wp-site-blocks">', $html );
		$this->assertStringContainsString( '<header class="wp-block-template-part">header-part</header>', $html );
		$this->assertStringContainsString( '<footer class="wp-block-template-part">footer-part</footer>', $html );
		$this->assertStringContainsString( '<!--wp_footer-->', $html );
		$this->assertStringEndsWith( '</body></html>', $html );

		// Order: head, header part, page content (inside the constrained layout), footer part, wp_footer.
		$positions = array_map(
			static function ( $needle ) use ( $html ) {
				return strpos( $html, $needle );
			},
			array( '<!--wp_head-->', 'header-part', 'is-layout-constrained', 'tracking content', 'footer-part', '<!--wp_footer-->' )
		);
		$sorted = $positions;
		sort( $sorted );
		$this->assertSame( $sorted, $positions );
		$this->assertSame( substr_count( $html, '<div' ), substr_count( $html, '</div>' ), 'Balanced wrappers' );
	}

	public function test_template_parts_are_rendered_before_wp_head() {
		Functions\when( 'wp_is_block_theme' )->justReturn( true );
		$calls = array();
		Functions\when( 'do_blocks' )->alias(
			static function ( $content ) use ( &$calls ) {
				$calls[] = false !== strpos( $content, '"slug":"header"' ) ? 'header' : 'footer';
				return '';
			}
		);
		Functions\when( 'wp_head' )->alias(
			static function () use ( &$calls ) {
				$calls[] = 'wp_head';
			}
		);

		$this->capture(
			static function () {
				Wps_Tofw_Theme_Compat::header();
			}
		);

		$this->assertSame( array( 'header', 'footer', 'wp_head' ), $calls );
	}

	public function test_block_theme_header_is_printed_only_once() {
		Functions\when( 'wp_is_block_theme' )->justReturn( true );

		$html = $this->capture(
			static function () {
				Wps_Tofw_Theme_Compat::header();
				Wps_Tofw_Theme_Compat::header();
				Wps_Tofw_Theme_Compat::footer();
				Wps_Tofw_Theme_Compat::footer();
			}
		);

		$this->assertSame( 1, substr_count( $html, '<!DOCTYPE html>' ) );
		$this->assertSame( 1, substr_count( $html, 'header-part' ) );
		$this->assertSame( 1, substr_count( $html, '</body></html>' ) );
	}

	public function test_block_theme_footer_without_header_prints_nothing() {
		Functions\when( 'wp_is_block_theme' )->justReturn( true );

		$this->assertSame(
			'',
			$this->capture(
				static function () {
					Wps_Tofw_Theme_Compat::footer();
				}
			)
		);
	}

	public function test_filter_can_force_classic_output_on_a_block_theme() {
		Functions\when( 'wp_is_block_theme' )->justReturn( true );
		Filters\expectApplied( 'wps_tofw_use_block_theme_template_parts' )->with( true )->andReturn( false );
		Functions\expect( 'get_header' )->once()->with( 'shop' );

		Wps_Tofw_Theme_Compat::header( 'shop' );
		$this->assertTrue( true );
	}

	public function test_page_templates_no_longer_call_get_header_or_get_footer_directly() {
		foreach ( self::PAGE_TEMPLATES as $template ) {
			$source = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . $template );
			$this->assertDoesNotMatchRegularExpression( '/(?<!::)\bget_(header|footer)\s*\(/', $source, $template );
			$this->assertStringContainsString( 'Wps_Tofw_Theme_Compat::header(', $source, $template );
			$this->assertStringContainsString( 'Wps_Tofw_Theme_Compat::footer(', $source, $template );
		}
	}

	public function test_page_templates_open_and_close_the_content_wrapper_once() {
		foreach ( self::PAGE_TEMPLATES as $template ) {
			$source = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . $template );
			$this->assertSame( 1, preg_match_all( '/do_action\(\s*\'woocommerce_before_main_content\'\s*\)/', $source ), $template . ': woocommerce_before_main_content (breadcrumb) once' );
			$this->assertSame( 1, preg_match_all( '/Wps_Tofw_Theme_Compat::header\(/', $source ), $template . ': header once' );
			$this->assertGreaterThanOrEqual( 1, preg_match_all( '/do_action\(\s*\'woocommerce_after_main_content\'\s*\)/', $source ), $template . ': wrapper closed' );
		}
	}

	public function test_compat_class_is_loaded_by_the_main_plugin_file() {
		$main = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'track-orders-for-woocommerce.php' );
		$this->assertStringContainsString( "includes/class-wps-tofw-theme-compat.php'", $main );
	}

	public function test_shipments_table_is_styled_by_the_plugin_stylesheet() {
		$css = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'public/css/track-orders-for-woocommerce-public.css' );
		$this->assertStringContainsString( '.wps-tofw-shipments table.shop_table', $css );
		$this->assertStringContainsString( '.wps-tofw-block-theme-main', $css );
	}

	/**
	 * Product thumbnails in the order details table stay inside their fixed-size box,
	 * so they cannot overlap the next rows (QA retest of #116, Template 1 on Twenty Twenty-Five).
	 */
	public function test_product_images_are_kept_inside_their_box() {
		$css = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'public/css/track-orders-for-woocommerce-public.css' );

		$box = '/\.wps_tofw_product-details-section-template table tbody td \.wps-product-img,\s*[^{]*\{[^}]*overflow:\s*hidden;/';
		$this->assertMatchesRegularExpression( $box, $css );

		$img = '/\.wps_tofw_product-details-section-template table tbody td \.wps-product-img img,\s*[^{]*\{([^}]*)\}/';
		$this->assertSame( 1, preg_match_all( '/\.wps_tofw_product-details-section-template table tbody td \.wps-product-img img,\s*[^{]*\{[^}]*object-fit:\s*cover;[^}]*\}/', $css ) );
		preg_match_all( $img, $css, $rules );
		$last = end( $rules[1] );
		$this->assertMatchesRegularExpression( '/width:\s*100%;/', $last );
		$this->assertMatchesRegularExpression( '/height:\s*100%;/', $last );
		$this->assertMatchesRegularExpression( '/max-width:\s*100%;/', $last );

		$template = (string) file_get_contents( TRACK_ORDERS_FOR_WOOCOMMERCE_DIR_PATH . 'template/wps-track-order-myaccount-page-template1.php' );
		$this->assertStringContainsString( 'wps_tofw_product-details-section-template', $template );
		$this->assertStringContainsString( 'wps-product-wrapper wps-product-img', $template );
	}
}
