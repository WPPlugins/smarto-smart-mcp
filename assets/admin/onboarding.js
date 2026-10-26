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
	var TOTAL = 5;
	var current = 1;
	var first = true;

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

	// ---------- Navigation.
	function show( n ) {
		current = Math.max( 1, Math.min( TOTAL, n ) );
		$$( '.smcp-onboarding-step' ).forEach( function ( step ) {
			var on = Number( step.dataset.step ) === current;
			step.hidden = ! on;
			step.classList.toggle( 'is-active', on );
		} );
		$$( '.smcp-onboarding-step-item' ).forEach( function ( item ) {
			var n2 = Number( item.dataset.stepItem );
			item.classList.toggle( 'is-active', n2 === current );
			item.classList.toggle( 'is-done', n2 < current );
		} );
		$( '.smcp-onboarding-steps' ).style.setProperty( '--smcp-progress', ( ( current - 1 ) / ( TOTAL - 1 ) ).toFixed( 3 ) );
		$( '#smcp-onboarding-back' ).hidden = 1 === current;
		$( '#smcp-onboarding-skip' ).hidden = 2 !== current;
		var next = $( '#smcp-onboarding-continue' );
		next.hidden = false;
		next.textContent = TOTAL === current ? t.finish : t.continue;
		if ( TOTAL === current ) {
			renderSummary();
		}
		setStatus( '' );
		if ( ! first ) {
			root.scrollIntoView( { block: 'start', behavior: 'smooth' } );
		}
		first = false;
	}

	function saveStep( n ) {
		if ( 2 === n ) {
			var key = $( '#smcp-onboarding-api-key' ).value.trim();
			var model = $( '#smcp-onboarding-model' ).value.trim();
			if ( ! key && ! S.has_keys[ S.provider ] && 'custom' !== S.provider ) {
				return Promise.reject( new Error( t.needKeyOrSkip ) );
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
		if ( 3 === n ) {
			return request( '/settings', { permission_policy: S.permission_policy, allow_critical: S.allow_critical ? 1 : 0 } );
		}
		if ( 4 === n ) {
			return request( '/settings', { mcp_enabled: S.allow_external ? 1 : 0, allow_external_mcp: S.allow_external ? 1 : 0 } );
		}
		return Promise.resolve();
	}

	$( '#smcp-onboarding-continue' ).addEventListener( 'click', function () {
		var btn = this;
		if ( TOTAL === current ) {
			btn.disabled = true;
			request( '/settings/complete-onboarding', {} ).then( function () {
				$( '#smcp-onboarding-summary' ).hidden = true;
				$( '#smcp-onboarding-success' ).classList.remove( 'hidden' );
				btn.hidden = true;
				$( '#smcp-onboarding-back' ).hidden = true;
			} ).catch( function () {
				setStatus( t.saveFailed, true );
			} ).then( function () {
				btn.disabled = false;
			} );
			return;
		}
		btn.disabled = true;
		setStatus( t.saving );
		goTo( current + 1 ).then( function () {
			btn.disabled = false;
		} );
	} );

	// Save the current step before moving forward, so nothing typed is lost.
	function goTo( n ) {
		if ( n <= current ) {
			show( n );
			return Promise.resolve();
		}
		setStatus( t.saving );
		return saveStep( current ).then( function () {
			show( n );
		} ).catch( function ( err ) {
			setStatus( err && err.message === t.needKeyOrSkip ? t.needKeyOrSkip : t.saveFailed, true );
		} );
	}
	$( '#smcp-onboarding-back' ).addEventListener( 'click', function () {
		show( current - 1 );
	} );
	$( '#smcp-onboarding-skip' ).addEventListener( 'click', function () {
		show( current + 1 );
	} );
	root.addEventListener( 'click', function ( event ) {
		var target = event.target.closest( '[data-goto]' );
		if ( target ) {
			goTo( Number( target.dataset.goto ) );
		}
	} );

	// ---------- AI step.
	var providerCards = $$( '.smcp-choice-card[data-provider]' );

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

	// ---------- Permissions step.
	var policyCards = $$( '.smcp-choice-card[data-policy]' );
	policyCards.forEach( function ( card ) {
		card.addEventListener( 'click', function () {
			S.permission_policy = card.dataset.policy;
			select( policyCards, 'data-policy', S.permission_policy );
		} );
	} );
	var critical = $( '#smcp-onboarding-allow-critical' );
	critical.addEventListener( 'change', function () {
		S.allow_critical = critical.checked ? 1 : 0;
	} );

	// ---------- Apps step.
	var external = $( '#smcp-onboarding-external' );
	external.addEventListener( 'change', function () {
		S.allow_external = external.checked ? 1 : 0;
	} );

	// ---------- Summary.
	function renderSummary() {
		var list = $( '#smcp-onboarding-summary' );
		list.innerHTML = '';
		var name = S.names[ S.provider ] || S.provider;
		var ai = S.has_keys[ S.provider ] || 'custom' === S.provider ? name + ( S.model ? ', ' + S.model : '' ) : t.notSet;
		var rows = [
			[ t.aiChat, ai, 2 ],
			[ t.policy, ( t.policyNames || {} )[ S.permission_policy ] || S.permission_policy, 3 ]
		];
		if ( S.has_critical ) {
			rows.push( [ t.critical, S.allow_critical ? t.yes : t.no, 3 ] );
		}
		rows.push( [ t.clients, S.allow_external ? t.yes : t.no, 4 ] );
		rows.forEach( function ( row ) {
			var li = document.createElement( 'li' );
			li.className = 'smcp-onboarding-summary-row';
			var label = document.createElement( 'span' );
			label.className = 'smcp-onboarding-summary-label';
			label.textContent = row[ 0 ];
			var value = document.createElement( 'span' );
			value.className = 'smcp-onboarding-summary-value';
			value.textContent = row[ 1 ];
			var change = document.createElement( 'button' );
			change.type = 'button';
			change.className = 'button-link smcp-onboarding-summary-change';
			change.dataset.goto = row[ 2 ];
			change.textContent = t.change;
			li.appendChild( label );
			li.appendChild( value );
			li.appendChild( change );
			list.appendChild( li );
		} );
	}

	// ---------- Start.
	$( '#smcp-onboarding-model' ).value = S.model || '';
	$( '#smcp-onboarding-custom-url' ).value = S.custom_base_url || '';
	if ( ! ( S.permission_policy in ( t.policyNames || {} ) ) ) {
		S.permission_policy = 'full_control';
	}
	select( policyCards, 'data-policy', S.permission_policy );
	critical.checked = !! S.allow_critical;
	$( '.smcp-toggle-group' ).hidden = ! S.has_critical;
	external.checked = !! S.allow_external;
	updateProvider();
	show( 1 );
} )();
