/* global smartMcpAdmin */
( function () {
	'use strict';

	var stateEl = document.getElementById( 'smartmcp-settings-state' );
	if ( ! stateEl ) {
		return;
	}

	var state = JSON.parse( stateEl.dataset.settings || '{}' );
	var t = JSON.parse( stateEl.dataset.i18n || '{}' );
	var statusEl = document.getElementById( 'smcp-save-status' );
	var saveBar = document.getElementById( 'smcp-settings-savebar' );
	var critical = document.getElementById( 'smcp-allow-critical' );
	var listEl = document.getElementById( 'smcp-approvals-list' );
	var dirty = false;

	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text || '' ).replace( /%(\d)\$s|%s/g, function ( m, n ) {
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

	function policy() {
		var checked = document.querySelector( 'input[name="smcp-permission-policy"]:checked' );
		return checked ? checked.value : 'standard';
	}

	function setStatus( text, cls ) {
		statusEl.textContent = text || '';
		statusEl.className = 'smcp-prov-savebar-msg' + ( cls ? ' is-' + cls : '' );
	}

	// Keep the "Where these settings apply" table in step with the form.
	function syncScope() {
		var label = ( state.policy_labels || {} )[ policy() ] || policy();
		document.querySelectorAll( '[data-scope-policy], [data-scope-policy-follow]' ).forEach( function ( td ) {
			if ( td.hasAttribute( 'data-scope-policy' ) ) {
				td.textContent = label;
			}
		} );
		document.querySelectorAll( '[data-scope-critical]' ).forEach( function ( td ) {
			td.textContent = critical.checked ? state.on : state.off;
		} );
	}

	function markDirty() {
		dirty = true;
		saveBar.classList.add( 'is-dirty' );
		setStatus( t.unsaved );
		document.querySelectorAll( '.smcp-policy' ).forEach( function ( card ) {
			card.classList.toggle( 'is-selected', card.querySelector( 'input' ).checked );
		} );
		syncScope();
	}

	document.querySelectorAll( 'input[name="smcp-permission-policy"]' ).forEach( function ( radio ) {
		radio.addEventListener( 'change', markDirty );
	} );
	// The policy cards and critical switch moved to the Tools page; this only runs where they still show.
	if ( critical ) {
		critical.addEventListener( 'change', markDirty );
	}

	// Link rules per content type.
	var linksSave = document.getElementById( 'smcp-links-save' );
	if ( linksSave ) {
		var linksStatus = document.getElementById( 'smcp-links-status' );
		document.querySelectorAll( '[data-link-kind]' ).forEach( function ( box ) {
			box.addEventListener( 'change', function () {
				linksStatus.textContent = t.unsaved;
				linksStatus.className = 'smcp-prov-savebar-msg';
			} );
		} );
		linksSave.addEventListener( 'click', function () {
			var policy = {};
			document.querySelectorAll( '[data-link-type]' ).forEach( function ( row ) {
				policy[ row.dataset.linkType ] = {
					internal: row.querySelector( '[data-link-kind="internal"]' ).checked ? 1 : 0,
					external: row.querySelector( '[data-link-kind="external"]' ).checked ? 1 : 0
				};
			} );
			linksSave.disabled = true;
			linksStatus.textContent = t.saving;
			api( 'settings', { method: 'POST', body: { link_policy: policy } } ).then( function () {
				linksStatus.textContent = t.saved;
				linksStatus.className = 'smcp-prov-savebar-msg is-ok';
			} ).catch( function ( err ) {
				linksStatus.textContent = err.message || t.saveFailed;
				linksStatus.className = 'smcp-prov-savebar-msg is-error';
			} ).then( function () {
				linksSave.disabled = false;
			} );
		} );
	}

	// Pixabay key for the image search: checked with Pixabay and stored encrypted on the server.
	var pixabayInput = document.getElementById( 'smcp-pixabay-key' );
	if ( pixabayInput ) {
		var pixabaySaved = document.getElementById( 'smcp-pixabay-saved' );
		var pixabayNew = document.getElementById( 'smcp-pixabay-new' );
		var pixabayStatus = document.getElementById( 'smcp-pixabay-status' );
		var pixabayToggle = document.getElementById( 'smcp-pixabay-toggle' );

		var pixabayMsg = function ( text, cls ) {
			pixabayStatus.textContent = text || '';
			pixabayStatus.className = 'smcp-prov-msg' + ( cls ? ' is-' + cls : '' );
		};
		var pixabaySend = function ( body, btn, okText ) {
			btn.disabled = true;
			api( 'settings', { method: 'POST', body: body } ).then( function () {
				pixabayMsg( okText, 'ok' );
				window.setTimeout( function () {
					window.location.reload();
				}, 700 );
			} ).catch( function ( err ) {
				pixabayMsg( err.message || t.saveFailed, 'error' );
				btn.disabled = false;
			} );
		};

		document.getElementById( 'smcp-pixabay-save' ).addEventListener( 'click', function () {
			var key = pixabayInput.value.trim();
			if ( ! key ) {
				pixabayMsg( t.keyEmpty, 'warn' );
				pixabayInput.focus();
				return;
			}
			pixabayMsg( t.keyChecking );
			pixabaySend( { api_keys: { pixabay: key } }, this, t.keySaved );
		} );
		pixabayInput.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				document.getElementById( 'smcp-pixabay-save' ).click();
			}
		} );
		pixabayToggle.addEventListener( 'click', function () {
			var hidden = 'password' === pixabayInput.type;
			pixabayInput.type = hidden ? 'text' : 'password';
			pixabayToggle.textContent = hidden ? t.hide : t.show;
		} );

		var replaceBtn = document.getElementById( 'smcp-pixabay-replace' );
		if ( replaceBtn ) {
			replaceBtn.addEventListener( 'click', function () {
				pixabaySaved.hidden = true;
				pixabayNew.hidden = false;
				pixabayInput.focus();
			} );
		}
		var cancelBtn = document.getElementById( 'smcp-pixabay-cancel' );
		if ( cancelBtn ) {
			cancelBtn.addEventListener( 'click', function () {
				pixabayInput.value = '';
				pixabayNew.hidden = true;
				pixabaySaved.hidden = false;
			} );
		}
		var removeBtn = document.getElementById( 'smcp-pixabay-remove' );
		if ( removeBtn ) {
			removeBtn.addEventListener( 'click', function () {
				if ( window.confirm( t.keyConfirm ) ) {
					pixabaySend( { remove_api_keys: [ 'pixabay' ] }, this, t.keyRemoved );
				}
			} );
		}
	}

	var saveBtn = document.getElementById( 'smcp-save' );
	if ( saveBtn ) {
		saveBtn.addEventListener( 'click', function () {
			var btn = this;
			btn.disabled = true;
			setStatus( t.saving );
			api( 'settings', {
				method: 'POST',
				body: { permission_policy: policy(), allow_critical: critical.checked ? 1 : 0 }
			} ).then( function () {
				dirty = false;
				saveBar.classList.remove( 'is-dirty' );
				setStatus( t.saved, 'ok' );
			} ).catch( function ( err ) {
				setStatus( err.message || t.saveFailed, 'error' );
			} ).then( function () {
				btn.disabled = false;
			} );
		} );
	}

	// Cards that save a few settings with one button: data-save-settings lists the
	// setting names, and each field carries data-setting with its name.
	document.querySelectorAll( '[data-save-settings]' ).forEach( function ( btn ) {
		var card = btn.closest( '.smcp-card' );
		var msg = card.querySelector( '.smcp-prov-savebar-msg' );
		var names = btn.getAttribute( 'data-save-settings' ).split( ',' );
		btn.addEventListener( 'click', function () {
			var body = {};
			names.forEach( function ( name ) {
				var field = card.querySelector( '[data-setting="' + name + '"]' );
				if ( field ) {
					body[ name ] = field.value;
				}
			} );
			btn.disabled = true;
			msg.className = 'smcp-prov-savebar-msg';
			msg.textContent = t.saving;
			api( 'settings', { method: 'POST', body: body } ).then( function ( res ) {
				msg.className = 'smcp-prov-savebar-msg is-ok';
				msg.textContent = t.saved;
				// Show the list as stored: one entry per line, duplicates removed.
				var list = card.querySelector( '[data-setting="mcp_ip_allowlist"]' );
				if ( list && res && res.settings && 'string' === typeof res.settings.mcp_ip_allowlist ) {
					list.value = res.settings.mcp_ip_allowlist;
				}
			} ).catch( function ( err ) {
				msg.className = 'smcp-prov-savebar-msg is-error';
				msg.textContent = err.message || t.saveFailed;
			} ).then( function () {
				btn.disabled = false;
			} );
		} );
	} );

	window.addEventListener( 'beforeunload', function ( e ) {
		if ( dirty ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	// ---------- Approvals.
	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( undefined !== text ) {
			node.textContent = text;
		}
		return node;
	}

	function renderApprovals( items ) {
		// Expired requests can no longer be approved, so they are not shown.
		items = items.filter( function ( item ) {
			return ! item.expired;
		} );
		listEl.innerHTML = '';
		if ( ! items.length ) {
			listEl.appendChild( el( 'p', 'smcp-approvals-empty', t.none ) );
			return;
		}
		items.forEach( function ( item ) {
			var row = el( 'div', 'smcp-approval' );
			var info = el( 'div', 'smcp-approval-info' );
			var title = el( 'strong', 'smcp-approval-tool', item.tool );
			info.appendChild( title );
			if ( item.expired ) {
				title.appendChild( el( 'span', 'smcp-approval-expired', t.expired ) );
			}
			info.appendChild( el( 'span', 'smcp-approval-meta', fmt( t.requestedBy, item.user_name || ( '#' + item.user_id ), item.requested ) ) );
			var details = el( 'details', 'smcp-approval-details' );
			details.appendChild( el( 'summary', '', t.details ) );
			details.appendChild( el( 'pre', '', JSON.stringify( item.parameters || {}, null, 2 ) ) );
			info.appendChild( details );

			var actions = el( 'div', 'smcp-approval-actions' );
			var msg = el( 'span', 'smcp-approval-msg' );
			var approve = el( 'button', 'smcp-btn smcp-btn-primary smcp-btn-sm', t.approve );
			var deny = el( 'button', 'smcp-btn smcp-btn-secondary smcp-btn-sm', t.deny );
			approve.type = 'button';
			deny.type = 'button';
			approve.disabled = !! item.expired;
			[ [ approve, 'approved' ], [ deny, 'rejected' ] ].forEach( function ( pair ) {
				pair[ 0 ].addEventListener( 'click', function () {
					approve.disabled = true;
					deny.disabled = true;
					api( 'approvals/' + item.id + '/decide', { method: 'POST', body: { decision: pair[ 1 ] } } ).then( function ( res ) {
						if ( 'rejected' === pair[ 1 ] ) {
							msg.textContent = t.denied;
						} else if ( res.blocked || ( res.result && ! res.result.success ) ) {
							msg.textContent = fmt( t.approvedErr, res.message || ( res.result && res.result.error ) || '' );
							msg.className = 'smcp-approval-msg is-error';
						} else {
							msg.textContent = t.approved;
							msg.className = 'smcp-approval-msg is-ok';
						}
						row.classList.add( 'is-done' );
					} ).catch( function ( err ) {
						msg.textContent = err.message;
						msg.className = 'smcp-approval-msg is-error';
						approve.disabled = false;
						deny.disabled = false;
					} );
				} );
			} );
			actions.appendChild( msg );
			actions.appendChild( deny );
			actions.appendChild( approve );

			row.appendChild( info );
			row.appendChild( actions );
			listEl.appendChild( row );
		} );
	}

	function loadApprovals() {
		listEl.textContent = t.loading;
		api( 'approvals?status=pending' ).then( function ( res ) {
			renderApprovals( res.approvals || [] );
		} ).catch( function () {
			listEl.textContent = t.loadFailed;
		} );
	}

	if ( listEl ) {
		loadApprovals();
	}
} )();
