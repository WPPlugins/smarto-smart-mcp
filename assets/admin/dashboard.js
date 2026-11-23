/* Smart MCP Dashboard: site check, approvals, pause switch and copy buttons. */
( function () {
	'use strict';

	var cfg = window.smartMcpAdmin || {};
	var T = ( window.smcpDash && window.smcpDash.i18n ) || {};
	var connectUrl = ( window.smcpDash && window.smcpDash.connectUrl ) || '';
	var lastChecks = [];

	function el( id ) {
		return document.getElementById( id );
	}

	function make( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text !== undefined ) {
			node.textContent = text;
		}
		return node;
	}

	function fmt( str ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( str ).replace( /%(\d+\$)?[sd]/g, function ( m, pos ) {
			return pos ? args[ parseInt( pos, 10 ) - 1 ] : args[ i++ ];
		} );
	}

	function api( path, options ) {
		options = options || {};
		options.headers = { 'X-WP-Nonce': cfg.nonce };
		if ( options.body ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( options.body );
		}
		return fetch( cfg.restUrl + path, options ).then( function ( r ) {
			return r.json().catch( function () { return {}; } ).then( function ( data ) {
				if ( ! r.ok ) {
					throw new Error( data.message || ( 'HTTP ' + r.status ) );
				}
				return data;
			} );
		} );
	}

	function flash( id, text ) {
		var box = el( id );
		if ( ! box ) {
			return;
		}
		box.textContent = text;
		window.setTimeout( function () { box.textContent = ''; }, 3000 );
	}

	function copyWithSelection( text ) {
		var area = make( 'textarea' );
		area.value = text;
		area.setAttribute( 'readonly', '' );
		area.style.position = 'fixed';
		area.style.top = '0';
		area.style.left = '-9999px';
		area.style.opacity = '0';
		document.body.appendChild( area );
		area.select();
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( err ) {
			ok = false;
		}
		document.body.removeChild( area );
		return ok;
	}

	function copy( text, msgId ) {
		var report = function ( ok ) { flash( msgId, ok ? T.copied : T.copyFailed ); };
		var fallback = function () { report( copyWithSelection( text ) ); };
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( text ).then( function () { report( true ); }, fallback );
			return;
		}
		fallback();
	}

	// Site check.
	function loadChecks() {
		var summary = el( 'smcp-dash-checks-summary' );
		var list = el( 'smcp-dash-checks' );
		if ( ! summary || ! list ) {
			return Promise.resolve();
		}
		if ( ! summary.dataset.loading ) {
			summary.dataset.loading = summary.textContent;
		}
		summary.className = 'smcp-dash-badge is-loading';
		summary.textContent = summary.dataset.loading;
		return api( 'connect/checks' ).then( function ( res ) {
			lastChecks = res.checks || [];
			list.textContent = '';
			var review = 0;
			lastChecks.forEach( function ( check ) {
				if ( 'warn' === check.status || 'fail' === check.status ) {
					review++;
				}
				var li = make( 'li' );
				li.appendChild( make( 'span', 'smcp-dash-dot is-' + check.status ) );
				var body = make( 'div' );
				body.appendChild( make( 'strong', '', check.label ) );
				body.appendChild( make( 'span', 'smcp-dash-muted', check.text ) );
				var fixUrl = check.link || ( ( check.fix || 'warn' === check.status || 'fail' === check.status ) ? connectUrl : '' );
				if ( fixUrl ) {
					var a = make( 'a', '', T.fixIt );
					a.href = fixUrl;
					body.appendChild( a );
				}
				li.appendChild( body );
				list.appendChild( li );
			} );
			summary.textContent = 0 === review ? T.allOk : ( 1 === review ? T.one : fmt( T.some, review ) );
			summary.className = 'smcp-dash-badge ' + ( 0 === review ? 'is-ok' : 'is-warn' );
		} ).catch( function () {
			summary.textContent = T.failed;
			summary.className = 'smcp-dash-badge is-fail';
		} );
	}

	// Approvals.
	function loadApprovals( onError ) {
		var box = el( 'smcp-dash-approvals' );
		var card = el( 'smcp-dash-approvals-card' );
		if ( ! box || ! card ) {
			return;
		}
		api( 'approvals?status=pending' ).then( function ( res ) {
			var items = ( res.approvals || [] ).filter( function ( item ) { return ! item.expired; } );
			box.textContent = '';
			card.hidden = 0 === items.length;
			items.forEach( function ( item ) {
				var row = make( 'div', 'smcp-dash-approval' );
				var info = make( 'div' );
				info.appendChild( make( 'strong', '', item.tool ) );
				info.appendChild( make( 'span', 'smcp-dash-muted', fmt( T.requested, item.user_name || ( '#' + item.user_id ), item.requested ) ) );
				var details = make( 'details', 'smcp-dash-details' );
				details.appendChild( make( 'summary', '', T.details ) );
				details.appendChild( make( 'pre', '', JSON.stringify( item.parameters || {}, null, 2 ) ) );
				info.appendChild( details );
				var actions = make( 'div', 'smcp-dash-actions' );
				var msg = make( 'span', 'smcp-dash-msg' );
				[ [ T.approve, 'approved', 'smcp-btn smcp-btn-primary smcp-btn-sm', T.approveLabel ], [ T.deny, 'rejected', 'smcp-btn smcp-btn-secondary smcp-btn-sm', T.denyLabel ] ].forEach( function ( def ) {
					var btn = make( 'button', def[ 2 ], def[ 0 ] );
					btn.type = 'button';
					btn.setAttribute( 'aria-label', fmt( def[ 3 ], item.tool ) );
					btn.addEventListener( 'click', function () {
						actions.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = true; } );
						api( 'approvals/' + item.id + '/decide', { method: 'POST', body: { decision: def[ 1 ] } } ).then( function ( res ) {
							res = res || {};
							var failed = 'approved' === def[ 1 ] && ( res.blocked || ( res.result && false === res.result.success ) );
							if ( failed ) {
								msg.textContent = fmt( T.approvedErr, res.message || ( res.result && res.result.error ) || '' );
							} else {
								msg.textContent = 'approved' === def[ 1 ] ? T.approved : T.denied;
							}
							window.setTimeout( function () {
								loadApprovals( function ( err ) {
									msg.textContent = fmt( T.reloadFailed, err.message );
								} );
							}, failed ? 4000 : 1500 );
						} ).catch( function ( err ) {
							msg.textContent = err.message;
							actions.querySelectorAll( 'button' ).forEach( function ( b ) { b.disabled = false; } );
						} );
					} );
					actions.appendChild( btn );
				} );
				actions.appendChild( msg );
				row.appendChild( info );
				row.appendChild( actions );
				box.appendChild( row );
			} );
		} ).catch( function ( err ) {
			if ( 'function' === typeof onError ) {
				onError( err );
			}
		} );
	}

	// Pause switch.
	function bindPower() {
		var box = el( 'smcp-dash-power' );
		if ( ! box ) {
			return;
		}
		box.addEventListener( 'change', function () {
			if ( ! box.checked && ! window.confirm( T.confirmOff ) ) {
				box.checked = true;
				return;
			}
			var msg = el( 'smcp-dash-power-msg' );
			msg.textContent = T.saving;
			box.disabled = true;
			api( 'settings', { method: 'POST', body: { mcp_enabled: box.checked ? 1 : 0 } } ).then( function () {
				flash( 'smcp-dash-power-msg', box.checked ? T.resumed : T.paused );
				var hero = el( 'smcp-dash-hero' );
				if ( hero ) {
					hero.className = 'smcp-dash-hero ' + ( box.checked ? 'is-on' : 'is-off' );
				}
				if ( el( 'smcp-dash-hero-state' ) ) {
					el( 'smcp-dash-hero-state' ).textContent = box.checked ? T.pillOn : T.pillPaused;
				}
				var pill = document.querySelector( '.smcp-gh-pill[data-smcp-pill="access"]' );
				if ( pill ) {
					pill.className = 'smcp-gh-pill is-' + ( box.checked ? 'ok' : 'off' );
					pill.textContent = '';
					var dot = make( 'span', 'smcp-gh-dot' );
					dot.setAttribute( 'aria-hidden', 'true' );
					pill.appendChild( dot );
					pill.appendChild( document.createTextNode( box.checked ? T.pillOn : T.pillPaused ) );
				}
				loadChecks();
			} ).catch( function () {
				box.checked = ! box.checked;
				flash( 'smcp-dash-power-msg', T.saveFailed );
			} ).then( function () {
				box.disabled = false;
			} );
		} );
	}

	function bindCopy() {
		var sys = el( 'smcp-dash-sysinfo' );
		var url = el( 'smcp-dash-mcp-url' );
		if ( el( 'smcp-dash-copy-url' ) && url ) {
			el( 'smcp-dash-copy-url' ).addEventListener( 'click', function () { copy( url.textContent, 'smcp-dash-url-msg' ); } );
		}
		if ( el( 'smcp-dash-copy-sysinfo' ) && sys ) {
			el( 'smcp-dash-copy-sysinfo' ).addEventListener( 'click', function () { copy( sys.value, 'smcp-dash-copy-msg' ); } );
		}
		if ( el( 'smcp-dash-copy-prompt' ) && sys ) {
			el( 'smcp-dash-copy-prompt' ).addEventListener( 'click', function () {
				var build = function () {
					var checks = lastChecks.map( function ( c ) { return '- ' + c.label + ': ' + c.status + '. ' + c.text; } ).join( '\n' );
					copy( fmt( T.prompt, checks, sys.value ), 'smcp-dash-copy-msg' );
				};
				if ( lastChecks.length ) {
					build();
				} else {
					loadChecks().then( build );
				}
			} );
		}
		if ( el( 'smcp-dash-rerun' ) ) {
			el( 'smcp-dash-rerun' ).addEventListener( 'click', function () { loadChecks(); } );
		}
	}

	// "Next up": hide a first-call card for good.
	function bindNextUp() {
		Array.prototype.forEach.call( document.querySelectorAll( '[data-dismiss-first-call]' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				btn.disabled = true;
				api( 'setup/dismiss-first-call', { method: 'POST', body: { id: btn.getAttribute( 'data-dismiss-first-call' ) } } ).then( function () {
					var row = btn.closest( '.smcp-dash-nextup-row' );
					var card = el( 'smcp-dash-nextup' );
					if ( row ) {
						row.parentNode.removeChild( row );
					}
					if ( card && ! card.querySelector( '.smcp-dash-nextup-row' ) ) {
						card.parentNode.removeChild( card );
					}
				} ).catch( function () {
					btn.disabled = false;
				} );
			} );
		} );
	}

	bindPower();
	bindCopy();
	bindNextUp();
	loadChecks();
	loadApprovals();
}() );
