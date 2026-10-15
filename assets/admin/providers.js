/* global smartMcpAdmin */
(function () {
	'use strict';

	var stateEl = document.getElementById( 'smartmcp-providers-state' );
	if ( ! stateEl ) { return; }

	var providers = JSON.parse( stateEl.dataset.providers || '{}' );
	var activeProvider = stateEl.dataset.active || 'openai';
	var globalModel = stateEl.dataset.globalModel || '';
	var i18n = window.smartMcpAdmin ? window.smartMcpAdmin.i18n : {};
	var statusEl = document.getElementById( 'smcp-providers-status' );

	function setStatus( text, cls ) {
		if ( ! statusEl ) { return; }
		statusEl.textContent = text || '';
		statusEl.className = 'smcp-save-status ' + ( cls || '' );
	}

	function msgEl( id ) {
		return document.querySelector( '[data-msg="' + id + '"]' );
	}

	function setMsg( id, text, cls ) {
		var m = msgEl( id );
		if ( ! m ) { return; }
		m.textContent = text || '';
		m.className = 'smcp-provider-msg ' + ( cls || '' );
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

	function keyInput( id ) {
		return document.querySelector( '.smcp-api-key[data-provider="' + id + '"]' );
	}
	function modelInput( id ) {
		return document.querySelector( '.smcp-model[data-provider="' + id + '"]' );
	}
	function baseUrlInput( id ) {
		return document.querySelector( '.smcp-base-url[data-provider="' + id + '"]' );
	}

	// --- Model Picker (searchable dropdown, like the Chat page) ---

	function getModelsForProvider( providerId ) {
		return ( providers[ providerId ] && providers[ providerId ].models ) || [];
	}

	function getProviderLabel( providerId ) {
		return ( providers[ providerId ] && providers[ providerId ].name ) || providerId;
	}

	function renderModelPicker( providerId, target ) {
		var models = getModelsForProvider( providerId );
		var list = document.querySelector( '.smcp-model-picker-list[data-' + target + '="' + providerId + '"]' );
		var btn = document.querySelector( '.smcp-model-picker-btn[data-' + target + '="' + providerId + '"]' );
		var hidden = document.querySelector( '.smcp-model[data-provider="' + providerId + '"]' );
		if ( target === 'global' ) {
			list = document.querySelector( '.smcp-model-picker-list[data-target="global"]' );
			btn = document.querySelector( '.smcp-model-picker-btn[data-target="global"]' );
			hidden = document.getElementById( 'smcp-global-model' );
		}
		if ( ! list || ! btn ) { return; }

		list.innerHTML = '';
		if ( ! models.length ) {
			list.innerHTML = '<div class="smcp-model-picker-empty" style="padding:8px 12px;color:#646970;font-size:12px;">' + ( i18n.noModels || 'No models cached. Click "Fetch models".' ) + '</div>';
			return;
		}

		var currentVal = hidden ? hidden.value : '';
		models.forEach( function ( m ) {
			var item = document.createElement( 'div' );
			item.className = 'smcp-model-picker-item';
			if ( m === currentVal ) { item.classList.add( 'selected' ); }
			item.textContent = m;
			item.setAttribute( 'data-model', m );
			item.addEventListener( 'click', function () {
				if ( hidden ) { hidden.value = m; }
				btn.textContent = m;
				closeAllPickers();
				// Also update the trigger button text for per-provider
				var providerBtn = document.querySelector( '.smcp-model-picker-btn[data-provider="' + providerId + '"]' );
				if ( providerBtn ) { providerBtn.textContent = m; }
			} );
			list.appendChild( item );
		} );
	}

	function closeAllPickers() {
		document.querySelectorAll( '.smcp-model-picker-dropdown' ).forEach( function ( d ) {
			d.style.display = 'none';
		} );
	}

	function togglePicker( target, providerId ) {
		var dropdown = document.querySelector( '.smcp-model-picker-dropdown[data-' + target + '="' + providerId + '"]' );
		if ( target === 'global' ) {
			dropdown = document.querySelector( '.smcp-model-picker-dropdown[data-target="global"]' );
		}
		if ( ! dropdown ) { return; }
		var isOpen = dropdown.style.display !== 'none';
		closeAllPickers();
		if ( ! isOpen ) {
			dropdown.style.display = '';
			// Focus the filter input
			var filter = dropdown.querySelector( '.smcp-model-picker-filter' );
			if ( filter ) { setTimeout( function () { filter.focus(); }, 50 ); }
		}
	}

	// Global model picker trigger
	var globalBtn = document.querySelector( '.smcp-model-picker-btn[data-target="global"]' );
	if ( globalBtn ) {
		globalBtn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			togglePicker( 'target', 'global' );
		} );
	}

	// Per-provider model picker triggers
	document.querySelectorAll( '.smcp-model-picker-btn[data-provider]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			var id = btn.dataset.provider;
			// Re-render with current models
			renderModelPicker( id, 'provider' );
			togglePicker( 'provider', id );
		} );
	} );

	// Filter inputs
	document.querySelectorAll( '.smcp-model-picker-filter' ).forEach( function ( filter ) {
		filter.addEventListener( 'input', function () {
			var q = this.value.toLowerCase();
			var target = this.dataset.target || 'provider';
			var providerId = this.dataset.provider || '';
			if ( target === 'global' ) { providerId = 'global'; }
			var list = this.closest( '.smcp-model-picker-dropdown' ).querySelector( '.smcp-model-picker-list' );
			if ( ! list ) { return; }
			Array.prototype.forEach.call( list.children, function ( item ) {
				var match = item.textContent.toLowerCase().indexOf( q ) !== -1;
				item.style.display = match ? '' : 'none';
			} );
		} );
	} );

	// Close dropdown on outside click
	document.addEventListener( 'click', function ( e ) {
		if ( ! e.target.closest( '.smcp-model-picker' ) ) {
			closeAllPickers();
		}
	} );

	// --- API Key masked display with Replace/Cancel ---

	function showKeyInput( id ) {
		var display = document.querySelector( '[data-key-display="' + id + '"]' );
		var inputWrap = document.querySelector( '[data-key-input="' + id + '"]' );
		if ( display ) { display.style.display = 'none'; }
		if ( inputWrap ) { inputWrap.style.display = ''; }
	}

	function hideKeyInput( id ) {
		var display = document.querySelector( '[data-key-display="' + id + '"]' );
		var inputWrap = document.querySelector( '[data-key-input="' + id + '"]' );
		if ( display ) { display.style.display = ''; }
		if ( inputWrap ) { inputWrap.style.display = 'none'; }
		var inp = keyInput( id );
		if ( inp ) { inp.value = ''; }
	}

	document.querySelectorAll( '.smcp-key-replace' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var id = btn.dataset.provider;
			showKeyInput( id );
			var cancel = document.querySelector( '.smcp-key-cancel[data-provider="' + id + '"]' );
			if ( cancel ) { cancel.style.display = ''; }
		} );
	} );

	document.querySelectorAll( '.smcp-key-cancel' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			hideKeyInput( btn.dataset.provider );
		} );
	} );

	// --- Fetch models ---

	function fetchModels( id ) {
		setMsg( id, i18n.fetchingModels || '' );
		api( 'settings/models?provider=' + encodeURIComponent( id ) + '&refresh=1' ).then( function ( res ) {
			providers[ id ] = providers[ id ] || {};
			providers[ id ].models = ( res.models || [] ).map( function ( m ) {
				return typeof m === 'string' ? m : ( m.id || '' );
			} ).filter( function ( m ) { return m; } );
			renderModelPicker( id, 'provider' );
			renderModelPicker( document.getElementById( 'smcp-global-provider' ).value, 'global' );
			setMsg( id, ( providers[ id ].models.length ? i18n.testOk : i18n.testFailed ) || '' );
		} ).catch( function ( err ) {
			setMsg( id, err.message || i18n.testFailed || '', 'error' );
		} );
	}

	document.querySelectorAll( '.smcp-fetch-models' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			fetchModels( btn.dataset.provider );
		} );
	} );

	// --- Test connection ---

	document.querySelectorAll( '.smcp-test-conn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var id = btn.dataset.provider;
			setMsg( id, i18n.testing || '' );

			var payload = { provider: id };
			var k = keyInput( id );
			if ( k && k.value ) { payload.api_key = k.value; }

			api( 'settings/test-connection', { method: 'POST', body: payload } ).then( function ( res ) {
				setMsg( id, res.success ? ( i18n.testOk || '' ) : ( res.message || i18n.testFailed || '' ), res.success ? 'success' : 'error' );
			} ).catch( function ( err ) {
				setMsg( id, err.message || i18n.testFailed || '', 'error' );
			} );
		} );
	} );

	// --- Save ---

	var saveBtn = document.getElementById( 'smcp-providers-save' );
	if ( saveBtn ) {
		saveBtn.addEventListener( 'click', function () {
			var apiKeys = {};
			var globalModelInput = document.getElementById( 'smcp-global-model' );
			var body = {
				provider: document.getElementById( 'smcp-global-provider' ).value,
				default_model: globalModelInput ? globalModelInput.value.trim() : '',
				api_keys: apiKeys
			};
			var customBaseUrl = '';

			Object.keys( providers ).forEach( function ( id ) {
				var k = keyInput( id );
				if ( k && k.value ) { apiKeys[ id ] = k.value; }
				var input = modelInput( id );
				body[ id + '_model' ] = ( input || {} ).value || '';
				if ( baseUrlInput( id ) ) { customBaseUrl = baseUrlInput( id ).value || ''; }
			} );

			if ( customBaseUrl ) { body.custom_base_url = customBaseUrl; }

			setStatus( i18n.saving || '' );
			api( 'settings', { method: 'POST', body: body } ).then( function ( res ) {
				setStatus( i18n.saved || '', 'success' );
				Object.keys( providers ).forEach( function ( id ) {
					var inp = keyInput( id );
					if ( inp ) { inp.value = ''; }
					if ( apiKeys[ id ] ) {
						hideKeyInput( id );
						var masked = apiKeys[ id ].substring( 0, 8 ) + '…' + apiKeys[ id ].slice( -4 );
						var display = document.querySelector( '[data-key-display="' + id + '"]' );
						if ( display ) {
							var code = display.querySelector( '.smcp-key-masked' );
							if ( code ) { code.textContent = masked; }
							display.style.display = '';
						}
						var badge = document.querySelector( '[data-key-badge="' + id + '"]' );
						if ( badge ) { badge.textContent = '✓ ' + ( i18n.keySaved || 'key saved (encrypted)' ); }
					}
				} );
			} ).catch( function ( err ) {
				setStatus( err.message || i18n.saveFailed || '', 'error' );
			} );
		} );
	}

	// --- Hydrate ---

	// When global provider changes, update its model picker.
	document.getElementById( 'smcp-global-provider' ).addEventListener( 'change', function () {
		var id = this.value;
		renderModelPicker( id, 'global' );
		// Auto-fetch models for the selected provider if not cached.
		if ( providers[ id ] && ! providers[ id ].models.length && providers[ id ].has_key ) {
			fetchModels( id );
		}
	} );

	// Hydrate model pickers from cached models.
	Object.keys( providers ).forEach( function ( id ) {
		var models = ( providers[ id ] && providers[ id ].models ) || [];
		if ( models.length ) {
			renderModelPicker( id, 'provider' );
		}
	} );

	// Hydrate global model picker.
	var globalProv = document.getElementById( 'smcp-global-provider' );
	if ( globalProv ) {
		renderModelPicker( globalProv.value, 'global' );
	}

	// Auto-fetch models for providers with a saved key but no cached models.
	Object.keys( providers ).forEach( function ( id ) {
		if ( providers[ id ].has_key && ( ! providers[ id ].models || ! providers[ id ].models.length ) ) {
			fetchModels( id );
		}
	} );
})();
