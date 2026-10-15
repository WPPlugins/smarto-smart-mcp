/* global smartMcpAdmin */
(function () {
	'use strict';

	var stateEl = document.getElementById( 'smartmcp-settings-state' );
	if ( ! stateEl ) { return; }

	var state = JSON.parse( stateEl.dataset.settings || '{}' );
	var i18n = window.smartMcpAdmin ? window.smartMcpAdmin.i18n : {};
	var statusEl = document.getElementById( 'smcp-save-status' );

	function setStatus( text, cls ) {
		if ( ! statusEl ) { return; }
		statusEl.textContent = text || '';
		statusEl.className = 'smcp-save-status ' + ( cls || '' );
	}

	function el( id ) {
		return document.getElementById( id );
	}

	// Hydrate form from state.
	function hydrate() {
		el( 'smcp-permission-policy' ).value = state.permission_policy || 'standard';
		el( 'smcp-allow-critical' ).checked = !! state.allow_critical;
	}

	function refreshStatus() {
		// MCP key/oauth status is shown on the Connect page, not here.
	}

	function collect() {
		return {
			permission_policy: el( 'smcp-permission-policy' ).value,
			allow_critical: el( 'smcp-allow-critical' ).checked ? 1 : 0
		};
	}

	function api( path, options ) {
		options = options || {};
		options.headers = options.headers || {};
		options.headers[ 'X-WP-Nonce' ] = window.smartMcpAdmin.nonce;
		if ( options.body && typeof options.body !== 'string' ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( options.body );
		}
		return fetch( window.smartMcpAdmin.restUrl + path, options ).then( function ( r ) {
			return r.json().catch( function () { return {}; } ).then( function ( data ) {
				if ( ! r.ok ) { throw new Error( data.message || ( 'HTTP ' + r.status ) ); }
				return data;
			} );
		} );
	}

	el( 'smcp-save' ).addEventListener( 'click', function () {
		setStatus( i18n.saving || '', '' );
		api( 'settings', { method: 'POST', body: collect() } ).then( function ( res ) {
			setStatus( i18n.saved || '', 'success' );
		} ).catch( function ( err ) {
			setStatus( err.message || ( i18n.saveFailed || '' ), 'error' );
		} );
	} );

	hydrate();
})();
