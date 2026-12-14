/**
 * Traveeka Lead Bridge for Odoo CRM – first-touch attribution capture.
 *
 * Stores utm_* / gclid from the landing URL in a first-party cookie the first
 * time they are seen, so the original source survives later page views.
 */
( function () {
	'use strict';

	var cfg = window.leadBridgeOdoo || {};
	var name = cfg.cookie || 'lbo_attribution';
	var keys = [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid' ];

	if ( document.cookie.split( '; ' ).some( function ( c ) {
		return c.indexOf( name + '=' ) === 0;
	} ) ) {
		return; // First touch already recorded.
	}

	var params;
	try {
		params = new URLSearchParams( window.location.search );
	} catch ( e ) {
		return;
	}

	var data = {};
	var found = false;
	keys.forEach( function ( key ) {
		var value = params.get( key );
		if ( value ) {
			data[ key ] = value.slice( 0, 150 );
			found = true;
		}
	} );

	if ( ! found ) {
		return;
	}

	data.landing_page = ( window.location.origin + window.location.pathname ).slice( 0, 500 );
	if ( document.referrer ) {
		try {
			var ref = new URL( document.referrer );
			if ( ref.host !== window.location.host ) {
				data.referrer = ( ref.origin + ref.pathname ).slice( 0, 500 );
			}
		} catch ( e ) {}
	}

	var maxAge = ( parseInt( cfg.days, 10 ) || 90 ) * 86400;
	document.cookie = name + '=' + encodeURIComponent( JSON.stringify( data ) ) +
		'; Max-Age=' + maxAge + '; Path=/; SameSite=Lax' + ( cfg.secure ? '; Secure' : '' );
}() );
