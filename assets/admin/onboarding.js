(function () {
	'use strict';

	var root = document.getElementById( 'smartmcp-onboarding-root' );
	var stateEl = document.getElementById( 'smartmcp-onboarding-state' );

	if ( ! root || ! stateEl ) {
		return;
	}

	var S = JSON.parse( stateEl.dataset.settings || '{}' );
	var cfg = window.smartMcpAdmin || {};
	var API = ( cfg.restUrl || '' ).replace( /\/$/, '' );
	var TOTAL = 6;
	var currentStep = 1;
	var providers = {};

	function $( sel ) { return root.querySelector( sel ); }
	function $$( sel ) { return Array.prototype.slice.call( root.querySelectorAll( sel ) ); }

	function request( path, body, method ) {
		return fetch( API + path, {
			method: method || ( body ? 'POST' : 'GET' ),
			headers: {
				'X-WP-Nonce': cfg.nonce || '',
				'Content-Type': 'application/json'
			},
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( res ) {
			return res.json().catch( function () { return {}; } );
		} ).catch( function ( err ) {
			return { error: String( err ) };
		} );
	}

	function setStatus( text, isError ) {
		var el = $( '#smcp-onboarding-save-status' );
		if ( ! el ) { return; }
		el.textContent = text || '';
		el.classList.toggle( 'success', !! text && ! isError );
		el.classList.toggle( 'error', !! isError );
	}

	function save( payload ) {
		setStatus( ( cfg.i18n && cfg.i18n.saving ) || 'Saving…' );
		return request( '/settings', payload, 'POST' ).then( function ( res ) {
			if ( res && res.success ) {
				setStatus( ( cfg.i18n && cfg.i18n.saved ) || 'Saved', false );
			} else {
				setStatus( ( cfg.i18n && cfg.i18n.saveFailed ) || 'Save failed', true );
			}
			return res;
		} );
	}

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) { node.className = className; }
		if ( text !== undefined ) { node.textContent = text; }
		return node;
	}

	function buildProvidersMap() {
		$$( '.smcp-choice-card[data-provider]' ).forEach( function ( card ) {
			providers[ card.getAttribute( 'data-provider' ) ] = card.querySelector( '.smcp-choice-title' ).textContent.trim();
		} );
	}

	function markSelected( cards, value, attr ) {
		cards.forEach( function ( card ) {
			var is = card.getAttribute( attr ) === String( value );
			card.classList.toggle( 'is-selected', is );
			card.setAttribute( 'aria-checked', is ? 'true' : 'false' );
		} );
	}

	function setToggle( id, value ) {
		var input = $( '#' + id );
		if ( input ) { input.checked = !! value; }
	}

	function showStep( n ) {
		currentStep = Math.max( 1, Math.min( TOTAL, n ) );

		$$( '.smcp-onboarding-step' ).forEach( function ( step ) {
			var active = Number( step.getAttribute( 'data-step' ) ) === currentStep;
			step.classList.toggle( 'is-active', active );
			step.hidden = ! active;
			step.setAttribute( 'aria-hidden', active ? 'false' : 'true' );
		} );

		$$( '.smcp-onboarding-step-item' ).forEach( function ( item ) {
			var num = Number( item.getAttribute( 'data-step-item' ) );
			item.classList.toggle( 'is-active', num === currentStep );
			item.classList.toggle( 'is-done', num < currentStep );
		} );

		$( '#smcp-onboarding-back' ).hidden = currentStep === 1;
		$( '#smcp-onboarding-skip' ).hidden = currentStep !== 4 && currentStep !== 5;

		var continueBtn = $( '#smcp-onboarding-continue' );
		continueBtn.hidden = false;
		if ( currentStep === 1 ) {
			continueBtn.textContent = 'Let\'s set up';
		} else if ( currentStep === TOTAL ) {
			continueBtn.textContent = 'Finish setup';
		} else {
			continueBtn.textContent = 'Continue';
		}

		if ( currentStep === TOTAL ) {
			renderReview();
		}

		window.scrollTo( { top: 0, behavior: 'smooth' } );
	}

	function nextStep() {
		if ( currentStep === TOTAL ) {
			finish();
			return;
		}

		var savePromise;

		if ( currentStep === 2 ) {
			savePromise = saveProviderStep();
		} else if ( currentStep === 5 ) {
			savePromise = saveTelegramStep();
		} else {
			savePromise = Promise.resolve();
		}

		savePromise.then( function () {
			showStep( currentStep + 1 );
		} );
	}

	function saveProviderStep() {
		var payload = {};
		var key = $( '#smcp-onboarding-api-key' ).value.trim();

		if ( key ) {
			payload.api_keys = {};
			payload.api_keys[ S.provider ] = key;
		}

		if ( S.provider === 'custom' ) {
			payload.custom_base_url = $( '#smcp-onboarding-custom-url' ).value.trim();
		}

		if ( S.default_model ) {
			payload.default_model = S.default_model;
			payload[ S.provider + '_model' ] = S.default_model;
		}

		if ( ! key && ! payload.custom_base_url && ! payload.default_model ) {
			return Promise.resolve();
		}

		return save( payload );
	}

	function saveTelegramStep() {
		var payload = {
			telegram_enabled: S.telegram_enabled ? 1 : 0,
			telegram_chat_id: $( '#smcp-onboarding-telegram-chat' ).value.trim(),
			telegram_provider: $( '#smcp-onboarding-telegram-provider' ).value,
			telegram_model: $( '#smcp-onboarding-telegram-model' ).value.trim()
		};

		var token = $( '#smcp-onboarding-telegram-token' ).value.trim();
		if ( token ) {
			payload.telegram_bot_token = token;
		}

		return save( payload );
	}

	function finish() {
		setStatus( 'Finishing…' );
		request( '/settings/complete-onboarding', {}, 'POST' ).then( function () {
			setStatus( '' );
			$( '#smcp-onboarding-summary' ).hidden = true;
			$( '#smcp-onboarding-success' ).classList.remove( 'hidden' );
			$( '#smcp-onboarding-continue' ).hidden = true;
			$( '#smcp-onboarding-back' ).hidden = true;
			$( '#smcp-onboarding-skip' ).hidden = true;
		} );
	}

	// ---- Step 2: provider + model ----

	function loadModels() {
		var list = $( '.smcp-model-picker-list' );
		var toggle = $( '#smcp-onboarding-model-toggle' );

		toggle.textContent = 'Loading models…';
		request( '/settings/models?provider=' + encodeURIComponent( S.provider ) + '&refresh=1' ).then( function ( res ) {
			var models = ( res && res.models ) || [];
			list.innerHTML = '';

			if ( ! models.length ) {
				list.appendChild( el( 'div', 'smcp-model-picker-empty', 'No models returned. Check your API key.' ) );
				toggle.textContent = S.default_model || 'Select a model';
				return;
			}

			models.forEach( function ( model ) {
				var item = el( 'button', 'smcp-model-picker-item', model );
				item.type = 'button';
				item.setAttribute( 'data-model', model );
				if ( model === S.default_model ) { item.classList.add( 'selected' ); }
				list.appendChild( item );
			} );

			toggle.textContent = S.default_model || 'Select a model';
		} );
	}

	function initProviderStep() {
		var cards = $$( '.smcp-choice-card[data-provider]' );
		markSelected( cards, S.provider, 'data-provider' );

		cards.forEach( function ( card ) {
			card.addEventListener( 'click', function () {
				S.provider = card.getAttribute( 'data-provider' );
				markSelected( cards, S.provider, 'data-provider' );
				$( '#smcp-onboarding-custom-url-field' ).hidden = S.provider !== 'custom';
				$( '#smcp-onboarding-provider-status' ).textContent = '';
				save( { provider: S.provider } );
				loadModels();
			} );
		} );

		$( '#smcp-onboarding-test' ).addEventListener( 'click', function () {
			var key = $( '#smcp-onboarding-api-key' ).value.trim();
			var status = $( '#smcp-onboarding-provider-status' );
			status.textContent = 'Testing…';

			request( '/settings/test-connection', { provider: S.provider, api_key: key }, 'POST' ).then( function ( res ) {
				if ( res && res.success ) {
					status.textContent = 'Connection successful.';
				} else {
					status.textContent = ( res && res.message ) || 'Connection failed. Check the API key.';
				}
			} );
		} );

		$( '.smcp-model-picker-toggle' ).addEventListener( 'click', function () {
			var drop = $( '.smcp-model-picker-dropdown' );
			drop.hidden = ! drop.hidden;
			loadModels();
		} );

		$( '.smcp-model-picker-search input' ).addEventListener( 'input', function ( e ) {
			var q = e.target.value.toLowerCase();
			$$( '.smcp-model-picker-item' ).forEach( function ( item ) {
				item.hidden = q && item.textContent.toLowerCase().indexOf( q ) === -1;
			} );
		} );

		$( '.smcp-model-picker-list' ).addEventListener( 'click', function ( e ) {
			var item = e.target.closest( '.smcp-model-picker-item' );
			if ( ! item ) { return; }

			S.default_model = item.getAttribute( 'data-model' );
			$$( '.smcp-model-picker-item' ).forEach( function ( node ) { node.classList.remove( 'selected' ); } );
			item.classList.add( 'selected' );
			$( '#smcp-onboarding-model-toggle' ).textContent = S.default_model;
			$( '.smcp-model-picker-dropdown' ).hidden = true;

			var payload = { default_model: S.default_model };
			payload[ S.provider + '_model' ] = S.default_model;
			save( payload );
		} );

		$( '#smcp-onboarding-custom-url' ).value = S.custom_base_url || '';
		$( '#smcp-onboarding-custom-url-field' ).hidden = S.provider !== 'custom';

		loadModels();
	}

	// ---- Step 3: safety ----

	function initSafetyStep() {
		var cards = $$( '.smcp-policy-card' );
		markSelected( cards, S.permission_policy, 'data-policy' );

		cards.forEach( function ( card ) {
			card.addEventListener( 'click', function () {
				S.permission_policy = card.getAttribute( 'data-policy' );
				markSelected( cards, S.permission_policy, 'data-policy' );
				save( { permission_policy: S.permission_policy } );
			} );
		} );

		bindToggle( 'smcp-onboarding-allow-critical', 'allow_critical' );

		setToggle( 'smcp-onboarding-allow-critical', S.allow_critical );
	}

	function bindToggle( id, key ) {
		$( '#' + id ).addEventListener( 'change', function ( e ) {
			S[ key ] = e.target.checked ? 1 : 0;
			var payload = {};
			payload[ key ] = S[ key ];
			save( payload );
		} );
	}

	// ---- Step 4: external access ----

	function initExternalStep() {
		bindToggle( 'smcp-onboarding-mcp-enabled', 'mcp_enabled' );
		bindToggle( 'smcp-onboarding-external', 'allow_external_mcp' );

		setToggle( 'smcp-onboarding-mcp-enabled', S.mcp_enabled );
		setToggle( 'smcp-onboarding-external', S.allow_external_mcp );

		var tabs = $$( '.smcp-credential-tab' );
		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				tabs.forEach( function ( t ) {
					t.classList.toggle( 'is-active', t === tab );
					t.setAttribute( 'aria-selected', t === tab ? 'true' : 'false' );
				} );
				$$( '.smcp-credential-pane' ).forEach( function ( pane ) {
					pane.hidden = pane.getAttribute( 'data-pane' ) !== tab.getAttribute( 'data-auth' );
				} );
			} );
		} );

		$( '#smcp-onboarding-gen-key' ).addEventListener( 'click', function () {
			request( '/settings/generate-mcp-key', {}, 'POST' ).then( function ( res ) {
				if ( res && res.api_key ) {
					$( '#smcp-onboarding-key-value' ).textContent = res.api_key;
					$( '#smcp-onboarding-key-box' ).classList.remove( 'hidden' );
					S.has_mcp_key = true;
				}
			} );
		} );

		$( '#smcp-onboarding-gen-oauth' ).addEventListener( 'click', function () {
			request( '/settings/generate-oauth-client', {}, 'POST' ).then( function ( res ) {
				if ( res && res.client_id ) {
					$( '#smcp-onboarding-oauth-client' ).textContent = res.client_id;
					$( '#smcp-onboarding-oauth-secret' ).textContent = res.client_secret || '';
					$( '#smcp-onboarding-oauth-box' ).classList.remove( 'hidden' );
					S.has_oauth = true;
					save( { mcp_oauth_enabled: 1 } );
				}
			} );
		} );
	}

	// ---- Step 5: telegram ----

	function initTelegramStep() {
		setToggle( 'smcp-onboarding-telegram-enabled', S.telegram_enabled );
		$( '#smcp-onboarding-telegram-chat' ).value = S.telegram_chat_id || '';
		$( '#smcp-onboarding-telegram-provider' ).value = S.telegram_provider || '';
		$( '#smcp-onboarding-telegram-model' ).value = S.telegram_model || '';

		var hint = $( '#smcp-onboarding-telegram-token-hint' );
		if ( S.has_telegram_bot ) {
			hint.textContent = 'A bot token is already saved. Enter a new one only to replace it.';
		}

		bindToggle( 'smcp-onboarding-telegram-enabled', 'telegram_enabled' );
	}

	// ---- Step 6: review ----

	function renderReview() {
		var summary = $( '#smcp-onboarding-summary' );
		summary.innerHTML = '';
		summary.hidden = false;
		$( '#smcp-onboarding-success' ).classList.add( 'hidden' );
		$( '#smcp-onboarding-continue' ).hidden = false;

		var providerLabel = providers[ S.provider ] || S.provider;
		var policyLabel = ( {
			permissive: 'Permissive',
			standard: 'Standard',
			strict: 'Strict',
			full_control: 'Full Control'
		} )[ S.permission_policy ] || S.permission_policy;

		var rows = [
			[ 'AI provider', providerLabel + ' — ' + ( S.default_model || 'default model' ) ],
			[ 'Permission policy', policyLabel ],
			[ 'Critical actions', S.allow_critical ? 'Allowed' : 'Blocked' ],
			[ 'MCP server', S.mcp_enabled ? 'Enabled' : 'Disabled' ],
			[ 'External clients', S.allow_external_mcp ? 'Allowed' : 'Off' ],
			[ 'MCP credential', S.has_mcp_key || S.has_oauth ? 'Generated' : 'Not generated yet' ],
			[ 'Telegram', S.telegram_enabled ? 'Enabled' : 'Skipped' ]
		];

		rows.forEach( function ( row ) {
			var li = el( 'li', 'smcp-onboarding-summary-row' );
			li.appendChild( el( 'span', 'smcp-onboarding-summary-label', row[ 0 ] ) );
			li.appendChild( el( 'span', 'smcp-onboarding-summary-value', row[ 1 ] ) );
			summary.appendChild( li );
		} );
	}

	// ---- Boot ----

	function init() {
		buildProvidersMap();
		initProviderStep();
		initSafetyStep();
		initExternalStep();
		initTelegramStep();

		$( '#smcp-onboarding-continue' ).addEventListener( 'click', nextStep );
		$( '#smcp-onboarding-back' ).addEventListener( 'click', function () {
			showStep( currentStep - 1 );
		} );
		$( '#smcp-onboarding-skip' ).addEventListener( 'click', function () {
			showStep( currentStep + 1 );
		} );

		$$( '.smcp-onboarding-step-dot[data-goto]' ).forEach( function ( dot ) {
			dot.addEventListener( 'click', function () {
				showStep( Number( dot.getAttribute( 'data-goto' ) ) );
			} );
		} );

		showStep( 1 );
	}

	init();
} )();
