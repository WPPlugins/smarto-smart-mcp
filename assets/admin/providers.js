/* global smartMcpAdmin */
( function () {
	'use strict';

	var stateEl = document.getElementById( 'smartmcp-providers-state' );
	if ( ! stateEl ) {
		return;
	}

	var providers = JSON.parse( stateEl.dataset.providers || '{}' );
	var active = stateEl.dataset.active || Object.keys( providers )[ 0 ];
	var t = JSON.parse( stateEl.dataset.i18n || '{}' );
	var removeKeys = {};
	var dirty = false;

	var saveBtn = document.getElementById( 'smcp-providers-save' );
	var saveMsg = document.getElementById( 'smcp-providers-status' );
	var saveBar = document.getElementById( 'smcp-prov-savebar' );
	var activeModel = document.getElementById( 'smcp-active-model' );
	var readyEl = document.getElementById( 'smcp-prov-ready' );

	function q( sel ) {
		return document.querySelector( sel );
	}
	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text || '' ).replace( /%(\d)\$s|%s|%d/g, function ( m, n ) {
			return n ? args[ n - 1 ] : args[ i++ ];
		} );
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
			return r.json().catch( function () {
				return {};
			} ).then( function ( data ) {
				if ( ! r.ok ) {
					throw new Error( data.message || ( 'HTTP ' + r.status ) );
				}
				return data;
			} );
		} );
	}

	function keyInput( id ) {
		return q( '.smcp-prov-key[data-provider="' + id + '"]' );
	}
	function modelInput( id ) {
		return q( '.smcp-prov-model[data-provider="' + id + '"]' );
	}
	function baseUrlInput( id ) {
		return q( '.smcp-prov-base-url[data-provider="' + id + '"]' );
	}
	function typedKey( id ) {
		var k = keyInput( id );
		return k && ! k.closest( '[hidden]' ) ? k.value.trim() : '';
	}

	// A provider is usable with a saved key (not marked for removal) or a typed one;
	// the custom provider also needs a base URL.
	function isReady( id ) {
		var hasKey = ( providers[ id ].has_key && ! removeKeys[ id ] ) || '' !== typedKey( id );
		if ( 'custom' === id ) {
			var base = baseUrlInput( id );
			return !! ( base && base.value.trim() );
		}
		return hasKey;
	}

	function setMsg( id, text, cls ) {
		var m = q( '[data-msg="' + id + '"]' );
		if ( m ) {
			m.textContent = text || '';
			m.className = 'smcp-prov-msg' + ( cls ? ' is-' + cls : '' );
		}
	}

	function fillList( listId, models ) {
		var list = document.getElementById( listId );
		if ( ! list ) {
			return;
		}
		list.innerHTML = '';
		( models || [] ).forEach( function ( m ) {
			var o = document.createElement( 'option' );
			o.value = m;
			list.appendChild( o );
		} );
	}

	// ---------- Status everywhere.
	function render() {
		Object.keys( providers ).forEach( function ( id ) {
			var ready = isReady( id );
			var pill = q( '[data-pill="' + id + '"]' );
			if ( pill ) {
				var inUse = id === active;
				pill.textContent = inUse ? t.inUse : ( ready ? t.keySaved : t.notSetUp );
				pill.className = 'smcp-prov-pill ' + ( inUse ? 'is-active' : ( ready ? 'is-ok' : 'is-off' ) );
			}
			var tileStatus = q( '[data-tile-status="' + id + '"]' );
			if ( tileStatus ) {
				tileStatus.textContent = ready ? t.keySaved : t.notSetUp;
				tileStatus.className = 'smcp-prov-tile-status ' + ( ready ? 'is-ok' : 'is-off' );
			}
			var tile = q( '[data-tile="' + id + '"]' );
			if ( tile ) {
				tile.classList.toggle( 'is-selected', id === active );
			}
		} );

		var name = providers[ active ].name;
		var model = activeModel.value.trim();
		var cls = 'is-ok';
		var text;
		if ( ! isReady( active ) ) {
			cls = 'is-warn';
			text = 'custom' === active ? t.needsBaseUrl : fmt( t.needsKey, name );
		} else if ( ! model ) {
			cls = 'is-warn';
			text = fmt( t.readyNoModel, name );
		} else {
			text = fmt( t.ready, name, model );
		}
		readyEl.textContent = text;
		readyEl.className = 'smcp-prov-ready ' + cls;
	}

	function markDirty() {
		dirty = true;
		saveBar.classList.add( 'is-dirty' );
		saveMsg.textContent = t.unsaved;
		saveMsg.className = 'smcp-prov-savebar-msg';
		render();
	}

	// ---------- Active provider and its model.
	function selectActive( id ) {
		active = id;
		activeModel.value = providers[ id ].model || '';
		fillList( 'smcp-models-active', providers[ id ].models );
		render();
	}

	document.querySelectorAll( 'input[name="smcp-active-provider"]' ).forEach( function ( radio ) {
		radio.addEventListener( 'change', function () {
			selectActive( radio.value );
			markDirty();
			if ( ! providers[ radio.value ].models.length && providers[ radio.value ].has_key ) {
				refreshModels( radio.value );
			}
		} );
	} );

	// The model next to the provider and the model in the provider row are the same value.
	activeModel.addEventListener( 'input', function () {
		providers[ active ].model = activeModel.value.trim();
		var row = modelInput( active );
		if ( row ) {
			row.value = activeModel.value;
		}
		markDirty();
	} );

	document.querySelectorAll( '.smcp-prov-model' ).forEach( function ( input ) {
		var id = input.dataset.provider;
		input.value = providers[ id ].model || '';
		fillList( 'smcp-models-' + id, providers[ id ].models );
		input.addEventListener( 'input', function () {
			providers[ id ].model = input.value.trim();
			if ( id === active ) {
				activeModel.value = input.value;
			}
			markDirty();
		} );
	} );

	// ---------- Accordion.
	document.querySelectorAll( '.smcp-prov-item-head' ).forEach( function ( head ) {
		head.addEventListener( 'click', function () {
			var item = head.closest( '.smcp-prov-item' );
			var open = ! item.classList.contains( 'is-open' );
			item.classList.toggle( 'is-open', open );
			head.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
	} );

	// ---------- Keys.
	function showNewKey( id, show ) {
		var saved = q( '[data-key-saved="' + id + '"]' );
		var fresh = q( '[data-key-new="' + id + '"]' );
		if ( saved ) {
			saved.hidden = show;
		}
		if ( fresh ) {
			fresh.hidden = ! show;
		}
		if ( show && keyInput( id ) ) {
			keyInput( id ).focus();
		}
	}

	document.querySelectorAll( '[data-key-replace]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			showNewKey( btn.dataset.keyReplace, true );
		} );
	} );
	document.querySelectorAll( '[data-key-cancel]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var id = btn.dataset.keyCancel;
			keyInput( id ).value = '';
			showNewKey( id, false );
			render();
		} );
	} );
	document.querySelectorAll( '[data-key-remove]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var id = btn.dataset.keyRemove;
			if ( ! window.confirm( fmt( t.confirmRemove, providers[ id ].name ) ) ) {
				return;
			}
			removeKeys[ id ] = true;
			showNewKey( id, true );
			setMsg( id, t.removeMarked, 'warn' );
			markDirty();
		} );
	} );
	document.querySelectorAll( '[data-key-toggle]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var input = keyInput( btn.dataset.keyToggle );
			var show = 'password' === input.type;
			input.type = show ? 'text' : 'password';
			btn.textContent = show ? t.hide : t.show;
		} );
	} );
	document.querySelectorAll( '.smcp-prov-key, .smcp-prov-base-url' ).forEach( function ( input ) {
		input.addEventListener( 'input', markDirty );
	} );

	// ---------- Models and testing.
	function setModels( id, models ) {
		providers[ id ].models = ( models || [] ).map( function ( m ) {
			return 'string' === typeof m ? m : ( m && m.id ) || '';
		} ).filter( Boolean );
		fillList( 'smcp-models-' + id, providers[ id ].models );
		if ( id === active ) {
			fillList( 'smcp-models-active', providers[ id ].models );
		}
	}

	function refreshModels( id ) {
		if ( ! providers[ id ].has_key && 'custom' !== id ) {
			setMsg( id, t.needKeyFirst, 'warn' );
			return;
		}
		setMsg( id, t.refreshing );
		api( 'settings/models?provider=' + encodeURIComponent( id ) + '&refresh=1' ).then( function ( res ) {
			setModels( id, res.models );
			setMsg( id, providers[ id ].models.length ? fmt( t.refreshed, providers[ id ].models.length ) : t.noModels, providers[ id ].models.length ? 'ok' : 'error' );
		} ).catch( function ( err ) {
			setMsg( id, err.message, 'error' );
		} );
	}

	document.querySelectorAll( '[data-refresh]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			refreshModels( btn.dataset.refresh );
		} );
	} );

	document.querySelectorAll( '[data-test]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var id = btn.dataset.test;
			var payload = { provider: id };
			if ( typedKey( id ) ) {
				payload.api_key = typedKey( id );
			} else if ( ! providers[ id ].has_key && 'custom' !== id ) {
				setMsg( id, t.needKeyFirst, 'warn' );
				return;
			}
			if ( baseUrlInput( id ) && baseUrlInput( id ).value.trim() ) {
				payload.base_url = baseUrlInput( id ).value.trim();
			}
			setMsg( id, t.testing );
			btn.disabled = true;
			api( 'settings/test-connection', { method: 'POST', body: payload } ).then( function ( res ) {
				if ( res.success ) {
					setModels( id, res.models );
					setMsg( id, fmt( t.connected, providers[ id ].models.length ), 'ok' );
				} else {
					setMsg( id, res.message || t.noModels, 'error' );
				}
			} ).catch( function ( err ) {
				setMsg( id, err.message, 'error' );
			} ).then( function () {
				btn.disabled = false;
			} );
		} );
	} );

	// ---------- Save.
	saveBtn.addEventListener( 'click', function () {
		var apiKeys = {};
		var body = {
			provider: active,
			// One model for the provider in use, kept in both places so every code path agrees.
			default_model: activeModel.value.trim(),
			api_keys: apiKeys,
			remove_api_keys: Object.keys( removeKeys )
		};
		Object.keys( providers ).forEach( function ( id ) {
			if ( typedKey( id ) ) {
				apiKeys[ id ] = typedKey( id );
			}
			body[ id + '_model' ] = providers[ id ].model || '';
			if ( baseUrlInput( id ) ) {
				body.custom_base_url = baseUrlInput( id ).value.trim();
			}
		} );
		body[ active + '_model' ] = body.default_model;

		saveBtn.disabled = true;
		saveMsg.textContent = t.saving;
		api( 'settings', { method: 'POST', body: body } ).then( function () {
			Object.keys( providers ).forEach( function ( id ) {
				if ( apiKeys[ id ] ) {
					providers[ id ].has_key = true;
					var code = q( '[data-key-saved="' + id + '"] code' );
					if ( code ) {
						code.textContent = apiKeys[ id ].substring( 0, 6 ) + '…' + apiKeys[ id ].slice( -4 );
					}
					keyInput( id ).value = '';
					showNewKey( id, false );
					if ( ! providers[ id ].models.length ) {
						refreshModels( id );
					}
				} else if ( removeKeys[ id ] ) {
					providers[ id ].has_key = false;
					setMsg( id, '' );
				}
			} );
			removeKeys = {};
			dirty = false;
			saveBar.classList.remove( 'is-dirty' );
			saveMsg.textContent = t.saved;
			saveMsg.className = 'smcp-prov-savebar-msg is-ok';
			render();
		} ).catch( function ( err ) {
			saveMsg.textContent = err.message || t.saveFailed;
			saveMsg.className = 'smcp-prov-savebar-msg is-error';
		} ).then( function () {
			saveBtn.disabled = false;
		} );
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	// ---------- Start.
	selectActive( active );
	Object.keys( providers ).forEach( function ( id ) {
		if ( providers[ id ].has_key && ! providers[ id ].models.length ) {
			refreshModels( id );
		}
	} );

	// ?provider= (from the Connect page): bring that provider's card into view.
	var focused = document.querySelector( '.smcp-prov-item[data-focus]' );
	if ( focused ) {
		focused.scrollIntoView( { block: 'center' } );
		var keyInput = focused.querySelector( '.smcp-prov-key' );
		if ( keyInput && ! keyInput.closest( '[hidden]' ) ) { keyInput.focus( { preventScroll: true } ); }
	}
} )();
