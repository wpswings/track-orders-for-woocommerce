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
		echo $header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks.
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
		echo self::$footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks.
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
	 * Reset the state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$open        = false;
		self::$footer_html = '';
	}
}
