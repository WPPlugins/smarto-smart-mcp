( function () {
	'use strict';

	var root = document.getElementById( 'smartmcp-onboarding-root' );
	var stateEl = document.getElementById( 'smartmcp-onboarding-state' );
	if ( ! root || ! stateEl ) {
		return;
	}

	var S = JSON.parse( stateEl.dataset.settings || '{}' );
	var t = S.i18n || {};
	var cfg = window.smartMcpAdmin || {};
	var API = ( cfg.restUrl || '' ).replace( /\/$/, '' );
	var POLL_MS = 3000;
	var POLL_LIMIT_MS = 10 * 60 * 1000;
	var current = 1;
	var first = true;
	var mode = 'app';
	var connected = false;
	var pollTimer = null;
	var pollStop = 0;

	function $( sel ) {
		return root.querySelector( sel );
	}
	function $$( sel ) {
		return Array.prototype.slice.call( root.querySelectorAll( sel ) );
	}
	function fmt( text, value ) {
		return String( text || '' ).replace( /%s|%d/, value );
	}

	function request( path, body ) {
		return fetch( API + path, {
			method: body ? 'POST' : 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '', 'Content-Type': 'application/json' },
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( res ) {
			return res.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! res.ok ) {
					throw new Error( data.message || ( 'HTTP ' + res.status ) );
				}
				return data;
			} );
		} );
	}

	function setStatus( text, isError ) {
		var node = $( '#smcp-onboarding-save-status' );
		node.textContent = text || '';
		node.classList.toggle( 'error', !! isError );
	}

	function select( cards, attr, value ) {
		cards.forEach( function ( card ) {
			var on = card.getAttribute( attr ) === value;
			card.classList.toggle( 'is-selected', on );
			card.setAttribute( 'aria-checked', on ? 'true' : 'false' );
		} );
	}

	function usesApp() {
		return 'chat' !== mode;
	}
	function usesChat() {
		return 'app' !== mode;
	}
	function sequence() {
		return usesApp() ? [ 1, 2, 3 ] : [ 1, 3 ];
	}

	// ---------- Navigation.
	function show( n ) {
		var seq = sequence();
		if ( seq.indexOf( n ) < 0 ) {
			n = seq[ seq.length - 1 ];
		}
		current = n;
		stopPolling();
		$$( '.smcp-onboarding-step' ).forEach( function ( step ) {
			var on = Number( step.dataset.step ) === current;
			step.hidden = ! on;
			step.classList.toggle( 'is-active', on );
		} );
		var pos = seq.indexOf( current );
		$$( '.smcp-onboarding-step-item' ).forEach( function ( item ) {
			var n2 = Number( item.dataset.stepItem );
			var inSeq = seq.indexOf( n2 ) >= 0;
			item.hidden = ! inSeq;
			item.classList.toggle( 'is-active', n2 === current );
			item.classList.toggle( 'is-done', inSeq && seq.indexOf( n2 ) < pos );
		} );
		$( '.smcp-onboarding-steps' ).style.setProperty( '--smcp-progress', seq.length > 1 ? ( pos / ( seq.length - 1 ) ).toFixed( 3 ) : '0' );
		$( '#smcp-onboarding-back' ).hidden = 0 === pos;
		$( '#smcp-onboarding-skip' ).hidden = 3 === current;
		setStatus( '' );
		if ( 3 === current ) {
			enterCheck();
		} else {
			$( '#smcp-onboarding-continue' ).textContent = t.continue;
		}
		if ( ! first ) {
			root.scrollIntoView( { block: 'start', behavior: 'smooth' } );
		}
		first = false;
	}

	function next() {
		var seq = sequence();
		show( seq[ Math.min( seq.length - 1, seq.indexOf( current ) + 1 ) ] );
	}
	function previous() {
		var seq = sequence();
		show( seq[ Math.max( 0, seq.indexOf( current ) - 1 ) ] );
	}

	function saveStep( n ) {
		if ( 1 === n && usesChat() ) {
			var key = $( '#smcp-onboarding-api-key' ).value.trim();
			var model = $( '#smcp-onboarding-model' ).value.trim();
			if ( ! key && ! S.has_keys[ S.provider ] && 'custom' !== S.provider ) {
				return Promise.reject( new Error( t.needKeyOrApp ) );
			}
			var body = { provider: S.provider };
			if ( model ) {
				body.default_model = model;
				body[ S.provider + '_model' ] = model;
			}
			if ( key ) {
				body.api_keys = {};
				body.api_keys[ S.provider ] = key;
			}
			if ( 'custom' === S.provider ) {
				body.custom_base_url = $( '#smcp-onboarding-custom-url' ).value.trim();
			}
			return request( '/settings', body ).then( function () {
				if ( key ) {
					S.has_keys[ S.provider ] = true;
					$( '#smcp-onboarding-api-key' ).value = '';
				}
				S.model = model || S.model;
			} );
		}
		return Promise.resolve();
	}

	function leave( skipped ) {
		var btn = $( '#smcp-onboarding-continue' );
		btn.disabled = true;
		setStatus( t.saving );
		request( '/settings/complete-onboarding', skipped ? { skipped: true } : {} ).then( function () {
			var chatOnly = ! skipped && ! usesApp();
			window.location.href = chatOnly ? S.urls.chat : S.urls.dashboard;
		} ).catch( function () {
			btn.disabled = false;
			setStatus( t.saveFailed, true );
		} );
	}

	$( '#smcp-onboarding-continue' ).addEventListener( 'click', function () {
		if ( 3 === current ) {
			leave( usesApp() && ! connected );
			return;
		}
		var btn = this;
		btn.disabled = true;
		setStatus( t.saving );
		saveStep( current ).then( function () {
			setStatus( '' );
			next();
		} ).catch( function ( err ) {
			setStatus( err && err.message === t.needKeyOrApp ? t.needKeyOrApp : t.saveFailed, true );
		} ).then( function () {
			btn.disabled = false;
		} );
	} );
	$( '#smcp-onboarding-back' ).addEventListener( 'click', previous );
	$( '#smcp-onboarding-skip' ).addEventListener( 'click', function () {
		leave( true );
	} );
	root.addEventListener( 'click', function ( event ) {
		var target = event.target.closest( '.smcp-onboarding-step-dot' );
		if ( target ) {
			var n = Number( target.dataset.goto );
			var seq = sequence();
			if ( seq.indexOf( n ) >= 0 && seq.indexOf( n ) < seq.indexOf( current ) ) {
				show( n );
			}
		}
	} );

	// ---------- Step 1: how you will use it, and the Chat AI.
	var modeCards = $$( '.smcp-choice-card[data-mode]' );
	var providerCards = $$( '.smcp-choice-card[data-provider]' );

	function updateMode() {
		select( modeCards, 'data-mode', mode );
		$( '#smcp-setup-chat-panel' ).hidden = ! usesChat();
		// Only the stepper and buttons change, so the page must not scroll.
		first = true;
		show( current );
	}
	modeCards.forEach( function ( card ) {
		card.addEventListener( 'click', function () {
			mode = card.dataset.mode;
			updateMode();
		} );
	} );

	function fillModels() {
		var list = $( '#smcp-onboarding-models' );
		list.innerHTML = '';
		( S.models[ S.provider ] || [] ).forEach( function ( m ) {
			var o = document.createElement( 'option' );
			o.value = m;
			list.appendChild( o );
		} );
	}

	function updateProvider() {
		select( providerCards, 'data-provider', S.provider );
		var name = S.names[ S.provider ] || S.provider;
		var help = $( '#smcp-onboarding-key-help' );
		help.innerHTML = '';
		if ( S.has_keys[ S.provider ] ) {
			help.textContent = t.keySaved;
		} else if ( S.key_urls[ S.provider ] ) {
			var a = document.createElement( 'a' );
			a.href = S.key_urls[ S.provider ];
			a.target = '_blank';
			a.rel = 'noopener noreferrer';
			a.textContent = fmt( t.getKey, name ) + ' ↗';
			help.appendChild( a );
		}
		$( '#smcp-onboarding-custom-url-field' ).hidden = 'custom' !== S.provider;
		$( '#smcp-onboarding-provider-status' ).textContent = '';
		Object.keys( S.has_keys ).forEach( function ( id ) {
			var badge = $( '[data-key-state="' + id + '"]' );
			if ( badge ) {
				badge.textContent = S.has_keys[ id ] ? t.hasKey : '';
			}
		} );
		fillModels();
	}

	providerCards.forEach( function ( card ) {
		card.addEventListener( 'click', function () {
			S.provider = card.dataset.provider;
			$( '#smcp-onboarding-model' ).value = '';
			updateProvider();
		} );
	} );

	$( '#smcp-onboarding-api-key' ).addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			$( '#smcp-onboarding-test' ).click();
		}
	} );

	$( '#smcp-onboarding-test' ).addEventListener( 'click', function () {
		var key = $( '#smcp-onboarding-api-key' ).value.trim();
		var status = $( '#smcp-onboarding-provider-status' );
		if ( ! key && ! S.has_keys[ S.provider ] && 'custom' !== S.provider ) {
			status.textContent = t.needKey;
			status.className = 'smcp-status error';
			return;
		}
		var body = { provider: S.provider };
		if ( key ) {
			body.api_key = key;
		}
		if ( 'custom' === S.provider ) {
			body.base_url = $( '#smcp-onboarding-custom-url' ).value.trim();
		}
		status.textContent = t.testing;
		status.className = 'smcp-status';
		request( '/settings/test-connection', body ).then( function ( res ) {
			if ( res.success ) {
				S.models[ S.provider ] = ( res.models || [] ).map( function ( m ) {
					return 'string' === typeof m ? m : ( m && m.id ) || '';
				} ).filter( Boolean );
				fillModels();
				status.textContent = fmt( t.connected, S.models[ S.provider ].length );
				status.className = 'smcp-status success';
			} else {
				status.textContent = res.message || '';
				status.className = 'smcp-status error';
			}
		} ).catch( function ( err ) {
			status.textContent = err.message;
			status.className = 'smcp-status error';
		} );
	} );

	// ---------- Step 2: apps.
	var toggleApps = $( '#smcp-setup-toggle-apps' );
	toggleApps.addEventListener( 'click', function () {
		var open = 'true' !== toggleApps.getAttribute( 'aria-expanded' );
		toggleApps.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		toggleApps.textContent = open ? t.showFewer : t.showAll;
		$$( '.smcp-ob-appcard.is-extra' ).forEach( function ( card ) {
			card.hidden = ! open;
		} );
	} );

	// ---------- Step 3: check it works.
	function stopPolling() {
		if ( pollTimer ) {
			window.clearTimeout( pollTimer );
			pollTimer = null;
		}
	}

	function setWait( title, note, state ) {
		$( '#smcp-setup-wait-title' ).textContent = title;
		$( '#smcp-setup-wait-note' ).textContent = note || '';
		var pulse = $( '#smcp-setup-pulse' );
		pulse.className = 'smcp-ob-pulse' + ( state ? ' is-' + state : '' );
	}

	function updateFinishButton() {
		var btn = $( '#smcp-onboarding-continue' );
		if ( ! usesApp() ) {
			btn.textContent = t.toChat;
		} else {
			btn.textContent = connected ? t.toDashboard : t.finishLater;
		}
	}

	function enterCheck() {
		var wait = $( '#smcp-setup-wait' );
		var tryBox = $( '#smcp-setup-try' );
		$$( '.smcp-ob-chat-link' ).forEach( function ( link ) {
			link.hidden = ! usesChat();
		} );
		if ( ! usesApp() ) {
			wait.hidden = true;
			tryBox.hidden = false;
			updateFinishButton();
			return;
		}
		wait.hidden = false;
		tryBox.hidden = ! connected;
		updateFinishButton();
		if ( connected ) {
			return;
		}
		startPolling();
	}

	function startPolling() {
		stopPolling();
		$( '#smcp-setup-recheck' ).hidden = true;
		setWait( t.waiting, t.waitingHint, 'waiting' );
		pollStop = Date.now() + POLL_LIMIT_MS;
		poll();
	}

	function poll() {
		var glue = API.indexOf( '?' ) >= 0 ? '&' : '?';
		request( '/setup/first-call' + glue + 'since=' + encodeURIComponent( S.started ) ).then( function ( res ) {
			if ( 3 !== current ) {
				return;
			}
			if ( res && res.connected ) {
				connected = true;
				setWait( fmt( t.appConnected, res.app || t.anApp ), t.connectedNote, 'done' );
				$( '#smcp-setup-try' ).hidden = false;
				updateFinishButton();
				return;
			}
			schedule();
		} ).catch( function () {
			if ( 3 === current ) {
				schedule();
			}
		} );
	}

	function schedule() {
		if ( Date.now() > pollStop ) {
			setWait( t.waiting, t.timedOut, '' );
			$( '#smcp-setup-recheck' ).hidden = false;
			return;
		}
		pollTimer = window.setTimeout( poll, POLL_MS );
	}

	$( '#smcp-setup-recheck' ).addEventListener( 'click', startPolling );

	root.addEventListener( 'click', function ( event ) {
		var btn = event.target.closest( '.smcp-ob-copy' );
		if ( ! btn ) {
			return;
		}
		var text = btn.dataset.copy || '';
		function done() {
			var label = btn.textContent;
			btn.textContent = t.copied;
			window.setTimeout( function () {
				btn.textContent = t.copy || label;
			}, 1500 );
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( done );
			return;
		}
		var area = document.createElement( 'textarea' );
		area.value = text;
		document.body.appendChild( area );
		area.select();
		try {
			document.execCommand( 'copy' );
			done();
		} catch ( e ) {}
		document.body.removeChild( area );
	} );

	// ---------- Start.
	$( '#smcp-onboarding-model' ).value = S.model || '';
	$( '#smcp-onboarding-custom-url' ).value = S.custom_base_url || '';
	updateProvider();
	updateMode();
} )();
