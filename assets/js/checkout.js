/* Keeps totals in sync with the chosen payment method and names campaigns in the cart blocks. */
( function () {
	'use strict';
	var config = window.campaignsmithCheckout;
	if ( ! config ) {
		return;
	}

	var blocks = window.wc && window.wc.blocksCheckout;

	if ( blocks && blocks.registerCheckoutFilters ) {
		blocks.registerCheckoutFilters( 'campaignsmith-discount-campaigns-for-woocommerce', {
			coupons: function ( coupons ) {
				return coupons.map( function ( coupon ) {
					var label = config.labels[ coupon.code ];
					return label ? Object.assign( {}, coupon, { label: label } ) : coupon;
				} );
			}
		} );

		// Campaigns apply automatically, so a remove button would do nothing.
		var style = document.createElement( 'style' );
		style.textContent = Object.keys( config.labels ).map( function ( code ) {
			return '.wc-block-components-chip__remove[aria-label*="' + window.CSS.escape( config.labels[ code ] ) + '"]{display:none}';
		} ).join( '' );
		document.head.appendChild( style );
	}

	if ( ! config.payment || ! config.checkout ) {
		return;
	}

	if ( blocks && blocks.extensionCartUpdate && window.wp && window.wp.data && document.querySelector( '.wp-block-woocommerce-checkout' ) ) {
		var sent = config.chosen;
		var busy = false;

		var report = function () {
			var store = window.wp.data.select( 'wc/store/payment' );
			var method = store && store.getActivePaymentMethod ? store.getActivePaymentMethod() : '';
			if ( busy || ! method || method === sent ) {
				return;
			}
			busy = true;
			var done = function () {
				busy = false;
				// The shopper may have switched again in the meantime.
				report();
			};
			sent = method;
			blocks.extensionCartUpdate( {
				namespace: 'campaignsmith-discount-campaigns-for-woocommerce',
				data: { payment_method: method }
			} ).then( done, done );
		};
		window.wp.data.subscribe( report, 'wc/store/payment' );
		report();
		return;
	}

	if ( window.jQuery ) {
		window.jQuery( function ( $ ) {
			var current = $( 'form.checkout input[name="payment_method"]:checked' ).val();
			$( 'form.checkout' ).on( 'change', 'input[name="payment_method"]', function () {
				var method = $( 'form.checkout input[name="payment_method"]:checked' ).val();
				if ( method !== current ) {
					current = method;
					$( document.body ).trigger( 'update_checkout' );
				}
			} );
		} );
	}
}() );
