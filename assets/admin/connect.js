/* global smartMcpAdmin */
/**
 * Connect page: pick an app, set it up with the method that suits it, then
 * watch for the app's first request. Extensions add auth modes through
 * window.smartMcpConnect.registerAuthMode().
 */
(function () {
	'use strict';

	var stateEl = document.getElementById( 'smartmcp-connect-state' );
	if ( ! stateEl ) { return; }

	var state = JSON.parse( stateEl.dataset.state || '{}' );
	var apps = JSON.parse( stateEl.dataset.apps || '[]' );
	var T = JSON.parse( stateEl.dataset.text || '{}' );
	var endpoint = stateEl.dataset.endpoint || '';
	var configsEl = document.getElementById( 'smartmcp-connect-configs' );
	var configs = configsEl ? JSON.parse( configsEl.dataset.configs || '{}' ) : {};

	var CHECK_SECONDS = 300;
	var POLL_MS = 3000;

	var app = null;
	var method = '';
	var authModes = {};
	var keyNames = {};
	var lastKeys = [];
	var lastOauth = [];
	var check = { timer: 0, since: 0, started: 0 };

	// --- Helpers ---

	function el( id ) { return document.getElementById( id ); }

	function esc( s ) {
		return String( s === undefined || s === null ? '' : s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	// sprintf for %s, %d and numbered %1$s placeholders.
	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?[sd]/g, function ( m, n ) {
			var v = n ? args[ parseInt( n, 10 ) - 1 ] : args[ i++ ];
			return v === undefined ? '' : String( v );
		} );
	}

	function ssGet( k ) { try { return window.sessionStorage.getItem( k ) || ''; } catch ( e ) { return ''; } }
	function ssSet( k, v ) { try { window.sessionStorage.setItem( k, v ); } catch ( e ) { /* private mode */ } }
	function ssDel( k ) { try { window.sessionStorage.removeItem( k ); } catch ( e ) { /* private mode */ } }
	function lsGet( k ) { try { return window.localStorage.getItem( k ) || ''; } catch ( e ) { return ''; } }
	function lsSet( k, v ) { try { window.localStorage.setItem( k, v ); } catch ( e ) { /* private mode */ } }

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

	function setStatus( id, text, cls ) {
		var s = el( id );
		if ( ! s ) { return; }
		s.textContent = text || '';
		s.className = 'smcp-status ' + ( cls || '' );
	}

	function showBox( id, show ) {
		var b = el( id );
		if ( b ) { b.classList.toggle( 'hidden', ! show ); }
	}

	function fillValue( id, value ) {
		var node = el( id );
		if ( ! node ) { return; }
		node.textContent = value;
		node.dataset.copyValue = value;
	}

	function ago( time ) {
		var secs = Math.max( 0, Math.floor( Date.now() / 1000 ) - time );
		if ( secs < 60 ) { return T.justNow; }
		if ( secs < 3600 ) { return fmt( T.minutesAgo, Math.floor( secs / 60 ) ); }
		if ( secs < 86400 ) { return fmt( T.hoursAgo, Math.floor( secs / 3600 ) ); }
		return new Date( time * 1000 ).toLocaleDateString();
	}

	function appById( id ) {
		for ( var i = 0; i < apps.length; i++ ) {
			if ( apps[ i ].id === id ) { return apps[ i ]; }
		}
		return null;
	}

	var copySeq = 0;
	// opts: label (shown in the bar), button (button text), primary (main action).
	function codeBlock( html, plain, opts ) {
		opts = opts || {};
		copySeq += 1;
		var id = 'smcp-cx-code-' + copySeq;
		return '<div class="smcp-cx-code' + ( opts.primary ? ' is-primary' : '' ) + '">' +
			'<div class="smcp-cx-code-bar"><span class="smcp-cx-code-label">' + esc( opts.label || '' ) + '</span>' +
			'<button type="button" class="smcp-cx-copy smartmcp-copy-btn" data-copy-target="' + id + '"><svg class="smcp-cx-copy-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><rect x="9" y="9" width="11" height="11" rx="2" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><svg class="smcp-cx-copied-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="smartmcp-copy-label">' + esc( opts.button || T.copy ) + '</span></button></div>' +
			'<pre id="' + id + '"' + ( plain !== undefined ? ' data-copy-value="' + esc( plain ) + '"' : '' ) + '>' + html + '</pre></div>';
	}

	// --- Credentials ---

	// The plain key lives in memory only, per app, with its id: the site keeps a
	// hash, so the key can be shown only while this page stays open.
	var shownKeys = {};

	// Keys kept in the tab by earlier versions must not come back after a reload.
	( function forgetStoredKeys() {
		try {
			for ( var i = window.sessionStorage.length - 1; i >= 0; i-- ) {
				var name = window.sessionStorage.key( i );
				if ( name && 0 === name.indexOf( 'smartmcp:connect:key' ) ) {
					window.sessionStorage.removeItem( name );
				}
			}
		} catch ( e ) { /* private mode */ }
	}() );

	function liveKey() {
		return app && shownKeys[ app.id ] ? shownKeys[ app.id ].key : '';
	}

	function liveKeyId() {
		return app && shownKeys[ app.id ] ? shownKeys[ app.id ].id : '';
	}

	// Keys in the list that belong to an app, newest first.
	function keysFor( appId ) {
		return lastKeys.filter( function ( k ) { return k.app === appId; } ).sort( function ( a, b ) { return b.created - a.created; } );
	}

	// "Codex app", then "Codex app 2" and so on, so keys stay easy to tell apart.
	function defaultKeyName() {
		var names = lastKeys.map( function ( k ) { return k.name; } );
		if ( names.indexOf( app.label ) === -1 ) { return app.label; }
		var n = 2;
		while ( names.indexOf( app.label + ' ' + n ) !== -1 ) { n++; }
		return app.label + ' ' + n;
	}

	// Drop shown keys that were removed, then redraw the open app's setup.
	function syncShownKeys( keys ) {
		Object.keys( shownKeys ).forEach( function ( appId ) {
			var id = shownKeys[ appId ].id;
			if ( ! ( keys || [] ).some( function ( k ) { return k.id === id; } ) ) {
				delete shownKeys[ appId ];
				if ( app && app.id === appId && check.timer ) { stopCheck(); renderCheckIdle(); }
			}
		} );
		if ( app && 'key' === method ) {
			renderCredential();
			renderGuide();
		}
	}

	function header() {
		var mode = authModes[ method ];
		if ( mode ) {
			var v = mode.value ? mode.value() : '';
			return v ? { text: v, ok: true } : { text: mode.placeholder || 'YOUR_CREDENTIAL', ok: false };
		}
		var key = liveKey();
		return key ? { text: key, ok: true } : { text: 'YOUR_SMART_MCP_KEY', ok: false };
	}

	// Fill the credential slot; placeholders are highlighted.
	function fill( code ) {
		var mode = authModes[ method ];
		var slot = mode ? mode.slot : '__SMARTMCP_KEY__';
		var h = header();
		var plain = String( code ).split( slot ).join( h.text );
		var html = esc( plain );
		if ( ! h.ok ) {
			html = html.split( esc( h.text ) ).join( '<span class="smartmcp-placeholder">' + esc( h.text ) + '</span>' );
		}
		return { html: html, plain: plain, ok: h.ok };
	}

	// --- Readiness ---

	function loadChecks() {
		var box = el( 'smcp-cx-ready' );
		api( 'connect/checks' ).then( function ( res ) {
			state.oauth_enabled = res.oauth ? 1 : 0;
			var bad = res.checks.filter( function ( c ) { return 'ok' !== c.status && 'info' !== c.status; } );
			var html = '<p class="smcp-cx-ready-title ' + ( bad.length ? 'is-warn' : 'is-ok' ) + '">' + esc( bad.length ? T.readySome : T.readyAll ) + '</p><ul class="smcp-cx-checks">';
			res.checks.forEach( function ( c ) {
				html += '<li class="is-' + esc( c.status ) + '"><span class="smcp-cx-dot" aria-hidden="true"></span><span><strong>' + esc( c.label ) + '</strong> ' + esc( c.text ) + '</span>';
				if ( c.link ) {
					html += ' <a class="smcp-btn smcp-btn-secondary smcp-cx-link" href="' + esc( c.link ) + '">' + esc( T.openSettings ) + '</a>';
				}
				if ( c.fix ) {
					html += ' <button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-fix" data-fix="' + esc( c.fix ) + '">' + esc( 'actor' === c.fix ? T.fixActor : T.fix ) + '</button>';
				}
				html += '</li>';
			} );
			box.innerHTML = html + '</ul>' + reachHtml();
			box.classList.toggle( 'is-collapsed', ! bad.length );
		} ).catch( function ( err ) {
			box.innerHTML = '<p class="smcp-cx-error">' + esc( fmt( T.error, err.message ) ) + '</p>';
		} );
	}

	// --- Tabs ---

	// Sections are real links (?view=). Every section is already on the page, so
	// switching is instant; the address follows so Back and bookmarks work.
	function showTab( id, remember ) {
		var tab = el( 'smcp-cx-tab-' + id );
		if ( ! tab ) { return; }
		if ( tab.classList.contains( 'is-active' ) ) { remember = false; }
		document.querySelectorAll( '.smcp-cx-navlink' ).forEach( function ( t ) {
			var on = t === tab;
			t.classList.toggle( 'is-active', on );
			if ( on ) {
				t.setAttribute( 'aria-current', 'page' );
			} else {
				t.removeAttribute( 'aria-current' );
			}
			el( t.getAttribute( 'aria-controls' ) ).hidden = ! on;
		} );
		if ( remember ) {
			var params = new URLSearchParams( window.location.search );
			params.set( 'view', id );
			try { window.history.pushState( { view: id }, '', window.location.pathname + '?' + params.toString() ); } catch ( e ) { /* ignore */ }
		}
	}

	// Open the section that holds an element (links, redirects after saving).
	function showTabFor( target ) {
		var panel = target && target.closest ? target.closest( '.smcp-cx-panel' ) : null;
		if ( panel ) { showTab( panel.id.replace( 'smcp-cx-panel-', '' ), false ); }
	}

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '.smcp-cx-navlink, .smcp-cx-go-view' );
		// Let Ctrl/Cmd/middle click open the section in a new tab.
		if ( ! link || e.defaultPrevented || 0 !== e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey ) { return; }
		e.preventDefault();
		showTab( link.getAttribute( 'data-view' ), true );
		if ( link.classList.contains( 'smcp-cx-go-view' ) ) {
			el( 'smcp-cx-tab-' + link.getAttribute( 'data-view' ) ).focus();
		}
	} );

	// Remember the section the page opened on, so Back can return to it.
	var firstTab = document.querySelector( '.smcp-cx-navlink.is-active' );
	var firstView = firstTab ? firstTab.getAttribute( 'data-view' ) : '';
	try { window.history.replaceState( { view: firstView }, '' ); } catch ( e ) { /* ignore */ }

	window.addEventListener( 'popstate', function ( e ) {
		var view = ( e.state && e.state.view ) || new URLSearchParams( window.location.search ).get( 'view' ) || firstView;
		if ( view ) { showTab( view, false ); }
	} );

	( function initTabs() {
		var hashTarget = window.location.hash ? document.getElementById( window.location.hash.slice( 1 ) ) : null;
		if ( hashTarget && hashTarget.closest( '.smcp-cx-panel' ) ) {
			showTabFor( hashTarget );
			hashTarget.scrollIntoView();
		}
	}() );

	window.smartMcpShowTab = showTab;

	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '.smcp-cx-open-apps' ) ) {
			showTab( 'apps', true );
			el( 'smcp-cx-tab-apps' ).focus();
		}
	} );

	// "Test from the internet": wpsmarto.com sends the requests an AI app sends.
	function reachHtml() {
		return '<div class="smcp-cx-reach"><button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-reach-btn">' + esc( T.reachTest ) + '</button>' +
			'<p class="smcp-cx-muted">' + esc( T.reachHelp ) + '</p><div class="smcp-cx-reach-result" aria-live="polite"></div></div>';
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.smcp-cx-reach-btn' );
		if ( ! btn ) { return; }
		var out = btn.parentNode.querySelector( '.smcp-cx-reach-result' );
		btn.disabled = true;
		out.innerHTML = '<p class="smcp-cx-waiting"><span class="smcp-cx-spinner" aria-hidden="true"></span>' + esc( T.reachTesting ) + '</p>';
		api( 'connect/reach-test', { method: 'POST', body: {} } ).then( function ( res ) {
			out.innerHTML = '<p class="smcp-cx-note is-' + esc( res.status || 'warn' ) + '">' + esc( res.text || '' ) +
				( res.docs ? ' <a href="' + esc( res.docs ) + '" target="_blank" rel="noopener">' + esc( T.reachDocs ) + '</a>' : '' ) + '</p>';
		} ).catch( function ( err ) {
			out.innerHTML = '<p class="smcp-cx-note is-warn">' + esc( fmt( T.error, err.message ) ) + '</p>';
		} ).then( function () { btn.disabled = false; } );
	} );

	document.addEventListener( 'click', function ( e ) {
		var fix = e.target.closest( '.smcp-cx-fix' );
		if ( ! fix ) { return; }
		if ( 'actor' === fix.dataset.fix ) {
			var actor = el( 'smcp-actor' );
			if ( actor ) { showTabFor( actor ); actor.scrollIntoView( { behavior: 'smooth' } ); }
			return;
		}
		fix.disabled = true;
		api( 'connect/fix', { method: 'POST', body: { id: fix.dataset.fix } } ).then( function () {
			syncToggle( fix.dataset.fix, true );
			loadChecks();
		} ).catch( function () { fix.disabled = false; } );
	} );

	function syncToggle( id, on ) {
		var map = { mcp: 'smcp-connect-mcp-enabled', external: 'smcp-connect-external', oauth: 'smcp-connect-oauth' };
		var box = el( map[ id ] );
		if ( box ) { box.checked = on; }
		if ( 'oauth' === id ) { state.oauth_enabled = on ? 1 : 0; }
		if ( 'mcp' === id ) { state.mcp_enabled = on ? 1 : 0; renderPower(); }
		if ( 'external' === id ) { state.allow_external = on ? 1 : 0; }
	}

	// --- Step 1: app ---

	function selectApp( id, quiet ) {
		var next = appById( id );
		if ( ! next ) { return; }
		app = next;
		lsSet( 'smartmcpSelectedClient', id );
		method = next.recommend;

		document.querySelectorAll( '.smartmcp-client-tab' ).forEach( function ( b ) {
			var on = b.dataset.client === id;
			b.classList.toggle( 'active', on );
			b.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
		} );

		var step = el( 'smcp-cx-step-app' );
		step.classList.add( 'is-done' );
		step.querySelector( '.smcp-cx-summary' ).hidden = false;
		step.querySelector( '.smcp-cx-summary' ).textContent = next.label;
		step.querySelector( '.smcp-cx-change' ).hidden = false;

		[ 'smcp-cx-step-setup', 'smcp-cx-step-check' ].forEach( function ( s ) { el( s ).classList.remove( 'is-locked' ); } );
		stopCheck();
		renderSetup();
		renderCheckIdle();
		if ( ! quiet ) {
			showTab( 'connect', true );
			el( 'smcp-cx-step-setup' ).scrollIntoView( { behavior: 'smooth', block: 'start' } );
		}
	}

	document.querySelectorAll( '.smartmcp-client-tab' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () { selectApp( b.dataset.client ); } );
	} );

	var change = document.querySelector( '#smcp-cx-step-app .smcp-cx-change' );
	if ( change ) {
		change.addEventListener( 'click', function () {
			var step = el( 'smcp-cx-step-app' );
			step.classList.remove( 'is-done' );
			step.querySelector( '.smcp-cx-summary' ).hidden = true;
			change.hidden = true;
		} );
	}

	var search = el( 'smcp-cx-search' );
	if ( search ) {
		search.addEventListener( 'input', function () {
			var q = search.value.trim().toLowerCase();
			document.querySelectorAll( '#smcp-cx-more .smcp-cx-app' ).forEach( function ( b ) {
				b.hidden = q && b.dataset.search.indexOf( q ) === -1;
			} );
		} );
	}

	// --- Step 2: method, credential, guide ---

	function methodInfo( m ) {
		if ( 'key' === m ) { return { title: T.methodKey, desc: T.methodKeyDesc }; }
		if ( 'oauth' === m ) { return { title: T.methodOauth, desc: T.methodOauthDesc }; }
		var card = document.querySelector( '#smcp-cx-ext-legacy .smartmcp-method-card[data-method="' + m + '"]' );
		var title = card && card.querySelector( '.smcp-auth-title' );
		var desc = card && card.querySelector( '.smcp-auth-desc' );
		return { title: title ? title.textContent.trim() : m, desc: desc ? desc.textContent.trim() : '' };
	}

	function renderSetup() {
		var setup = el( 'smcp-cx-step-setup' );
		var wait = setup.querySelector( '.smcp-cx-wait' );
		if ( wait ) { wait.hidden = true; }
		var label = setup.querySelector( '.smcp-cx-step-label' );
		if ( ! label.dataset.title ) { label.dataset.title = label.textContent; }
		label.textContent = label.dataset.title + ': ' + app.label;
		renderMethod();
		renderCredential();
		renderGuide();
	}

	function renderMethod() {
		var box = el( 'smcp-cx-method' );
		var info = methodInfo( method );
		var recommended = method === app.recommend;
		var html = '<div class="smcp-cx-method-current">';
		html += '<p class="smcp-cx-method-title">' + esc( info.title ) + ( recommended ? ' <span class="smcp-rec-tag">' + esc( T.recommended ) + '</span>' : '' ) + '</p>';
		if ( recommended && ( 'key' === method || 'oauth' === method ) ) {
			html += '<p class="smcp-cx-muted">' + esc( 'oauth' === method ? T.whyOauth : T.whyKey ) + '</p>';
		} else if ( info.desc ) {
			html += '<p class="smcp-cx-muted">' + esc( info.desc ) + '</p>';
		}
		html += '</div>';

		var others = app.modes.filter( function ( m ) { return m !== method; } );
		if ( others.length ) {
			html += '<details class="smcp-cx-others"><summary>' + esc( T.otherWays ) + '</summary><div class="smcp-cx-other-list">';
			others.forEach( function ( m ) {
				var o = methodInfo( m );
				html += '<button type="button" class="smcp-cx-other" data-method="' + esc( m ) + '"><strong>' + esc( o.title ) + ( m === app.recommend ? ' <span class="smcp-rec-tag">' + esc( T.recommended ) + '</span>' : '' ) + '</strong><span>' + esc( o.desc ) + '</span></button>';
			} );
			html += '</div></details>';
		}
		box.innerHTML = html;
		box.querySelectorAll( '.smcp-cx-other' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				method = b.dataset.method;
				stopCheck();
				renderMethod();
				renderCredential();
				renderGuide();
				renderCheckIdle();
			} );
		} );
	}

	function renderCredential() {
		var box = el( 'smcp-cx-credential' );
		var ext = el( 'smcp-cx-ext-panes' );
		ext.hidden = true;

		if ( 'oauth' === method ) {
			if ( state.oauth_enabled ) {
				box.innerHTML = '<p class="smcp-cx-note is-ok">' + esc( T.oauthOn ) + '</p>';
			} else {
				box.innerHTML = '<p class="smcp-cx-muted">' + esc( T.saving ) + '</p>';
				api( 'connect/fix', { method: 'POST', body: { id: 'oauth' } } ).then( function () {
					syncToggle( 'oauth', true );
					box.innerHTML = '<p class="smcp-cx-note is-ok">' + esc( T.oauthTurnedOn ) + '</p>';
					loadChecks();
				} ).catch( function ( err ) {
					box.innerHTML = '<p class="smcp-cx-error">' + esc( fmt( T.error, err.message ) ) + '</p>';
				} );
			}
			return;
		}

		if ( 'key' !== method ) {
			box.innerHTML = '';
			ext.hidden = false;
			ext.querySelectorAll( '.smcp-credential-pane' ).forEach( function ( pane ) {
				var builtIn = [ 'key', 'oauth' ].indexOf( pane.getAttribute( 'data-pane' ) ) !== -1;
				pane.hidden = builtIn;
				pane.style.display = builtIn ? 'none' : '';
			} );
			return;
		}

		var key = liveKey();
		var older = keysFor( app.id ).filter( function ( k ) { return k.id !== liveKeyId(); } );
		var html = '';

		if ( key ) {
			html += '<div class="smcp-cx-note is-ok"><p>' + esc( fmt( T.keyReady, app.label ) ) + '</p>' + codeBlock( esc( key ), undefined, { label: T.labelKey } ) + '</div>';
			if ( older.length ) {
				html += '<p class="smcp-cx-muted">' + esc( T.olderKeysNote ) + ' <button type="button" class="smcp-cx-linkbtn smcp-cx-open-apps">' + esc( T.openApps ) + '</button></p>';
			}
			html += '<details class="smcp-cx-newkey"><summary>' + esc( T.newKey ) + '</summary><p class="smcp-cx-muted">' + esc( T.newKeyHint ) + '</p>' + createForm() + '</details>';
		} else {
			if ( older.length ) {
				html += '<div class="smcp-cx-note"><p><strong>' + esc( fmt( 1 === older.length ? T.hasKey : T.hasKeys, app.label, older.length ) ) + '</strong></p><p>' + esc( T.hasKeyHint ) + '</p>' +
					'<p><button type="button" class="smcp-cx-linkbtn smcp-cx-open-apps">' + esc( T.openApps ) + '</button></p></div>';
			}
			html += createForm();
		}

		box.innerHTML = html;
		el( 'smcp-cx-create' ).addEventListener( 'click', createKey );
	}

	function createForm() {
		return '<div class="smcp-cx-create"><label for="smcp-cx-key-name">' + esc( T.keyName ) + '</label>' +
			'<div class="smcp-cx-create-row"><input type="text" id="smcp-cx-key-name" maxlength="80" value="' + esc( defaultKeyName() ) + '">' +
			'<button type="button" class="smcp-btn smcp-btn-primary" id="smcp-cx-create">' + esc( liveKey() || keysFor( app.id ).length ? T.createNewKey : T.createKey ) + '</button></div>' +
			'<p class="smcp-cx-error" id="smcp-cx-create-error" hidden></p></div>';
	}

	function createKey() {
		var btn = el( 'smcp-cx-create' );
		var label = btn.textContent;
		btn.disabled = true;
		btn.textContent = T.creating;
		api( 'connect/keys', { method: 'POST', body: { name: el( 'smcp-cx-key-name' ).value, app: app.id } } ).then( function ( res ) {
			shownKeys[ app.id ] = { key: res.key, id: res.id };
			state.has_key = true;
			if ( res.enabled && res.enabled.length ) {
				syncToggle( 'mcp', true );
				syncToggle( 'external', true );
				loadChecks();
			}
			renderKeys( res.keys );
			if ( res.enabled && res.enabled.length ) {
				el( 'smcp-cx-credential' ).insertAdjacentHTML( 'beforeend', '<p class="smcp-cx-note">' + esc( T.turnedOn ) + '</p>' );
			}
			startCheck();
		} ).catch( function ( err ) {
			btn.disabled = false;
			btn.textContent = label;
			var e = el( 'smcp-cx-create-error' );
			e.hidden = false;
			e.textContent = fmt( T.error, err.message );
		} );
	}

	function keyMeta( k ) {
		var used = k.last_used ? ( k.client ? fmt( T.lastUsedBy, ago( k.last_used ), k.client ) : fmt( T.lastUsed, ago( k.last_used ) ) ) : T.neverUsed;
		return ( k.created ? fmt( T.created, new Date( k.created * 1000 ).toLocaleDateString() ) + ' \u00b7 ' : '' ) + used + ( k.today ? ' \u00b7 ' + fmt( 1 === k.today ? T.requestToday : T.requestsToday, k.today ) : '' );
	}

	function removeOauth( id, btn ) {
		var c = lastOauth.filter( function ( x ) { return String( x.id ) === String( id ); } )[0] || { name: '' };
		if ( ! window.confirm( fmt( T.disconnectConfirm, c.name || T.browserApp ) ) ) { return; }
		if ( btn ) { btn.disabled = true; }
		api( 'connect/oauth/' + encodeURIComponent( id ), { method: 'DELETE' } ).then( function ( res ) {
			lastOauth = res.oauth || [];
			renderKeys( lastKeys );
		} ).catch( function ( err ) {
			if ( btn ) { btn.disabled = false; }
			window.alert( fmt( T.error, err.message ) );
		} );
	}

	// Remove a key after a confirm that warns when an app used it recently.
	function removeKey( id, btn ) {
		var k = lastKeys.filter( function ( x ) { return x.id === id; } )[0] || { name: '' };
		var text = k.last_used ? fmt( T.removeConfirmUsed, k.name, ago( k.last_used ) ) : fmt( T.removeConfirm, k.name );
		if ( ! window.confirm( text ) ) { return; }
		if ( btn ) { btn.disabled = true; }
		api( 'connect/keys/' + encodeURIComponent( id ), { method: 'DELETE' } ).then( function ( res ) {
			renderKeys( res.keys );
		} ).catch( function ( err ) {
			if ( btn ) { btn.disabled = false; }
			window.alert( fmt( T.error, err.message ) );
		} );
	}

	// Bar label for a snippet: JSON config, TOML config or a command.
	function kindLabel( code ) {
		var c = String( code ).trim();
		if ( '{' === c.charAt( 0 ) ) { return 'JSON'; }
		if ( '[' === c.charAt( 0 ) ) { return 'TOML'; }
		return /^(claude|codex|npx|gemini|code|cursor)\s/.test( c ) ? T.labelCommand : ( /^https?:/.test( c ) ? T.labelUrl : '' );
	}

	function stepsHtml( steps ) {
		if ( ! steps || ! steps.length ) { return ''; }
		var html = '<ol class="smcp-cx-steps">';
		steps.forEach( function ( s ) {
			html += '<li><strong>' + esc( s.title ) + '</strong>';
			if ( s.body ) { html += '<p>' + esc( s.body ) + '</p>'; }
			if ( s.code ) {
				var f = fill( s.code );
				html += codeBlock( f.html, f.plain, { label: kindLabel( s.code ) } );
			}
			html += '</li>';
		} );
		return html + '</ol>';
	}

	function pathsHtml( paths ) {
		if ( ! paths ) { return ''; }
		var keys = Object.keys( paths );
		if ( ! keys.length ) { return ''; }
		var html = '<p class="smcp-cx-paths-title">' + esc( T.fileAt ) + '</p><ul class="smcp-cx-paths">';
		keys.forEach( function ( os ) {
			html += '<li><strong>' + esc( os ) + ':</strong> <code>' + esc( paths[ os ] ) + '</code></li>';
		} );
		return html + '</ul>';
	}

	// The server addresses, for apps that ask for them.
	function urlRow( label, url ) {
		copySeq += 1;
		var id = 'smcp-cx-url-' + copySeq;
		return '<div class="smcp-url-row"><div class="smcp-url-meta"><span class="smcp-url-label">' + esc( label ) + '</span><span class="smcp-url-text" id="' + id + '">' + esc( url ) + '</span></div>' +
			'<button type="button" class="smcp-copy-sm smartmcp-copy-btn" data-copy-target="' + id + '">' + esc( T.copy ) + '</button></div>';
	}

	function addressesHtml() {
		return '<div class="smcp-cx-addresses"><p class="smcp-cx-paths-title">' + esc( T.addresses ) + '</p><div class="smcp-url-row-group">' +
			urlRow( T.serverAddress, endpoint ) + urlRow( T.discoveryAddress, stateEl.dataset.discovery || '' ) + '</div></div>';
	}

	function manualHtml( cfg ) {
		var html = '';
		var target = cfg.connector || cfg.deeplink;
		if ( target ) {
			html += '<p><a class="smcp-btn smcp-btn-primary" href="' + esc( target ) + '"' + ( cfg.connector ? ' target="_blank" rel="noopener"' : '' ) + '>' + esc( cfg.cta || T.open ) + '</a></p>';
		}
		if ( cfg.hint ) { html += '<p class="smcp-cx-muted">' + esc( cfg.hint ) + '</p>'; }
		html += stepsHtml( cfg.steps );
		if ( cfg.code ) {
			var f = fill( cfg.code );
			html += codeBlock( f.html, f.plain, { label: kindLabel( cfg.code ) } );
		}
		html += pathsHtml( cfg.paths );
		html += addressesHtml();
		( cfg.alternatives || [] ).forEach( function ( alt ) {
			html += '<details class="smcp-cx-alt"><summary>' + esc( alt.title ) + '</summary>' + stepsHtml( alt.steps ) + pathsHtml( alt.paths ) + '</details>';
		} );
		return html;
	}

	function promptText() {
		var h = header();
		var config = JSON.stringify( { mcpServers: { 'smart-mcp': { type: 'http', url: endpoint, headers: { Authorization: 'Bearer ' + h.text } } } }, null, 2 );
		return { text: fmt( T.prompt, config ), ok: h.ok, placeholder: h.text };
	}

	function renderGuide() {
		var box = el( 'smcp-cx-guide' );
		var cfg = ( configs[ app.id ] || {} )[ method ];
		if ( ! cfg ) { box.innerHTML = ''; return; }

		var html = '';
		var needKey = 'key' === method && ! liveKey();
		if ( needKey ) {
			html += '<p class="smcp-cx-note">' + esc( T.keyNeeded ) + '</p>';
		}
		if ( authModes[ method ] && authModes[ method ].notes ) {
			html += authModes[ method ].notes( state );
		}

		if ( 'key' === method && app.prompt ) {
			var p = promptText();
			var where = 'claude-desktop' === app.id ? T.promptWhereClaude : ( 'codex' === app.id ? T.promptWhereCodex : fmt( T.promptWhere, app.label ) );
			var pHtml = esc( p.text );
			if ( ! p.ok ) {
				pHtml = pHtml.split( esc( p.placeholder ) ).join( '<span class="smartmcp-placeholder">' + esc( p.placeholder ) + '</span>' );
			}
			html += '<div class="smcp-cx-prompt"><p class="smcp-cx-prompt-title">' + esc( T.easiest ) + '</p><p>' + esc( where ) + '</p>' +
				codeBlock( pHtml, p.text, { label: T.labelMessage, button: T.copyMessage, primary: true } ) + '<p class="smcp-cx-muted">' + esc( T.promptAfter ) + '</p></div>';
			html += '<details class="smcp-cx-manual"><summary>' + esc( 'claude-desktop' === app.id ? T.manualClaude : T.manual ) + '</summary>' + manualHtml( cfg ) + '</details>';
		} else {
			html += manualHtml( cfg );
		}

		box.innerHTML = html;
	}

	// Copying a snippet means the user is setting the app up: start watching.
	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '#smcp-cx-guide .smartmcp-copy-btn' ) && app && ! check.timer ) {
			startCheck();
		}
	} );

	// --- Step 3: live check ---

	function renderCheckIdle() {
		el( 'smcp-cx-check' ).innerHTML = '<p>' + esc( T.checkIdle ) + '</p><button type="button" class="smcp-btn smcp-btn-secondary" id="smcp-cx-check-start">' + esc( T.checkStart ) + '</button>';
		el( 'smcp-cx-check-start' ).addEventListener( 'click', startCheck );
	}

	function stopCheck() {
		if ( check.timer ) { window.clearInterval( check.timer ); }
		check.timer = 0;
	}

	function startCheck() {
		stopCheck();
		check.since = Math.floor( Date.now() / 1000 ) - 5;
		check.started = Date.now();
		el( 'smcp-cx-check' ).innerHTML = '<p class="smcp-cx-waiting"><span class="smcp-cx-spinner" aria-hidden="true"></span>' + esc( fmt( T.checkWaiting, app.label ) ) + '</p>';
		check.timer = window.setInterval( poll, POLL_MS );
		poll();
	}

	function matches( event ) {
		if ( 'key' === method ) { var id = liveKeyId(); return id ? event.credential === 'key:' + id : 0 === event.credential.indexOf( 'key:' ); }
		if ( 'oauth' === method ) { return 'oauth' === event.credential; }
		return 'other' === event.credential;
	}

	function poll() {
		var sep = window.smartMcpAdmin.restUrl.indexOf( '?' ) === -1 ? '?' : '&';
		api( 'connect/activity' + sep + 'since=' + check.since ).then( function ( res ) {
			var hits = ( res.events || [] ).filter( matches );
			if ( hits.length ) {
				stopCheck();
				var first = hits[ hits.length - 1 ];
				var name = '';
				hits.forEach( function ( h ) { if ( h.client ) { name = h.client; } } );
				var tools = hits.some( function ( h ) { return 'tools/list' === h.method; } );
				var time = new Date( first.time * 1000 ).toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
				el( 'smcp-cx-check' ).innerHTML = '<div class="smcp-cx-success"><p><strong>' + esc( fmt( T.checkOk, name || app.label, time ) ) + '</strong>' +
					( tools ? ' ' + esc( T.checkOkTools ) : '' ) + '</p><p>' + esc( T.checkTry ) + '</p></div>';
				loadKeys();
				return;
			}
			if ( Date.now() - check.started > CHECK_SECONDS * 1000 ) {
				stopCheck();
				renderTimeout();
			}
		} ).catch( function () { /* try again on the next tick */ } );
	}

	function renderTimeout() {
		var tips = [ T.tipNewChat ];
		if ( 'oauth' === method ) {
			tips.push( T.tipSignIn, T.tipPublic );
		} else {
			tips.push( T.tipRestart, T.tipKeyCopy );
		}
		if ( 'claude-desktop' === app.id ) { tips.push( T.tipPlan, T.tipNode ); }
		tips.push( T.tipReady );

		var html = '<div class="smcp-cx-timeout"><p><strong>' + esc( T.checkTimeout ) + '</strong></p><ul>';
		tips.forEach( function ( t ) { html += '<li>' + esc( t ) + '</li>'; } );
		html += '</ul><p>' + esc( T.tipReach ) + '</p>' + reachHtml() + '<button type="button" class="smcp-btn smcp-btn-secondary" id="smcp-cx-check-again">' + esc( T.checkAgain ) + '</button></div>';
		el( 'smcp-cx-check' ).innerHTML = html;
		el( 'smcp-cx-check-again' ).addEventListener( 'click', function () {
			var since = check.since;
			startCheck();
			check.since = since;
		} );
		loadChecks();
	}

	// --- Connected apps ---

	// res: the full response, when there is one. connections.js draws the lists when it is loaded.
	function renderKeys( keys, res ) {
		lastKeys = keys || [];
		syncShownKeys( lastKeys );
		var box = el( 'smcp-cx-keys' );
		keyNames = {};
		var handOver = window.smcpConnections && 'function' === typeof window.smcpConnections.render;

		// Keys by app, then browser sign-ins by app name.
		var groups = [];
		var byId = {};
		function group( id, label, appId ) {
			if ( ! byId[ id ] ) { byId[ id ] = { label: label, app: appId, rows: [] }; groups.push( byId[ id ] ); }
			return byId[ id ];
		}
		lastKeys.forEach( function ( k ) {
			keyNames[ k.id ] = k.name;
			var a = appById( k.app );
			group( a ? 'app:' + a.id : 'app:', a ? a.label : T.otherKeys, a ? a.id : '' ).rows.push( { type: 'key', item: k } );
		} );
		lastOauth.forEach( function ( c ) {
			var name = c.name || T.browserApp;
			group( 'oauth:' + name, name, '' ).rows.push( { type: 'oauth', item: c } );
		} );

		var total = lastKeys.length + lastOauth.length;
		var tab = el( 'smcp-cx-tab-apps' );
		if ( tab ) { tab.textContent = total ? fmt( T.tabAppsCount, total ) : T.tabApps; }

		if ( handOver ) {
			window.smcpConnections.render( res || { keys: lastKeys, oauth: lastOauth } );
			return;
		}
		if ( ! box ) { return; }

		if ( ! total ) {
			box.innerHTML = '<div class="smcp-cx-empty"><p class="smcp-cx-muted">' + esc( T.noApps ) + '</p><button type="button" class="smcp-btn smcp-btn-primary smcp-cx-go-connect">' + esc( T.connectFirst ) + '</button></div>';
			box.querySelector( '.smcp-cx-go-connect' ).addEventListener( 'click', function () { showTab( 'connect', true ); } );
			return;
		}

		var html = '';
		groups.forEach( function ( g ) {
			html += '<section class="smcp-cx-appgroup"><div class="smcp-cx-appgroup-head"><h3>' + esc( g.label ) + '</h3><span class="smcp-total-connections">' + esc( fmt( 1 === g.rows.length ? T.oneConnection : T.connections, g.rows.length ) ) + '</span>' +
				( g.app ? '<button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-addmore" data-app="' + esc( g.app ) + '">' + esc( T.addAnother ) + '</button>' : '' ) + '</div><ul class="smcp-cx-keylist">';
			g.rows.forEach( function ( r ) {
				var k = r.item;
				if ( 'key' === r.type ) {
					html += '<li data-key="' + esc( k.id ) + '"><div class="smcp-cx-keyinfo"><strong class="smcp-cx-keyname">' + esc( k.name ) + '</strong> <span class="smcp-cx-kind">' + esc( T.kindKey ) + '</span>' +
						'<span class="smcp-cx-keymeta">' + esc( keyMeta( k ) ) + '</span></div><span class="smcp-cx-keyactions">' +
						( 'earlier' !== k.id ? '<button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-rename" data-id="' + esc( k.id ) + '">' + esc( T.rename ) + '</button> ' : '' ) +
						'<button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-remove" data-id="' + esc( k.id ) + '">' + esc( T.remove ) + '</button></span></li>';
				} else {
					html += '<li><div class="smcp-cx-keyinfo"><strong class="smcp-cx-keyname">' + esc( k.user ? fmt( T.signedInAs, k.user ) : T.kindOauth ) + '</strong> <span class="smcp-cx-kind">' + esc( T.kindOauth ) + '</span>' +
						'<span class="smcp-cx-keymeta">' + esc( fmt( T.renewed, ago( k.renewed ) ) ) + '</span></div><span class="smcp-cx-keyactions">' +
						'<button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-disconnect" data-id="' + esc( k.id ) + '">' + esc( T.disconnect ) + '</button></span></li>';
				}
			} );
			html += '</ul></section>';
		} );
		box.innerHTML = html;

		box.querySelectorAll( '.smcp-cx-rename' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () { startRename( b.closest( 'li' ), b.dataset.id ); } );
		} );
		box.querySelectorAll( '.smcp-cx-remove' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () { removeKey( b.dataset.id, b ); } );
		} );
		box.querySelectorAll( '.smcp-cx-disconnect' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () { removeOauth( b.dataset.id, b ); } );
		} );
		box.querySelectorAll( '.smcp-cx-addmore' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				showTab( 'connect', true );
				selectApp( b.dataset.app );
				if ( 'key' !== method && app.modes.indexOf( 'key' ) !== -1 ) {
					method = 'key';
					renderMethod();
					renderCredential();
					renderGuide();
				}
			} );
		} );
	}

	// Rename a key in place: the name becomes a text field with Save and Cancel.
	function startRename( row, id ) {
		var info = row.querySelector( '.smcp-cx-keyinfo' );
		var actions = row.querySelector( '.smcp-cx-keyactions' );
		var old = keyNames[ id ] || '';
		var inputId = 'smcp-cx-rename-' + id;
		info.innerHTML = '<label class="screen-reader-text" for="' + inputId + '">' + esc( T.renameLabel ) + '</label>' +
			'<input type="text" id="' + inputId + '" class="smcp-cx-rename-input" maxlength="80" value="' + esc( old ) + '">';
		actions.innerHTML = '<button type="button" class="smcp-btn smcp-btn-primary smcp-cx-rename-save">' + esc( T.save ) + '</button> ' +
			'<button type="button" class="smcp-btn smcp-btn-secondary smcp-cx-rename-cancel">' + esc( T.cancel ) + '</button>';
		var input = el( inputId );
		input.focus();
		input.select();
		function cancel() { renderKeys( lastKeys ); }
		function save() {
			var name = input.value.trim();
			if ( ! name || name === old ) { cancel(); return; }
			actions.querySelector( '.smcp-cx-rename-save' ).disabled = true;
			api( 'connect/keys/' + encodeURIComponent( id ), { method: 'PATCH', body: { name: name } } ).then( function ( res ) {
				renderKeys( res.keys );
			} ).catch( function ( err ) {
				window.alert( fmt( T.error, err.message ) );
				cancel();
			} );
		}
		actions.querySelector( '.smcp-cx-rename-save' ).addEventListener( 'click', save );
		actions.querySelector( '.smcp-cx-rename-cancel' ).addEventListener( 'click', cancel );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) { e.preventDefault(); save(); }
			if ( 'Escape' === e.key ) { cancel(); }
		} );
	}

	function loadKeys() {
		api( 'connect/keys' ).then( function ( res ) { lastOauth = res.oauth || []; renderKeys( res.keys, res ); } ).catch( function ( err ) {
			if ( window.smcpConnections && window.smcpConnections.fail ) { window.smcpConnections.fail( err ); }
		} );
		api( 'connect/activity' ).then( function ( res ) {
			var events = ( res.events || [] ).slice( 0, 8 );
			if ( ! events.length ) {
				el( 'smcp-cx-recent' ).innerHTML = '<p class="smcp-cx-muted">' + esc( T.noRecent ) + '</p>';
				return;
			}
			var html = '<ul class="smcp-cx-recent">';
			events.forEach( function ( ev ) {
				html += '<li><span>' + esc( ev.client || T.unknownApp ) + ' <span class="smcp-cx-muted">' + esc( fmt( T.via, ev.via ) ) + ', ' + esc( ev.method ) + '</span></span><span class="smcp-cx-muted">' + esc( ago( ev.time ) ) + '</span></li>';
			} );
			el( 'smcp-cx-recent' ).innerHTML = html + '</ul>';
		} ).catch( function () { el( 'smcp-cx-recent' ).innerHTML = '<p class="smcp-cx-muted">' + esc( T.noRecent ) + '</p>'; } );
	}

	// --- Advanced settings ---

	function renderPower() {
		var box = el( 'smcp-cx-power' );
		if ( ! box ) { return; }
		var on = !! state.mcp_enabled;
		box.classList.toggle( 'is-on', on );
		box.classList.toggle( 'is-off', ! on );
		el( 'smcp-cx-power-status' ).textContent = on ? T.powerOn : T.powerOff;
		el( 'smcp-connect-mcp-enabled' ).checked = on;
	}

	function saveAccess( e ) {
		var changed = e && e.target;
		var isPower = changed && 'smcp-connect-mcp-enabled' === changed.id;
		if ( isPower && ! changed.checked && ! window.confirm( T.confirmOff ) ) {
			changed.checked = true;
			return;
		}
		var status = el( isPower ? 'smcp-cx-power-save' : 'smcp-connect-save-status' );
		status.textContent = T.saving;
		api( 'settings', {
			method: 'POST',
			body: {
				mcp_enabled: el( 'smcp-connect-mcp-enabled' ).checked ? 1 : 0,
				allow_external_mcp: el( 'smcp-connect-external' ).checked ? 1 : 0,
				mcp_oauth_enabled: el( 'smcp-connect-oauth' ).checked ? 1 : 0,
				mcp_oauth_shared_site: el( 'smcp-connect-oauth-shared' ).checked ? 1 : 0
			}
		} ).then( function () {
			state.mcp_enabled = el( 'smcp-connect-mcp-enabled' ).checked ? 1 : 0;
			state.allow_external = el( 'smcp-connect-external' ).checked ? 1 : 0;
			state.oauth_enabled = el( 'smcp-connect-oauth' ).checked ? 1 : 0;
			state.oauth_shared = el( 'smcp-connect-oauth-shared' ).checked ? 1 : 0;
			renderPower();
			status.textContent = T.saved;
			window.setTimeout( function () { status.textContent = ''; }, 3000 );
			loadChecks();
		} ).catch( function ( err ) {
			// Show the switch as it really is.
			if ( changed ) { changed.checked = ! changed.checked; }
			status.textContent = fmt( T.error, err.message );
		} );
	}

	[ 'smcp-connect-mcp-enabled', 'smcp-connect-external', 'smcp-connect-oauth', 'smcp-connect-oauth-shared' ].forEach( function ( id ) {
		var box = el( id );
		if ( box ) { box.addEventListener( 'change', saveAccess ); }
	} );

	var genOauth = el( 'smcp-connect-gen-oauth' );
	if ( genOauth ) {
		genOauth.addEventListener( 'click', function () {
			api( 'settings/generate-oauth-client', { method: 'POST' } ).then( function ( res ) {
				fillValue( 'smcp-connect-oauth-client', res.client_id || '' );
				fillValue( 'smcp-connect-oauth-secret', res.client_secret || '' );
				showBox( 'smcp-connect-oauth-box', true );
				state.has_oauth = true;
			} ).catch( function ( err ) {
				setStatus( 'smcp-connect-oauth-status', err.message, 'error' );
			} );
		} );
	}

	function refresh() {
		if ( ! app ) { return; }
		renderCredential();
		renderGuide();
	}

	// Public hooks for extensions that add an auth mode to the Connect page.
	window.smartMcpConnect = {
		registerAuthMode: function ( mode, handler ) {
			authModes[ mode ] = handler || {};
			refresh();
		},
		refresh: refresh,
		// connections.js reports list changes here, so the wizard keeps the same keys.
		lists: function ( res ) {
			res = res || {};
			if ( Array.isArray( res.oauth ) ) { lastOauth = res.oauth; }
			renderKeys( Array.isArray( res.keys ) ? res.keys : lastKeys, res );
		},
		state: function () { return state; },
		api: api,
		fillValue: fillValue,
		showBox: showBox,
		setStatus: setStatus,
		ssGet: ssGet,
		ssSet: ssSet
	};

	// --- Start ---

	loadChecks();
	loadKeys();

	// Keys may change in another tab or on another device.
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) {
			api( 'connect/keys' ).then( function ( res ) { lastOauth = res.oauth || []; renderKeys( res.keys, res ); } ).catch( function () { /* keep the old list */ } );
		}
	} );

	// Searching for an AI provider (not an app) points to AI Providers.
	var PROVIDERS = { gemini: [ 'Gemini', 'gemini' ], google: [ 'Gemini', 'gemini' ], openai: [ 'OpenAI', 'openai' ], gpt: [ 'OpenAI', 'openai' ], anthropic: [ 'Claude', 'anthropic' ], openrouter: [ 'OpenRouter', 'openrouter' ], deepseek: [ 'OpenRouter', 'openrouter' ] };
	var search = el( 'smcp-cx-search' );
	if ( search ) {
		search.addEventListener( 'input', function () {
			var box = el( 'smcp-cx-provider-hint' );
			var q = search.value.trim().toLowerCase();
			var hit = null;
			Object.keys( PROVIDERS ).forEach( function ( k ) { if ( q.length >= 3 && 0 === k.indexOf( q ) ) { hit = PROVIDERS[ k ]; } } );
			if ( ! hit ) { if ( box ) { box.remove(); } return; }
			if ( ! box ) {
				box = document.createElement( 'div' );
				box.id = 'smcp-cx-provider-hint';
				box.className = 'smcp-cx-note smcp-cx-provider-hint';
				search.insertAdjacentElement( 'afterend', box );
			}
			box.innerHTML = '<p>' + esc( fmt( T.providerHint, hit[ 0 ] ) ) + '</p><a class="smcp-btn smcp-btn-primary" href="' + esc( T.providersUrl + '&provider=' + hit[ 1 ] ) + '">' + esc( T.providerCta ) + '</a>';
		} );
	}

	// ?client= (from Set up) picks the app; otherwise the last one used.
	var params = new URLSearchParams( window.location.search );
	var asked = params.get( 'client' );
	if ( asked && appById( asked ) ) {
		selectApp( asked );
		params.delete( 'client' );
		try { window.history.replaceState( null, '', window.location.pathname + '?' + params.toString() + window.location.hash ); } catch ( e ) { /* ignore */ }
	} else {
		var remembered = lsGet( 'smartmcpSelectedClient' );
		if ( remembered && appById( remembered ) ) {
			selectApp( remembered, true );
		}
	}
})();
