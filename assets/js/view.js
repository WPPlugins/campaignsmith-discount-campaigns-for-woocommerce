/* Counts one view per product and browser session. */
( function () {
	'use strict';
	var config = window.campaignsmithView;
	if ( ! config || ! config.product ) {
		return;
	}
	var key = 'campaignsmith_' + config.product;
	try {
		if ( window.sessionStorage.getItem( key ) ) {
			return;
		}
		window.sessionStorage.setItem( key, '1' );
	} catch ( e ) {
		// Storage blocked: count anyway.
	}
	var data = new window.FormData();
	data.append( 'product', config.product );
	if ( ! window.navigator.sendBeacon || ! window.navigator.sendBeacon( config.url, data ) ) {
		window.fetch( config.url, { method: 'POST', body: data, credentials: 'same-origin', keepalive: true } );
	}
}() );
