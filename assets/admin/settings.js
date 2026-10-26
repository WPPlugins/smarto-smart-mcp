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
	critical.addEventListener( 'change', markDirty );

	document.getElementById( 'smcp-save' ).addEventListener( 'click', function () {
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
