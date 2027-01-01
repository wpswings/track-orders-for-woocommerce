/**
 * Shows the estimated delivery date on the block-based Cart page.
 *
 * The estimate is attached to every shipping rate as delivery_time (WooCommerce 9.2+).
 * The Checkout block prints it next to each rate, but the Cart block only prints the
 * selected rate's name and price, so the estimate of the selected rate(s) is rendered
 * here in the Cart order summary (ExperimentalOrderMeta slot).
 *
 * @since 1.3.0
 */
( function ( wp, wc ) {
	'use strict';

	if ( ! wp || ! wp.plugins || ! wp.element || ! wc || ! wc.blocksCheckout || ! wc.blocksCheckout.ExperimentalOrderMeta ) {
		return;
	}

	var el             = wp.element.createElement;
	var OrderMeta      = wc.blocksCheckout.ExperimentalOrderMeta;
	var decodeEntities = ( wp.htmlEntities && wp.htmlEntities.decodeEntities ) ? wp.htmlEntities.decodeEntities : function ( text ) {
		return text;
	};

	/**
	 * Unique delivery_time texts of the selected rate in each shipping package.
	 *
	 * @param {Object} cart Store cart.
	 * @return {string[]} Texts.
	 */
	function selectedEstimates( cart ) {
		var texts    = [];
		var packages = ( cart && Array.isArray( cart.shippingRates ) ) ? cart.shippingRates : [];

		packages.forEach( function ( pkg ) {
			var rates = ( pkg && Array.isArray( pkg.shipping_rates ) ) ? pkg.shipping_rates : [];
			rates.forEach( function ( rate ) {
				var text = rate && rate.selected && rate.delivery_time ? decodeEntities( String( rate.delivery_time ) ) : '';
				if ( text && -1 === texts.indexOf( text ) ) {
					texts.push( text );
				}
			} );
		} );

		return texts;
	}

	function CartEstimate( props ) {
		// The Checkout block already prints delivery_time next to each rate.
		if ( 'woocommerce/cart' !== props.context ) {
			return null;
		}
		var texts = selectedEstimates( props.cart );
		if ( ! texts.length ) {
			return null;
		}
		return el(
			'div',
			{ className: 'wps-tofw-edd wps-tofw-edd--cart wc-block-components-totals-item' },
			texts.map( function ( text ) {
				return el( 'small', { key: text, style: { display: 'block' } }, text );
			} )
		);
	}

	wp.plugins.registerPlugin( 'wps-tofw-edd-cart', {
		render: function () {
			return el( OrderMeta, null, el( CartEstimate, null ) );
		},
		scope: 'woocommerce-checkout'
	} );
}( window.wp, window.wc ) );
