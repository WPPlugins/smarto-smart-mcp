/* global smartMcpAdmin */
(function () {
	'use strict';

	var stateEl = document.getElementById( 'smartmcp-connect-state' );
	if ( ! stateEl ) { return; }

	var state = JSON.parse( stateEl.dataset.state || '{}' );
	var i18n = window.smartMcpAdmin ? window.smartMcpAdmin.i18n : {};
	var configsEl = document.getElementById( 'smartmcp-connect-configs' );
	var configs = configsEl ? JSON.parse( configsEl.dataset.configs || '{}' ) : {};

	// If OAuth is recommended, pre-select it as the default method.
	var defaultMethod = state.oauth_recommended ? 'oauth' : 'key';

	// Live secret values held in memory only.
	var liveKey = '';
	var liveOauthClientId = '';
	var liveOauthSecret = '';
	// Tracks whether the user has generated (or edited) a secret in THIS page
	// load. A fresh value must always win over the sessionStorage hydration,
	// otherwise the step-4 snippet can show an older secret.
	var generatedThisLoad = {
		key: false,
		oauthClient: false
	};

	var selectedClient = localStorage.getItem( 'smartmcpSelectedClient' ) || '';
	var selectedMethod = '';

	var SS_KEY = 'smartmcp:connect:apikey';
	var SS_OAUTH_ID = 'smartmcp:connect:oauthid';
	var SS_OAUTH_SECRET = 'smartmcp:connect:oauthsecret';

	function ssGet( key ) {
		try { return window.sessionStorage.getItem( key ) || ''; } catch ( e ) { return ''; }
	}
	function ssSet( key, value ) {
		try { window.sessionStorage.setItem( key, value ); } catch ( e ) { /* ignore */ }
	}

	function el( id ) { return document.getElementById( id ); }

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

	function setDisplay( id, show ) {
		var node = el( id );
		if ( ! node ) { return; }
		node.style.display = show ? '' : 'none';
		if ( show ) { node.classList.remove( 'hidden' ); }
	}

	function fillValue( elId, value ) {
		var node = el( elId );
		if ( ! node ) { return; }
		node.textContent = value;
		node.dataset.copyValue = value;
	}

	function escapeHtml( s ) {
		return String( s )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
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

	function refreshStatus() {
		setStatus( 'smcp-connect-key-status', state.has_key ? '✓ ' + ( i18n.keyExists || '' ) : '', 'success' );
		setStatus( 'smcp-connect-oauth-status', state.has_oauth ? '✓ ' + ( i18n.clientExists || '' ) : '', 'success' );
	}

	// Extra auth modes registered by extensions through
	// window.smartMcpConnect.registerAuthMode(). Each handler provides:
	//   slot        — placeholder token in the snippet (e.g. '__SMARTMCP_X__')
	//   value()     — live secret to fill, or '' when not generated yet
	//   placeholder — text shown when value() is empty
	//   notes()     — optional HTML shown above the snippet
	var authModes = {};

	function fillCode( code, auth ) {
		var placeholder = null;
		var filled = String( code );
		var mode = authModes[ auth ];

		if ( mode ) {
			var value = mode.value ? mode.value() : '';
			if ( value ) {
				filled = filled.split( mode.slot ).join( value );
			} else {
				placeholder = mode.placeholder || 'YOUR_CREDENTIAL';
				filled = filled.split( mode.slot ).join( placeholder );
			}
		} else {
			if ( liveKey ) {
				filled = filled.split( '__SMARTMCP_KEY__' ).join( liveKey );
			} else {
				placeholder = 'YOUR_SMART_MCP_API_KEY';
				filled = filled.split( '__SMARTMCP_KEY__' ).join( placeholder );
			}
		}

		var html = escapeHtml( filled );
		if ( placeholder ) {
			html = html.split( placeholder ).join( '<span class="smartmcp-placeholder">' + placeholder + '</span>' );
		}
		return html;
	}

	function copyButtonHtml( targetId ) {
		return '<button type="button" class="button smartmcp-copy-btn" data-copy-target="' + targetId + '">' + escapeHtml( i18n.copy || 'Copy' ) + '</button>';
	}

	// --- OAuth steps rendering ---

	function renderOauthConfig() {
		var clientConfigs = selectedClient ? configs[ selectedClient ] : null;
		if ( ! clientConfigs ) {
			showBox( 'smcp-connect-snippet-box', false );
			return;
		}

		var cfg = clientConfigs[ 'oauth' ];
		if ( ! cfg ) {
			showBox( 'smcp-connect-snippet-box', false );
			return;
		}

		showBox( 'smcp-connect-snippet-box', true );
		setDisplay( 'smcp-connect-oauth-content', true );
		setDisplay( 'smcp-connect-key-config', false );

		var isConnector = cfg.kind === 'connector';
		var hasDeeplink = !!cfg.deeplink;
		var hasSteps = !!( cfg.steps && cfg.steps.length );
		var hasCode = !!cfg.code;
		var hasManual = hasSteps || hasCode;
		var hasPrimary = isConnector || hasDeeplink;

		var label = '';
		var tab = document.querySelector( '.smartmcp-client-tab[data-client="' + selectedClient + '"]' );
		if ( tab ) { label = tab.textContent.trim(); }

		setDisplay( 'smcp-connect-oauth-connector-wrap', isConnector );
		if ( isConnector && cfg.connector ) {
			var connBtn = el( 'smcp-connect-oauth-connector-btn' );
			connBtn.setAttribute( 'href', cfg.connector );
			connBtn.textContent = ( i18n.addConnector || 'Add the connector to' ) + ' ' + label;
		}

		setDisplay( 'smcp-connect-oauth-deeplink-wrap', hasDeeplink );
		if ( hasDeeplink && cfg.deeplink ) {
			var dlBtn = el( 'smcp-connect-oauth-deeplink-btn' );
			dlBtn.setAttribute( 'href', cfg.deeplink );
			dlBtn.textContent = ( i18n.oneClickInstall || 'One-click install in' ) + ' ' + label;
		}

		var hintEl = el( 'smcp-connect-oauth-hint' );
		if ( hintEl ) {
			hintEl.innerHTML = ( hasPrimary && cfg.hint ) ? cfg.hint : '';
			hintEl.style.display = ( hasPrimary && cfg.hint ) ? '' : 'none';
		}

		if ( hasSteps ) {
			renderOauthSteps( cfg.steps );
		} else if ( hasCode ) {
			renderOauthSteps( buildOauthConfigSteps( cfg ) );
		}
		setDisplay( 'smcp-connect-oauth-steps', hasManual );

		setDisplay( 'smcp-connect-oauth-manual-btn-wrap', hasManual && hasPrimary );
		setDisplay( 'smcp-connect-oauth-manual', hasManual && !hasPrimary );
	}

	function renderOauthSteps( steps ) {
		var ol = document.querySelector( '#smcp-connect-oauth-steps ol' );
		if ( ! ol ) { return; }
		var html = '';
		var seq = 0;
		steps.forEach( function ( s ) {
			seq += 1;
			var codeId = 'smcp-oauth-code-' + seq;
			html += '<li style="margin:0 0 12px;"><strong>' + escapeHtml( s.title || '' ) + '</strong>';
			if ( s.body ) {
				html += '<div style="margin-top:2px;">' + escapeHtml( s.body ) + '</div>';
			}
			if ( s.code ) {
				html += '<div class="smartmcp-config-block" style="margin-top:6px;"><pre id="' + codeId + '">' + escapeHtml( s.code ) + '</pre>' + copyButtonHtml( codeId ) + '</div>';
			}
			html += '</li>';
		} );
		ol.innerHTML = html;
	}

	function buildOauthConfigSteps( cfg ) {
		var steps = [];
		if ( cfg.code ) {
			steps.push( { title: i18n.addConfig || 'Add this to your config', code: cfg.code } );
		}
		steps.push( { title: i18n.signIn || 'Sign in', body: i18n.signInNote || 'The next time your AI client connects, your browser opens so you can authorize it.' } );
		return steps;
	}

	// --- Key (and extension auth mode) panel rendering ---

	var codeSeq = 0;
	function codeBlock( code, auth ) {
		codeSeq += 1;
		var id = 'smcp-connect-code-' + codeSeq;
		return '<div class="smartmcp-config-block"><pre id="' + id + '">' + fillCode( code, auth ) + '</pre>' +
			'<button type="button" class="button smartmcp-copy-btn" data-copy-target="' + id + '">' + escapeHtml( i18n.copy || 'Copy' ) + '</button></div>';
	}

	function stepsHtml( steps, auth, collapsible ) {
		if ( ! steps || ! steps.length ) { return ''; }
		var html = '<ol class="smartmcp-steps">';
		steps.forEach( function ( step ) {
			html += '<li><strong>' + escapeHtml( step.title || '' ) + '</strong>';
			if ( step.body ) { html += '<p>' + escapeHtml( step.body ) + '</p>'; }
			if ( step.code ) { html += codeBlock( step.code, auth ); }
			html += '</li>';
		} );
		html += '</ol>';
		if ( collapsible ) {
			html = '<details class="smartmcp-manual-config"><summary>' + escapeHtml( i18n.manualConfig || 'Manual configuration' ) + '</summary>' + html + '</details>';
		}
		return html;
	}

	function renderKeyPanel() {
		var panel = el( 'smcp-connect-panel' );
		if ( ! panel ) { return; }

		var clientConfigs = selectedClient ? configs[ selectedClient ] : null;
		if ( ! clientConfigs ) {
			showBox( 'smcp-connect-snippet-box', false );
			return;
		}

		var auth = authModes[ selectedMethod ] ? selectedMethod : 'key';
		var cfg = clientConfigs[ auth ];
		if ( ! cfg ) {
			showBox( 'smcp-connect-snippet-box', false );
			return;
		}

		showBox( 'smcp-connect-snippet-box', true );
		setDisplay( 'smcp-connect-oauth-content', false );
		setDisplay( 'smcp-connect-key-config', true );

		var html = '';

		if ( cfg.hint ) {
			html += '<p class="description">' + escapeHtml( cfg.hint ) + '</p>';
		}

		if ( authModes[ auth ] && authModes[ auth ].notes ) {
			html += authModes[ auth ].notes( state );
		}

		if ( 'key' === auth && ! liveKey ) {
			html += '<p class="description">' + escapeHtml( i18n.keyMissing || '' ) + '</p>';
		}

		html += stepsHtml( cfg.steps, auth, !! cfg.cta );

		if ( cfg.code ) {
			html += codeBlock( cfg.code, auth );
		}

		if ( cfg.paths ) {
			var osKeys = Object.keys( cfg.paths );
			if ( osKeys.length ) {
				html += '<ul class="smartmcp-config-paths">';
				osKeys.forEach( function ( os ) {
					html += '<li><strong>' + escapeHtml( os ) + ':</strong> <code>' + escapeHtml( cfg.paths[ os ] ) + '</code></li>';
				} );
				html += '</ul>';
			}
		}

		panel.innerHTML = html;

		var warning = el( 'smcp-connect-cred-warning' );
		if ( warning ) {
			var hasSecret = authModes[ auth ]
				? !! ( authModes[ auth ].value && authModes[ auth ].value() )
				: !! liveKey;
			warning.classList.toggle( 'hidden', ! hasSecret );
		}
	}

	// --- Client selection ---

	function selectClient( id ) {
		selectedClient = id;
		localStorage.setItem( 'smartmcpSelectedClient', id );

		document.querySelectorAll( '.smartmcp-client-tab' ).forEach( function ( t ) {
			var selected = t.dataset.client === id;
			t.classList.toggle( 'active', selected );
			t.setAttribute( 'aria-pressed', selected ? 'true' : 'false' );
		} );

		var labelEl = el( 'smcp-connect-selected-client' );
		var tab = document.querySelector( '.smartmcp-client-tab[data-client="' + id + '"]' );
		if ( labelEl && tab ) {
			labelEl.textContent = tab.textContent.trim();
		}

		updateMethodAvailability();
		applyCurrentMethod();
	}

	function updateMethodAvailability() {
		var clientConfigs = selectedClient ? configs[ selectedClient ] : null;
		var availableMethods = 0;
		var preferredMethod = '';

		document.querySelectorAll( '.smartmcp-method-card[data-method]' ).forEach( function ( card ) {
			var method = card.getAttribute( 'data-method' );
			var supported = !!( clientConfigs && clientConfigs[ method ] );
			card.disabled = ! supported;
			card.setAttribute( 'aria-disabled', supported ? 'false' : 'true' );
			if ( supported ) {
				availableMethods += 1;
				if ( method === defaultMethod ) { preferredMethod = method; }
			}
		} );

		var noMethods = el( 'smcp-connect-no-methods' );
		if ( noMethods ) {
			noMethods.hidden = availableMethods > 0;
		}

		var current = document.querySelector( '.smartmcp-method-card.is-active' );
		if ( ! current || current.disabled ) {
			// Try the preferred method (OAuth if recommended), else first available.
			var target = preferredMethod;
			if ( ! target ) {
				var first = document.querySelector( '.smartmcp-method-card:not(:disabled)' );
				if ( first ) { target = first.getAttribute( 'data-method' ); }
			}
			if ( target ) {
				selectMethod( target );
			} else {
				selectedMethod = '';
				setDisplay( 'smcp-connect-snippet-box', false );
			}
		}
	}

	function selectMethod( method ) {
		selectedMethod = method;
		document.querySelectorAll( '.smartmcp-method-card' ).forEach( function ( card ) {
			card.classList.toggle( 'is-active', card.getAttribute( 'data-method' ) === method );
		} );
		applyCurrentMethod();
	}

	function applyCurrentMethod() {
		if ( ! selectedClient || ! selectedMethod ) {
			setDisplay( 'smcp-connect-snippet-box', false );
			return;
		}

		if ( selectedMethod === 'oauth' ) {
			renderOauthConfig();
		} else {
			renderKeyPanel();
		}
	}

	// --- Step 1: Auto-save access settings ---

	function saveAccessSettings() {
		var saveStatus = el( 'smcp-connect-save-status' );
		if ( saveStatus ) { saveStatus.textContent = i18n.saving || ''; }
		api( 'settings', {
			method: 'POST',
			body: {
				mcp_enabled: el( 'smcp-connect-mcp-enabled' ).checked ? 1 : 0,
				allow_external_mcp: el( 'smcp-connect-external' ).checked ? 1 : 0,
				mcp_oauth_enabled: el( 'smcp-connect-oauth' ).checked ? 1 : 0
			}
		} ).then( function ( res ) {
			var saved = res.settings || {};
			if ( typeof state.username !== 'undefined' && saved.username === undefined ) {
				saved.username = state.username;
			}
			if ( typeof state.oauth_recommended !== 'undefined' && saved.oauth_recommended === undefined ) {
				saved.oauth_recommended = state.oauth_recommended;
			}
			state = saved;
			refreshStatus();
			if ( saveStatus ) {
				saveStatus.textContent = i18n.savedAccess || 'Saved.';
				saveStatus.className = 'smcp-save-status success';
				setTimeout( function () {
					if ( saveStatus ) { saveStatus.textContent = ''; saveStatus.className = 'smcp-save-status'; }
				}, 3000 );
			}
		} ).catch( function ( err ) {
			if ( saveStatus ) {
				saveStatus.textContent = err.message || 'Error.';
				saveStatus.className = 'smcp-save-status error';
			}
		} );
	}

	// Auto-save on checkbox toggle.
	[ 'smcp-connect-mcp-enabled', 'smcp-connect-external', 'smcp-connect-oauth' ].forEach( function ( id ) {
		var cb = el( id );
		if ( cb ) {
			cb.addEventListener( 'change', saveAccessSettings );
		}
	} );

	// Keep the manual save button as a fallback.
	var saveAccess = el( 'smcp-connect-save-access' );
	if ( saveAccess ) {
		saveAccess.addEventListener( 'click', saveAccessSettings );
	}

	// Credential picker (step 1): show one pane at a time.
	document.querySelectorAll( '.smcp-credential-tab' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function () {
			var credential = tab.getAttribute( 'data-credential' );
			document.querySelectorAll( '.smcp-credential-tab' ).forEach( function ( t ) {
				var active = t === tab;
				t.classList.toggle( 'is-active', active );
				t.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			} );
			document.querySelectorAll( '.smcp-credential-pane' ).forEach( function ( pane ) {
				var show = pane.getAttribute( 'data-pane' ) === credential;
				pane.hidden = ! show;
				pane.style.display = show ? '' : 'none';
			} );
			var panel = el( 'smcp-credential-panel' );
			if ( panel ) { panel.setAttribute( 'aria-labelledby', tab.id ); }
		} );
	} );

	// Generate API key.
	var genKey = el( 'smcp-connect-gen-key' );
	if ( genKey ) {
		genKey.addEventListener( 'click', function () {
			api( 'settings/generate-mcp-key', { method: 'POST' } ).then( function ( res ) {
				liveKey = res.api_key || '';
				generatedThisLoad.key = true;
				ssSet( SS_KEY, liveKey );
				fillValue( 'smcp-connect-key-value', liveKey );
				showBox( 'smcp-connect-key-box', true );
				state.has_key = true;
				refreshStatus();
				applyCurrentMethod();
			} ).catch( function ( err ) {
				setStatus( 'smcp-connect-key-status', err.message, 'error' );
			} );
		} );
	}

	// Generate OAuth client.
	var genOauth = el( 'smcp-connect-gen-oauth' );
	if ( genOauth ) {
		genOauth.addEventListener( 'click', function () {
			api( 'settings/generate-oauth-client', { method: 'POST' } ).then( function ( res ) {
				liveOauthClientId = res.client_id || '';
				liveOauthSecret = res.client_secret || '';
				generatedThisLoad.oauthClient = true;
				ssSet( SS_OAUTH_ID, liveOauthClientId );
				ssSet( SS_OAUTH_SECRET, liveOauthSecret );
				fillValue( 'smcp-connect-oauth-client', liveOauthClientId );
				fillValue( 'smcp-connect-oauth-secret', liveOauthSecret );
				showBox( 'smcp-connect-oauth-box', true );
				state.has_oauth = true;
				refreshStatus();
			} ).catch( function ( err ) {
				setStatus( 'smcp-connect-oauth-status', err.message, 'error' );
			} );
		} );
	}

	// Method cards.
	document.querySelectorAll( '.smartmcp-method-card' ).forEach( function ( card ) {
		card.addEventListener( 'click', function () {
			if ( card.disabled ) { return; }
			selectMethod( card.getAttribute( 'data-method' ) );
		} );
	} );

	// Client tabs.
	document.querySelectorAll( '.smartmcp-client-tab' ).forEach( function ( tab ) {
		tab.addEventListener( 'click', function () {
			selectClient( tab.dataset.client );
		} );
	} );

	// OAuth manual toggle.
	var manualToggle = el( 'smcp-connect-oauth-manual-toggle' );
	if ( manualToggle ) {
		manualToggle.addEventListener( 'click', function () {
			var manual = el( 'smcp-connect-oauth-manual' );
			var isOpen = manual.style.display !== 'none';
			manual.style.display = isOpen ? 'none' : 'block';
			manualToggle.setAttribute( 'aria-expanded', isOpen ? 'false' : 'true' );
		} );
	}

	// Hydrate.
	// Only load secrets from sessionStorage for inline fill — never show the
	// secret boxes on pageload; they only appear after the user clicks Generate.
	// A secret generated in THIS page load always wins over sessionStorage.
	if ( ! generatedThisLoad.key ) { liveKey = ssGet( SS_KEY ); }
	if ( ! generatedThisLoad.oauthClient ) {
		liveOauthClientId = ssGet( SS_OAUTH_ID );
		liveOauthSecret = ssGet( SS_OAUTH_SECRET );
	}

	// Secret boxes stay hidden on pageload — they only appear after the user
	// clicks a Generate button during this session.

	refreshStatus();

	// Public hooks for extensions that add an auth mode to the Connect page.
	window.smartMcpConnect = {
		registerAuthMode: function ( method, handler ) {
			authModes[ method ] = handler || {};
			updateMethodAvailability();
			applyCurrentMethod();
		},
		refresh: applyCurrentMethod,
		state: function () { return state; },
		api: api,
		fillValue: fillValue,
		showBox: showBox,
		setStatus: setStatus,
		ssGet: ssGet,
		ssSet: ssSet
	};

	// Auto-select the first client if none stored, or the stored one.
	var firstClient = '';
	var clientKeys = Object.keys( configs );
	if ( selectedClient && configs[ selectedClient ] ) {
		firstClient = selectedClient;
	} else if ( clientKeys.length ) {
		firstClient = clientKeys[ 0 ];
	}

	if ( firstClient ) {
		selectClient( firstClient );
	}
})();
