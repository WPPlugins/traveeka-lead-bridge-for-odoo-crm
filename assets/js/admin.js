/**
 * Traveeka Lead Bridge for Odoo CRM – admin screens.
 */
( function () {
	'use strict';

	var cfg = window.leadBridgeOdooAdmin || {};

	document.addEventListener( 'DOMContentLoaded', function () {
		var button = document.getElementById( 'lbo-test-connection' );
		var result = document.getElementById( 'lbo-test-result' );
		var spinner = document.getElementById( 'lbo-test-spinner' );

		if ( button && result ) {
			button.addEventListener( 'click', function () {
				var body = new URLSearchParams();
				body.append( 'action', cfg.action );
				body.append( 'nonce', cfg.nonce );

				button.disabled = true;
				spinner && spinner.classList.add( 'is-active' );
				result.className = '';
				result.textContent = cfg.i18n.testing;

				fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( response ) {
						return response.json();
					} )
					.then( function ( json ) {
						var ok = json && json.success;
						result.className = 'notice inline ' + ( ok ? 'notice-success' : 'notice-error' );
						result.innerHTML = '';
						var p = document.createElement( 'p' );
						p.textContent = ( json && json.data && json.data.message ) || cfg.i18n.failed;
						result.appendChild( p );
					} )
					.catch( function () {
						result.className = 'notice inline notice-error';
						result.textContent = cfg.i18n.failed;
					} )
					.finally( function () {
						button.disabled = false;
						spinner && spinner.classList.remove( 'is-active' );
					} );
			} );
		}

		document.querySelectorAll( '.lbo-wrap a.submitdelete' ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				if ( ! window.confirm( cfg.i18n.confirm ) ) {
					event.preventDefault();
				}
			} );
		} );
	} );
}() );
