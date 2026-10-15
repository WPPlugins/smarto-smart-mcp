/* global smartMcpAdmin */
( function () {
	'use strict';

	var page = document.getElementById( 'smartmcp-telegram-page' );
	if ( ! page ) {
		return;
	}

	// Replace the saved bot token.
	var replace = page.querySelector( '[data-tg-replace]' );
	if ( replace ) {
		replace.addEventListener( 'click', function () {
			var fresh = page.querySelector( '.smcp-tg-token-new' );
			fresh.hidden = false;
			replace.closest( '.smcp-tg-token-saved' ).hidden = true;
			fresh.querySelector( 'input' ).focus();
		} );
	}

	// Model suggestions follow the chosen provider (cached lists only).
	var provider = document.getElementById( 'telegram_provider' );
	var list = document.getElementById( 'smcp-tg-models' );
	if ( provider && list ) {
		var models = JSON.parse( provider.dataset.models || '{}' );
		var fill = function () {
			var id = provider.value || provider.dataset.global;
			list.innerHTML = '';
			( models[ id ] || [] ).forEach( function ( m ) {
				var o = document.createElement( 'option' );
				o.value = m;
				list.appendChild( o );
			} );
		};
		provider.addEventListener( 'change', fill );
		fill();
	}

	// Waiting for the first message to the bot: check every few seconds.
	if ( page.querySelector( '[data-tg-poll]' ) && window.smartMcpAdmin ) {
		var tries = 0;
		var poll = function () {
			tries++;
			fetch( window.smartMcpAdmin.restUrl + 'telegram/pending', {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': window.smartMcpAdmin.nonce }
			} ).then( function ( r ) {
				return r.json();
			} ).then( function ( data ) {
				if ( data && data.pending ) {
					window.location.reload();
				} else if ( tries < 150 ) {
					window.setTimeout( poll, 4000 );
				}
			} ).catch( function () {
				if ( tries < 150 ) {
					window.setTimeout( poll, 8000 );
				}
			} );
		};
		window.setTimeout( poll, 4000 );
	}
} )();
