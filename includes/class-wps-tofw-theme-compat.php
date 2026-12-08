<?php
/**
 * Header / footer output for the plugin's full-page templates (track order pages).
 *
 * Classic themes: get_header() / get_footer() as before.
 * Block themes (e.g. Twenty Twenty-Five) have no header.php / footer.php, so get_header()
 * prints "Deprecated: File Theme without header.php" and the page has no site header,
 * menu or footer. There, the document shell is printed here and the theme's "header" and
 * "footer" template parts are rendered, like WordPress' own template canvas does.
 *
 * @package Track_Orders_For_Woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme compatibility for the full-page templates.
 */
class Wps_Tofw_Theme_Compat {

	/**
	 * Footer markup rendered together with the header (before wp_head(), so its block styles are enqueued in time).
	 *
	 * @var string
	 */
	private static $footer_html = '';

	/**
	 * Whether the block theme document shell is open.
	 *
	 * @var bool
	 */
	private static $open = false;

	/**
	 * Whether the active theme is a block theme.
	 *
	 * @return bool
	 */
	public static function is_block_theme() {
		$is_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		/**
		 * Filter whether the track order templates render the block theme header / footer.
		 *
		 * @since 1.2.9
		 * @param bool $is_block_theme Block theme active.
		 */
		return (bool) apply_filters( 'wps_tofw_use_block_theme_template_parts', $is_block_theme );
	}

	/**
	 * Output the page header.
	 *
	 * @param string $name Classic theme header name.
	 * @return void
	 */
	public static function header( $name = 'shop' ) {
		if ( ! self::is_block_theme() ) {
			get_header( $name );
			return;
		}
		if ( self::$open ) {
			return; // Never print the document shell twice.
		}
		self::$open = true;

		// Render the template parts before wp_head() so the styles of their blocks are printed in the head.
		$header_html       = self::render_template_part( 'header' );
		self::$footer_html = self::render_template_part( 'footer' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'wps-tofw-block-theme' ); ?>>
		<?php wp_body_open(); ?>
<div class="wp-site-blocks">
		<?php
		echo wp_kses( $header_html, self::allowed_html() );
		?>
<div class="wp-block-group wps-tofw-block-theme-main has-global-padding is-layout-constrained">
		<?php
	}

	/**
	 * Output the page footer.
	 *
	 * @param string $name Classic theme footer name.
	 * @return void
	 */
	public static function footer( $name = 'shop' ) {
		if ( ! self::is_block_theme() ) {
			get_footer( $name );
			return;
		}
		if ( ! self::$open ) {
			return;
		}
		self::$open = false;
		echo '</div>';
		echo wp_kses( self::$footer_html, self::allowed_html() );
		echo '</div>';
		wp_footer();
		echo '</body></html>';
		self::$footer_html = '';
	}

	/**
	 * Render a template part of the active block theme.
	 *
	 * @param string $slug 'header' or 'footer'.
	 * @return string
	 */
	private static function render_template_part( $slug ) {
		$slug = sanitize_key( $slug );
		return (string) do_blocks( '<!-- wp:template-part {"slug":"' . $slug . '","tagName":"' . $slug . '"} /-->' );
	}

	/**
	 * HTML allowed in the theme's header and footer template parts.
	 *
	 * The post content tags plus what blocks such as Navigation, Search and Site Logo print
	 * (inline SVG icons, the search form, responsive image attributes).
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$allowed = wp_kses_allowed_html( 'post' );

		$svg_presentation = array(
			'fill'            => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
			'opacity'         => true,
			'class'           => true,
			'style'           => true,
		);
		$extra            = array(
			'svg'      => array_merge(
				$svg_presentation,
				array(
					'xmlns'               => true,
					'viewbox'             => true,
					'width'               => true,
					'height'              => true,
					'aria-hidden'         => true,
					'aria-label'          => true,
					'focusable'           => true,
					'role'                => true,
					'preserveaspectratio' => true,
				)
			),
			'g'        => $svg_presentation,
			'path'     => array_merge( $svg_presentation, array( 'd' => true ) ),
			'circle'   => array_merge(
				$svg_presentation,
				array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				)
			),
			'ellipse'  => array_merge(
				$svg_presentation,
				array(
					'cx' => true,
					'cy' => true,
					'rx' => true,
					'ry' => true,
				)
			),
			'rect'     => array_merge(
				$svg_presentation,
				array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
					'ry'     => true,
				)
			),
			'line'     => array_merge(
				$svg_presentation,
				array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				)
			),
			'polyline' => array_merge( $svg_presentation, array( 'points' => true ) ),
			'polygon'  => array_merge( $svg_presentation, array( 'points' => true ) ),
			'form'     => array(
				'action'     => true,
				'method'     => true,
				'role'       => true,
				'novalidate' => true,
				'target'     => true,
			),
			'input'    => array(
				'type'         => true,
				'name'         => true,
				'value'        => true,
				'placeholder'  => true,
				'required'     => true,
				'autocomplete' => true,
				'size'         => true,
				'checked'      => true,
				'disabled'     => true,
				'readonly'     => true,
				'aria-label'   => true,
			),
			'button'   => array(
				'type'          => true,
				'name'          => true,
				'value'         => true,
				'disabled'      => true,
				'aria-haspopup' => true,
				'aria-pressed'  => true,
				'aria-modal'    => true,
			),
			'label'    => array( 'for' => true ),
			'select'   => array(
				'name'     => true,
				'required' => true,
				'multiple' => true,
			),
			'option'   => array(
				'value'    => true,
				'selected' => true,
			),
			'img'      => array(
				'srcset'        => true,
				'sizes'         => true,
				'loading'       => true,
				'decoding'      => true,
				'fetchpriority' => true,
			),
		);

		foreach ( $extra as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? (array) $allowed[ $tag ] : array(), _wp_add_global_attributes( $attributes ) );
		}

		/**
		 * Filter the HTML allowed in the block theme header and footer of the track order pages.
		 *
		 * @since 1.2.9
		 * @param array $allowed Allowed tags and attributes, as for wp_kses().
		 */
		return (array) apply_filters( 'wps_tofw_block_theme_allowed_html', $allowed );
	}

	/**
	 * Reset the state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$open        = false;
		self::$footer_html = '';
	}
}
