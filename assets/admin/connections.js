/**
 * Smart MCP Connections: API keys and browser sign-in connections with their
 * access, pause, expiry and the account a key works as, plus the browser
 * sign-in settings card. connect.js loads the lists and hands every change to
 * window.smcpConnections.render(), so the wizard and this tab stay in step.
 */
( function () {
	'use strict';

	var root = document.getElementById( 'smcp-cx-connected' );
	if ( ! root ) {
		return;
	}

	var data = window.smcpConnectionsData || {};
	var T = data.i18n || {};
	var LEGACY = 'earlier';
	var LEVELS = [ 'full', 'read', 'editor', 'custom' ];
	var EXPIRY_DAYS = [ '7', '30', '60', '90' ];

	var state = { keys: [], oauth: [], users: [], def: null, loaded: false };
	var areas = null;
	var areasRequest = null;
	var renaming = '';
	var keysDirty = false;
	var query = '';
	var appLabels = readAppLabels();
	var layer = null;
	var drawer = null;
	var modal = null;

	var LOCALE = data.locale || document.documentElement.lang || undefined;
	var rtf = null;
	try {
		rtf = new Intl.RelativeTimeFormat( LOCALE, { numeric: 'auto' } );
	} catch ( e ) {
		rtf = null;
	}

	/* Helpers */

	function el( id ) {
		return document.getElementById( id );
	}

	// Safe value for a [data-id="..."] selector.
	function cssId( id ) {
		id = String( id );
		return window.CSS && 'function' === typeof window.CSS.escape ? window.CSS.escape( id ) : id.replace( /["\\]/g, '' );
	}

	function make( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = String( text );
		}
		return node;
	}

	function icon( name ) {
		var span = make( 'span', 'dashicons dashicons-' + name );
		span.setAttribute( 'aria-hidden', 'true' );
		return span;
	}

	function button( cls, text, act, id, label ) {
		var b = make( 'button', cls );
		b.type = 'button';
		if ( text ) {
			b.appendChild( document.createTextNode( text ) );
		}
		if ( act ) {
			b.dataset.act = act;
		}
		if ( undefined !== id ) {
			b.dataset.id = String( id );
		}
		if ( label ) {
			b.setAttribute( 'aria-label', label );
		}
		return b;
	}

	// sprintf for %s, %d and numbered %1$s placeholders.
	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var i = 0;
		return String( text || '' ).replace( /%(\d+\$)?[sd]/g, function ( m, n ) {
			var v = n ? args[ parseInt( n, 10 ) - 1 ] : args[ i++ ];
			return undefined === v ? '' : String( v );
		} );
	}

	function api( path, options ) {
		options = options || {};
		options.headers = { 'X-WP-Nonce': data.nonce };
		if ( options.body ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( options.body );
		}
		return fetch( data.restUrl + path, options ).then( function ( r ) {
			return r.json().catch( function () { return {}; } ).then( function ( res ) {
				if ( ! r.ok ) {
					throw new Error( res.message || ( 'HTTP ' + r.status ) );
				}
				return res;
			} );
		} );
	}

	function now() {
		return Math.floor( Date.now() / 1000 );
	}

	function readAppLabels() {
		var out = {};
		var stateEl = el( 'smartmcp-connect-state' );
		var list = [];
		try {
			list = JSON.parse( ( stateEl && stateEl.dataset.apps ) || '[]' );
		} catch ( e ) {
			list = [];
		}
		list.forEach( function ( a ) {
			out[ a.id ] = a.label;
		} );
		return out;
	}

	function dateText( time ) {
		var d = new Date( time * 1000 );
		try {
			return d.toLocaleDateString( LOCALE, { year: 'numeric', month: 'short', day: 'numeric' } );
		} catch ( e ) {
			return d.toLocaleDateString();
		}
	}

	function dateTimeText( time ) {
		var d = new Date( time * 1000 );
		try {
			return d.toLocaleString( LOCALE, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' } );
		} catch ( e ) {
			return d.toLocaleString();
		}
	}

	// "3 minutes ago", "in 5 days", or a date when the browser cannot say it.
	function relative( time ) {
		var diff = time - now();
		var abs = Math.abs( diff );
		var units = [ [ 'year', 31536000 ], [ 'month', 2592000 ], [ 'week', 604800 ], [ 'day', 86400 ], [ 'hour', 3600 ], [ 'minute', 60 ] ];
		if ( diff <= 0 && abs < 60 ) {
			return T.justNow;
		}
		if ( ! rtf ) {
			return dateText( time );
		}
		for ( var i = 0; i < units.length; i++ ) {
			if ( abs >= units[ i ][ 1 ] || 'minute' === units[ i ][ 0 ] ) {
				return rtf.format( Math.round( diff / units[ i ][ 1 ] ) || ( diff < 0 ? -1 : 1 ), units[ i ][ 0 ] );
			}
		}
		return dateText( time );
	}

	function initials( label ) {
		var words = String( label || '' ).replace( /\(.*?\)/g, ' ' ).replace( /[^\p{L}\p{N}\s]/gu, ' ' ).trim().split( /\s+/ ).filter( Boolean );
		if ( ! words.length ) {
			return '?';
		}
		return ( words[ 1 ] ? words[ 0 ].charAt( 0 ) + words[ 1 ].charAt( 0 ) : words[ 0 ].slice( 0, 2 ) ).toUpperCase();
	}

	function tone( seed ) {
		var h = 0;
		String( seed || '' ).split( '' ).forEach( function ( c ) {
			h = ( ( h * 31 ) + c.charCodeAt( 0 ) ) % 9973;
		} );
		return h % 6;
	}

	function showTab( id ) {
		if ( 'function' === typeof window.smartMcpShowTab ) {
			window.smartMcpShowTab( id, true );
		}
	}

	function cloneAreas( list ) {
		var out = {};
		if ( list && 'object' === typeof list && ! Array.isArray( list ) ) {
			Object.keys( list ).forEach( function ( k ) {
				out[ k ] = { read: !! list[ k ].read, write: !! list[ k ].write };
			} );
		}
		return out;
	}

	/* Data */

	function isLegacy( k ) {
		return LEGACY === k.id;
	}

	function keyStatus( k ) {
		if ( k.paused || 'paused' === k.status ) {
			return 'paused';
		}
		if ( 'expired' === k.status || ( k.expires > 0 && k.expires <= now() ) ) {
			return 'expired';
		}
		return k.user_invalid ? 'account' : 'active';
	}

	function keyById( id ) {
		return state.keys.filter( function ( k ) { return String( k.id ) === String( id ); } )[ 0 ] || null;
	}

	function oauthById( id ) {
		return state.oauth.filter( function ( c ) { return String( c.id ) === String( id ); } )[ 0 ] || null;
	}

	function appName( k ) {
		if ( isLegacy( k ) ) {
			return T.anyApp;
		}
		return appLabels[ k.app ] || T.otherApp;
	}

	function oauthName( c ) {
		return c.name || T.browserApp;
	}

	function siteAccountText() {
		return state.def && state.def.name ? fmt( T.siteAccountNamed, state.def.name ) : T.siteAccount;
	}

	function worksAsText( k ) {
		if ( k.user > 0 ) {
			return k.user_name || T.unknownAccount;
		}
		return siteAccountText();
	}

	function expiryText( k ) {
		if ( ! k.expires ) {
			return T.neverExpires;
		}
		if ( k.expires <= now() ) {
			return fmt( T.expiredRel, relative( k.expires ) );
		}
		if ( k.expires - now() < 30 * 86400 ) {
			return fmt( T.expiresRel, relative( k.expires ) );
		}
		return fmt( T.expiresOn, dateText( k.expires ) );
	}

	function accessOf( item ) {
		var a = item.access || {};
		var level = LEVELS.indexOf( a.level ) === -1 ? 'full' : a.level;
		return { level: level, label: a.label || T[ 'level_' + level ], areas: cloneAreas( a.areas ), connection: a.connection || '' };
	}

	function loadAreas() {
		if ( areas ) {
			return Promise.resolve( areas );
		}
		if ( ! areasRequest ) {
			areasRequest = api( 'connect/access/areas' ).then( function ( res ) {
				areas = res.areas || [];
				return areas;
			} ).catch( function ( err ) {
				areasRequest = null;
				throw err;
			} );
		}
		return areasRequest;
	}

	/* Hand-over with connect.js, which keeps the wizard's copy of the lists. */

	function sync( res ) {
		if ( window.smartMcpConnect && 'function' === typeof window.smartMcpConnect.lists ) {
			window.smartMcpConnect.lists( res );
		} else {
			render( res );
		}
	}

	function render( res ) {
		res = res || {};
		if ( Array.isArray( res.keys ) ) {
			state.keys = res.keys;
		}
		if ( Array.isArray( res.oauth ) ) {
			state.oauth = res.oauth;
		}
		if ( Array.isArray( res.users ) ) {
			state.users = res.users;
		}
		if ( res['default'] ) {
			state.def = res['default'];
		}
		state.loaded = true;
		// Nothing connected: one clear empty state instead of two empty lists.
		var none = ! state.keys.length && ! state.oauth.length;
		var hero = el( 'smcp-cx-hero-empty' );
		if ( hero ) {
			hero.hidden = ! none;
			root.hidden = none;
		}
		if ( renaming ) {
			keysDirty = true;
		} else {
			drawKeys();
		}
		drawOauth();
	}

	function fail( err ) {
		if ( state.loaded ) {
			return;
		}
		[ 'smcp-conn-keys', 'smcp-conn-oauth' ].forEach( function ( id ) {
			var box = el( id );
			box.textContent = '';
			box.setAttribute( 'aria-busy', 'false' );
			var wrap = make( 'div', 'smcp-conn-empty is-error' );
			wrap.appendChild( make( 'p', '', fmt( T.loadFailed, err && err.message ? err.message : '' ) ) );
			wrap.appendChild( button( 'smcp-dash-btn is-ghost is-sm', T.retry, 'retry' ) );
			box.appendChild( wrap );
		} );
	}

	function retry() {
		api( 'connect/keys' ).then( sync ).catch( function ( err ) {
			toast( fmt( T.loadFailed, err.message ), { tone: 'error' } );
		} );
	}

	/* Lists */

	function badge( cls, text ) {
		return make( 'span', 'smcp-dash-badge ' + cls, text );
	}

	function statusBadge( k ) {
		var s = keyStatus( k );
		var map = {
			active: [ 'is-ok', T.statusActive ],
			paused: [ 'is-paused', T.statusPaused ],
			expired: [ 'is-fail', T.statusExpired ],
			account: [ 'is-warn', T.statusAccount ]
		};
		return badge( map[ s ][ 0 ], map[ s ][ 1 ] );
	}

	function levelBadge( item ) {
		var a = accessOf( item );
		var b = make( 'span', 'smcp-conn-level is-' + a.level );
		b.appendChild( icon( { full: 'unlock', read: 'visibility', editor: 'edit', custom: 'admin-settings' }[ a.level ] ) );
		b.appendChild( document.createTextNode( a.label ) );
		return b;
	}

	function metaItem( list, iconName, text, title ) {
		var li = make( 'li', 'smcp-conn-meta-item' );
		li.appendChild( icon( iconName ) );
		li.appendChild( make( 'span', '', text ) );
		if ( title ) {
			li.title = title;
		}
		list.appendChild( li );
		return li;
	}

	// Browser sign-in apps are known by the name they gave, not by an app id.
	function oauthApp( name ) {
		if ( /claude/i.test( name ) ) {
			return 'claude-ai';
		}
		return /chatgpt|openai/i.test( name ) ? 'chatgpt' : '';
	}

	function avatar( label, seed, app ) {
		var logos = data.logos || {};
		var a;
		if ( app && logos[ app ] ) {
			// The logos come from the plugin itself (App_Logos), filtered on the server.
			a = make( 'span', 'smcp-conn-avatar is-logo' );
			a.innerHTML = logos[ app ];
		} else {
			a = make( 'span', 'smcp-conn-avatar is-tone-' + tone( seed ), initials( label ) );
		}
		a.setAttribute( 'aria-hidden', 'true' );
		return a;
	}

	function emptyState( iconName, title, text, btnText, act ) {
		var wrap = make( 'div', 'smcp-conn-empty' );
		var tile = make( 'span', 'smcp-dash-tile dashicons dashicons-' + iconName );
		tile.setAttribute( 'aria-hidden', 'true' );
		wrap.appendChild( tile );
		wrap.appendChild( make( 'p', 'smcp-conn-empty-title', title ) );
		wrap.appendChild( make( 'p', 'smcp-dash-muted', text ) );
		var b = button( 'smcp-dash-btn is-primary is-sm', '', act );
		b.appendChild( icon( 'plus-alt2' ) );
		b.appendChild( document.createTextNode( btnText ) );
		wrap.appendChild( b );
		return wrap;
	}

	function setCount( id, n ) {
		var c = el( id );
		if ( ! c ) {
			return;
		}
		c.hidden = ! n;
		c.textContent = String( n );
	}

	function sortedKeys() {
		return state.keys.slice().sort( function ( a, b ) {
			if ( isLegacy( a ) !== isLegacy( b ) ) {
				return isLegacy( a ) ? 1 : -1;
			}
			return ( b.created || 0 ) - ( a.created || 0 );
		} );
	}

	function matchesQuery( k ) {
		if ( ! query ) {
			return true;
		}
		return [ k.name, appName( k ), worksAsText( k ) ].join( ' ' ).toLowerCase().indexOf( query ) !== -1;
	}

	function drawKeys() {
		var box = el( 'smcp-conn-keys' );
		var tools = el( 'smcp-conn-keys-tools' );
		box.setAttribute( 'aria-busy', 'false' );
		box.textContent = '';
		setCount( 'smcp-conn-keys-count', state.keys.length );
		tools.hidden = state.keys.length < 5;
		if ( tools.hidden ) {
			query = '';
			el( 'smcp-conn-search' ).value = '';
		}

		if ( ! state.keys.length ) {
			box.appendChild( emptyState( 'admin-network', T.noKeysTitle, T.noKeysText, T.createKey, 'new-key' ) );
			return;
		}

		var list = sortedKeys().filter( matchesQuery );
		if ( ! list.length ) {
			box.appendChild( make( 'p', 'smcp-conn-nomatch', T.noMatch ) );
			return;
		}

		var ul = make( 'ul', 'smcp-conn-rows' );
		list.forEach( function ( k ) {
			ul.appendChild( keyRow( k ) );
		} );
		box.appendChild( ul );
	}

	function keyRow( k ) {
		var legacy = isLegacy( k );
		var status = keyStatus( k );
		var li = make( 'li', 'smcp-conn-row is-' + status );
		li.dataset.id = k.id;

		var main = make( 'div', 'smcp-conn-main' );
		main.appendChild( avatar( appName( k ), k.app || k.id, k.app ) );
		var body = make( 'div', 'smcp-conn-body' );
		var title = make( 'div', 'smcp-conn-title' );
		title.appendChild( make( 'strong', 'smcp-conn-name', k.name ) );
		if ( ! legacy ) {
			var rename = button( 'smcp-conn-icon-btn', '', 'rename', k.id, fmt( T.renameFor, k.name ) );
			rename.title = T.rename;
			rename.appendChild( icon( 'edit' ) );
			title.appendChild( rename );
		}
		body.appendChild( title );

		var meta = make( 'ul', 'smcp-conn-meta' );
		metaItem( meta, 'desktop', appName( k ) );
		metaItem( meta, 'admin-users', fmt( T.worksAs, worksAsText( k ) ) );
		if ( k.last_used ) {
			metaItem( meta, 'clock', k.client ? fmt( T.lastUsedBy, relative( k.last_used ), k.client ) : fmt( T.lastUsed, relative( k.last_used ) ), dateTimeText( k.last_used ) );
		} else {
			metaItem( meta, 'clock', T.neverUsed );
		}
		if ( k.today ) {
			metaItem( meta, 'chart-bar', fmt( T.requestsToday, k.today ) );
		}
		var exp = metaItem( meta, 'calendar-alt', expiryText( k ), k.expires ? dateTimeText( k.expires ) : '' );
		if ( 'expired' === status ) {
			exp.classList.add( 'is-bad' );
		}
		body.appendChild( meta );
		main.appendChild( body );
		li.appendChild( main );

		var badges = make( 'div', 'smcp-conn-badges' );
		badges.appendChild( statusBadge( k ) );
		badges.appendChild( levelBadge( k ) );
		li.appendChild( badges );

		var actions = make( 'div', 'smcp-conn-actions' );
		var edit = button( 'smcp-dash-btn is-ghost is-sm', '', 'edit-key', k.id, fmt( T.editAccessFor, k.name ) );
		edit.appendChild( icon( 'admin-generic' ) );
		edit.appendChild( document.createTextNode( T.editAccess ) );
		actions.appendChild( edit );
		if ( ! legacy ) {
			var paused = 'paused' === status;
			var pause = button( 'smcp-dash-btn is-ghost is-sm', '', paused ? 'resume' : 'pause', k.id, fmt( paused ? T.resumeFor : T.pauseFor, k.name ) );
			pause.appendChild( icon( paused ? 'controls-play' : 'controls-pause' ) );
			pause.appendChild( document.createTextNode( paused ? T.resume : T.pause ) );
			actions.appendChild( pause );
		}
		var del = button( 'smcp-dash-btn is-danger is-sm smcp-conn-del', '', 'delete-key', k.id, fmt( T.deleteFor, k.name ) );
		del.title = T.deleteKey;
		del.appendChild( icon( 'trash' ) );
		actions.appendChild( del );
		li.appendChild( actions );

		if ( k.user_invalid ) {
			var alert = make( 'div', 'smcp-conn-alert' );
			alert.appendChild( icon( 'warning' ) );
			alert.appendChild( make( 'span', '', T.accountIssue ) );
			var pick = button( 'smcp-conn-linkbtn', T.pickAccount, 'pick-account', k.id, fmt( T.pickAccountFor, k.name ) );
			alert.appendChild( pick );
			li.appendChild( alert );
		}
		if ( legacy ) {
			var note = make( 'p', 'smcp-conn-note' );
			note.appendChild( icon( 'info-outline' ) );
			note.appendChild( make( 'span', '', T.legacyNote ) );
			li.appendChild( note );
		}
		return li;
	}

	function drawOauth() {
		var box = el( 'smcp-conn-oauth' );
		box.setAttribute( 'aria-busy', 'false' );
		box.textContent = '';
		setCount( 'smcp-conn-oauth-count', state.oauth.length );

		if ( ! state.oauth.length ) {
			box.appendChild( emptyState( 'admin-site-alt3', T.noOauthTitle, T.noOauthText, T.connectApp, 'connect' ) );
			return;
		}

		var ul = make( 'ul', 'smcp-conn-rows' );
		state.oauth.forEach( function ( c ) {
			var name = oauthName( c );
			var li = make( 'li', 'smcp-conn-row' );
			li.dataset.id = c.id;

			var main = make( 'div', 'smcp-conn-main' );
			main.appendChild( avatar( name, c.client_id || name, oauthApp( name ) ) );
			var body = make( 'div', 'smcp-conn-body' );
			var title = make( 'div', 'smcp-conn-title' );
			title.appendChild( make( 'strong', 'smcp-conn-name', name ) );
			body.appendChild( title );
			var meta = make( 'ul', 'smcp-conn-meta' );
			metaItem( meta, 'admin-users', c.user ? fmt( T.approvedBy, c.user ) : T.approvedUnknown );
			if ( c.renewed ) {
				metaItem( meta, 'update', fmt( T.renewed, relative( c.renewed ) ), dateTimeText( c.renewed ) );
			}
			body.appendChild( meta );
			main.appendChild( body );
			li.appendChild( main );

			var badges = make( 'div', 'smcp-conn-badges' );
			badges.appendChild( levelBadge( c ) );
			li.appendChild( badges );

			var actions = make( 'div', 'smcp-conn-actions' );
			var edit = button( 'smcp-dash-btn is-ghost is-sm', '', 'edit-oauth', c.id, fmt( T.editAccessFor, name ) );
			edit.appendChild( icon( 'admin-generic' ) );
			edit.appendChild( document.createTextNode( T.editAccess ) );
			actions.appendChild( edit );
			var dis = button( 'smcp-dash-btn is-danger is-sm', '', 'disconnect', c.id, fmt( T.disconnectFor, name ) );
			dis.appendChild( icon( 'dismiss' ) );
			dis.appendChild( document.createTextNode( T.disconnect ) );
			actions.appendChild( dis );
			li.appendChild( actions );
			ul.appendChild( li );
		} );
		box.appendChild( ul );
	}

	// Put focus back on a control after the list was redrawn.
	function refocus( act, id, fallback ) {
		var target = root.querySelector( '[data-act="' + act + '"][data-id="' + cssId( id ) + '"]' );
		if ( ! target && fallback ) {
			target = root.querySelector( fallback );
		}
		// The last connection is gone and the lists are hidden: go to the empty state's button.
		var hero = el( 'smcp-cx-hero-empty' );
		if ( hero && ! hero.hidden && root.hidden ) {
			target = hero.querySelector( '.smcp-cx-go-view' );
		}
		if ( target ) {
			target.focus();
		}
	}

	/* Rename in place */

	function startRename( id ) {
		var k = keyById( id );
		var row = root.querySelector( '.smcp-conn-row[data-id="' + cssId( id ) + '"]' );
		if ( ! k || ! row || renaming ) {
			return;
		}
		renaming = id;
		var title = row.querySelector( '.smcp-conn-title' );
		title.textContent = '';
		title.classList.add( 'is-editing' );

		var inputId = 'smcp-conn-rename-' + id;
		var label = make( 'label', 'screen-reader-text', fmt( T.newNameFor, k.name ) );
		label.htmlFor = inputId;
		var input = make( 'input', 'smcp-conn-rename-input' );
		input.type = 'text';
		input.id = inputId;
		input.maxLength = 80;
		input.value = k.name;
		var save = button( 'smcp-dash-btn is-primary is-sm', T.save );
		var cancel = button( 'smcp-dash-btn is-ghost is-sm', T.cancel );
		var err = make( 'p', 'smcp-conn-field-error' );
		err.setAttribute( 'role', 'alert' );
		err.hidden = true;
		title.appendChild( label );
		title.appendChild( input );
		title.appendChild( save );
		title.appendChild( cancel );
		title.appendChild( err );
		input.focus();
		input.select();

		function done( focusRename ) {
			renaming = '';
			keysDirty = false;
			drawKeys();
			if ( focusRename ) {
				refocus( 'rename', id, '.smcp-conn-new-key' );
			}
		}

		function submit() {
			var name = input.value.trim();
			if ( ! name ) {
				err.hidden = false;
				err.textContent = T.nameEmpty;
				input.focus();
				return;
			}
			if ( name === k.name ) {
				done( true );
				return;
			}
			save.disabled = true;
			cancel.disabled = true;
			api( 'connect/keys/' + encodeURIComponent( id ), { method: 'PATCH', body: { name: name } } ).then( function ( res ) {
				renaming = '';
				sync( res );
				refocus( 'rename', id, '.smcp-conn-new-key' );
				toast( fmt( T.renamed, name ) );
			} ).catch( function ( e ) {
				save.disabled = false;
				cancel.disabled = false;
				err.hidden = false;
				err.textContent = fmt( T.error, e.message );
				input.focus();
			} );
		}

		save.addEventListener( 'click', submit );
		cancel.addEventListener( 'click', function () { done( true ); } );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				submit();
			} else if ( 'Escape' === e.key ) {
				e.preventDefault();
				done( true );
			}
		} );
	}

	/* Pause, delete, disconnect */

	function setPaused( id, paused, quiet ) {
		var k = keyById( id );
		if ( ! k ) {
			return Promise.resolve();
		}
		var btn = root.querySelector( '[data-act="' + ( paused ? 'pause' : 'resume' ) + '"][data-id="' + cssId( id ) + '"]' );
		if ( btn ) {
			btn.disabled = true;
			btn.setAttribute( 'aria-busy', 'true' );
		}
		return api( 'connect/keys/' + encodeURIComponent( id ), { method: 'PATCH', body: { paused: paused } } ).then( function ( res ) {
			sync( res );
			refocus( paused ? 'resume' : 'pause', id );
			if ( quiet ) {
				return;
			}
			if ( paused ) {
				toast( fmt( T.pausedToast, k.name ), { action: { label: T.undo, run: function () { setPaused( id, false, true ); } } } );
			} else {
				var fresh = keyById( id );
				toast( fresh && 'expired' === keyStatus( fresh ) ? fmt( T.resumedExpired, k.name ) : fmt( T.resumedToast, k.name ), { tone: fresh && 'expired' === keyStatus( fresh ) ? 'warn' : 'ok' } );
			}
		} ).catch( function ( e ) {
			if ( btn ) {
				btn.disabled = false;
				btn.removeAttribute( 'aria-busy' );
			}
			toast( fmt( T.error, e.message ), { tone: 'error' } );
		} );
	}

	// The control to focus once a row is gone: the next row, else the card's main button.
	function nextFocus( id, act ) {
		var row = root.querySelector( '.smcp-conn-row[data-id="' + cssId( id ) + '"]' );
		var next = row ? ( row.nextElementSibling || row.previousElementSibling ) : null;
		return next ? { act: act, id: next.dataset.id } : null;
	}

	function removeKey( id, opener ) {
		var k = keyById( id );
		if ( ! k ) {
			return;
		}
		confirmDialog( {
			title: fmt( T.deleteTitle, k.name ),
			body: k.last_used ? fmt( T.deleteUsed, relative( k.last_used ) ) : T.deleteBody,
			confirm: T.deleteKey,
			opener: opener
		} ).then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			var after = nextFocus( id, 'edit-key' );
			api( 'connect/keys/' + encodeURIComponent( id ), { method: 'DELETE' } ).then( function ( res ) {
				sync( res );
				if ( after ) {
					refocus( after.act, after.id, '.smcp-conn-new-key' );
				} else {
					refocus( '', '', '.smcp-conn-new-key, [data-act="new-key"]' );
				}
				toast( fmt( T.deleted, k.name ) );
			} ).catch( function ( e ) {
				toast( fmt( T.error, e.message ), { tone: 'error' } );
			} );
		} );
	}

	function disconnect( id, opener ) {
		var c = oauthById( id );
		if ( ! c ) {
			return;
		}
		var name = oauthName( c );
		confirmDialog( {
			title: fmt( T.disconnectTitle, name ),
			body: T.disconnectBody,
			confirm: T.disconnect,
			opener: opener
		} ).then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			var after = nextFocus( id, 'edit-oauth' );
			api( 'connect/oauth/' + encodeURIComponent( id ), { method: 'DELETE' } ).then( function ( res ) {
				sync( res );
				if ( after ) {
					refocus( after.act, after.id );
				} else {
					refocus( '', '', '#smcp-conn-oauth [data-act="connect"]' );
				}
				toast( fmt( T.disconnected, name ) );
			} ).catch( function ( e ) {
				toast( fmt( T.error, e.message ), { tone: 'error' } );
			} );
		} );
	}

	/* Going to the wizard */

	function goCreateKey() {
		showTab( 'connect' );
		var setup = el( 'smcp-cx-step-setup' );
		var name = el( 'smcp-cx-key-name' );
		if ( name && setup && ! setup.classList.contains( 'is-locked' ) ) {
			setup.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			name.focus( { preventScroll: true } );
			return;
		}
		goConnect();
	}

	function goConnect() {
		showTab( 'connect' );
		var step = el( 'smcp-cx-step-app' );
		if ( ! step ) {
			return;
		}
		var change = step.querySelector( '.smcp-cx-change' );
		if ( change && ! change.hidden ) {
			change.click();
		}
		step.scrollIntoView( { behavior: 'smooth', block: 'start' } );
		var first = step.querySelector( '.smcp-cx-app' );
		if ( first ) {
			first.focus( { preventScroll: true } );
		}
	}

	/* Overlay layer: drawer, confirm dialog and toasts live outside the tab panels. */

	function getLayer() {
		if ( ! layer ) {
			layer = make( 'div', 'smcp-app smcp-conn-layer' );
			var toasts = make( 'div', 'smcp-conn-toasts' );
			toasts.id = 'smcp-conn-toasts';
			toasts.setAttribute( 'role', 'status' );
			toasts.setAttribute( 'aria-live', 'polite' );
			layer.appendChild( toasts );
			( el( 'smartmcp-connect-page' ) || document.body ).appendChild( layer );
		}
		return layer;
	}

	function toast( text, opts ) {
		opts = opts || {};
		var box = getLayer().querySelector( '.smcp-conn-toasts' );
		var t = make( 'div', 'smcp-conn-toast is-' + ( opts.tone || 'ok' ) );
		if ( 'error' === opts.tone ) {
			t.setAttribute( 'role', 'alert' );
		}
		t.appendChild( icon( 'error' === opts.tone ? 'warning' : ( 'warn' === opts.tone ? 'info-outline' : 'yes-alt' ) ) );
		t.appendChild( make( 'span', 'smcp-conn-toast-text', text ) );
		var timer = 0;
		function close() {
			window.clearTimeout( timer );
			t.classList.add( 'is-leaving' );
			window.setTimeout( function () { t.remove(); }, 200 );
		}
		if ( opts.action ) {
			var act = button( 'smcp-conn-toast-action', opts.action.label );
			act.addEventListener( 'click', function () {
				close();
				opts.action.run();
			} );
			t.appendChild( act );
		}
		var x = button( 'smcp-conn-toast-close', '', '', undefined, T.dismiss );
		x.appendChild( icon( 'no-alt' ) );
		x.addEventListener( 'click', close );
		t.appendChild( x );
		box.appendChild( t );
		while ( box.children.length > 3 ) {
			box.firstElementChild.remove();
		}
		timer = window.setTimeout( close, opts.action ? 8000 : ( 'error' === opts.tone ? 9000 : 4500 ) );
		t.addEventListener( 'mouseenter', function () { window.clearTimeout( timer ); } );
		t.addEventListener( 'mouseleave', function () { timer = window.setTimeout( close, 3000 ); } );
	}

	function focusables( node ) {
		return Array.prototype.slice.call( node.querySelectorAll( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])' ) ).filter( function ( n ) {
			return ! n.disabled && ! n.hidden && null !== n.offsetParent;
		} );
	}

	function trap( e, node ) {
		if ( 'Tab' !== e.key ) {
			return;
		}
		var list = focusables( node );
		if ( ! list.length ) {
			e.preventDefault();
			return;
		}
		var first = list[ 0 ];
		var last = list[ list.length - 1 ];
		if ( e.shiftKey && ( document.activeElement === first || ! node.contains( document.activeElement ) ) ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	}

	function lockScroll( on ) {
		var html = document.documentElement;
		if ( on ) {
			var gap = window.innerWidth - html.clientWidth;
			html.classList.add( 'smcp-conn-locked' );
			if ( gap > 0 ) {
				html.style.paddingRight = gap + 'px';
			}
		} else if ( ! ( drawer && drawer.open ) && ! ( modal && modal.open ) ) {
			html.classList.remove( 'smcp-conn-locked' );
			html.style.paddingRight = '';
		}
	}

	function showOverlay( wrap ) {
		wrap.hidden = false;
		// Next frame, so the slide and fade run.
		window.requestAnimationFrame( function () {
			window.requestAnimationFrame( function () {
				wrap.classList.add( 'is-open' );
			} );
		} );
	}

	function hideOverlay( wrap, after ) {
		wrap.classList.remove( 'is-open' );
		window.setTimeout( function () {
			wrap.hidden = true;
			if ( after ) {
				after();
			}
		}, 220 );
	}

	/* Confirm dialog */

	function confirmDialog( opts ) {
		return new Promise( function ( resolve ) {
			getLayer();
			if ( modal && modal.open ) {
				resolve( false );
				return;
			}
			var wrap = make( 'div', 'smcp-conn-modal-wrap' );
			wrap.hidden = true;
			var backdrop = make( 'div', 'smcp-conn-backdrop' );
			var box = make( 'div', 'smcp-conn-modal' );
			box.setAttribute( 'role', 'alertdialog' );
			box.setAttribute( 'aria-modal', 'true' );
			box.setAttribute( 'aria-labelledby', 'smcp-conn-modal-title' );
			box.setAttribute( 'aria-describedby', 'smcp-conn-modal-body' );
			var tile = make( 'span', 'smcp-dash-tile is-danger dashicons dashicons-warning' );
			tile.setAttribute( 'aria-hidden', 'true' );
			box.appendChild( tile );
			var h = make( 'h2', '', opts.title );
			h.id = 'smcp-conn-modal-title';
			box.appendChild( h );
			var p = make( 'p', 'smcp-dash-muted', opts.body );
			p.id = 'smcp-conn-modal-body';
			box.appendChild( p );
			var foot = make( 'div', 'smcp-conn-modal-foot' );
			var cancel = button( 'smcp-dash-btn is-ghost', T.cancel );
			var ok = button( 'smcp-dash-btn is-danger-solid', opts.confirm );
			foot.appendChild( cancel );
			foot.appendChild( ok );
			box.appendChild( foot );
			wrap.appendChild( backdrop );
			wrap.appendChild( box );
			layer.appendChild( wrap );

			modal = { open: true };
			lockScroll( true );
			showOverlay( wrap );
			cancel.focus();

			function close( result ) {
				modal.open = false;
				document.removeEventListener( 'keydown', onKey, true );
				hideOverlay( wrap, function () {
					wrap.remove();
					lockScroll( false );
				} );
				if ( ! result && opts.opener && document.body.contains( opts.opener ) ) {
					opts.opener.focus();
				}
				resolve( result );
			}

			function onKey( e ) {
				if ( 'Escape' === e.key ) {
					e.preventDefault();
					e.stopPropagation();
					close( false );
					return;
				}
				trap( e, box );
			}

			document.addEventListener( 'keydown', onKey, true );
			cancel.addEventListener( 'click', function () { close( false ); } );
			ok.addEventListener( 'click', function () { close( true ); } );
			backdrop.addEventListener( 'click', function () { close( false ); } );
		} );
	}

	/* Edit access drawer */

	function radioCard( level, current ) {
		var label = make( 'label', 'smcp-conn-choice' );
		var input = make( 'input' );
		input.type = 'radio';
		input.name = 'smcp-conn-level';
		input.value = level;
		input.checked = level === current;
		var text = make( 'span', 'smcp-conn-choice-text' );
		var head = make( 'span', 'smcp-conn-choice-title' );
		head.appendChild( icon( { full: 'unlock', read: 'visibility', editor: 'edit', custom: 'admin-settings' }[ level ] ) );
		head.appendChild( document.createTextNode( T[ 'level_' + level ] ) );
		text.appendChild( head );
		text.appendChild( make( 'span', 'smcp-conn-choice-desc', T[ 'levelDesc_' + level ] ) );
		label.appendChild( input );
		label.appendChild( text );
		return label;
	}

	function field( labelText, control, help ) {
		var wrap = make( 'div', 'smcp-conn-field' );
		var label = make( 'label', 'smcp-conn-label', labelText );
		label.htmlFor = control.id;
		wrap.appendChild( label );
		wrap.appendChild( control );
		if ( help ) {
			var h = make( 'span', 'smcp-conn-help', help );
			h.id = control.id + '-help';
			control.setAttribute( 'aria-describedby', h.id );
			wrap.appendChild( h );
		}
		return wrap;
	}

	function option( select, value, text, selected, disabled ) {
		var o = make( 'option', '', text );
		o.value = value;
		o.selected = !! selected;
		o.disabled = !! disabled;
		select.appendChild( o );
		return o;
	}

	function todayIso() {
		var d = new Date();
		var pad = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };
		return d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() );
	}

	function openDrawer( kind, id, focusField ) {
		var item = 'key' === kind ? keyById( id ) : oauthById( id );
		if ( ! item ) {
			return;
		}
		var opener = document.activeElement;
		var legacy = 'key' === kind && isLegacy( item );
		var name = 'key' === kind ? item.name : oauthName( item );
		var access = accessOf( item );
		var sel = { level: access.level, areas: cloneAreas( access.areas ) };
		var areaFilter = '';

		getLayer();
		if ( drawer && drawer.wrap ) {
			drawer.wrap.remove();
		}

		var wrap = make( 'div', 'smcp-conn-drawer-wrap' );
		wrap.hidden = true;
		var backdrop = make( 'div', 'smcp-conn-backdrop' );
		var panel = make( 'div', 'smcp-conn-drawer' );
		panel.setAttribute( 'role', 'dialog' );
		panel.setAttribute( 'aria-modal', 'true' );
		panel.setAttribute( 'aria-labelledby', 'smcp-conn-drawer-title' );
		panel.setAttribute( 'aria-describedby', 'smcp-conn-drawer-sub' );

		// Header.
		var head = make( 'div', 'smcp-conn-drawer-head' );
		head.appendChild( avatar( 'key' === kind ? appName( item ) : name, 'key' === kind ? ( item.app || item.id ) : ( item.client_id || name ), 'key' === kind ? item.app : oauthApp( name ) ) );
		var titles = make( 'div', 'smcp-conn-drawer-titles' );
		var h = make( 'h2', '', T.editAccess );
		h.id = 'smcp-conn-drawer-title';
		titles.appendChild( h );
		var sub = make( 'p', 'smcp-dash-muted', 'key' === kind ? fmt( T.drawerKeySub, name, appName( item ) ) : fmt( T.drawerOauthSub, name, item.user || T.approvedUnknown ) );
		sub.id = 'smcp-conn-drawer-sub';
		titles.appendChild( sub );
		head.appendChild( titles );
		var x = button( 'smcp-conn-icon-btn smcp-conn-drawer-x', '', '', undefined, T.close );
		x.appendChild( icon( 'no-alt' ) );
		head.appendChild( x );
		panel.appendChild( head );

		var body = make( 'div', 'smcp-conn-drawer-body' );

		if ( item.user_invalid ) {
			var alert = make( 'div', 'smcp-conn-alert' );
			alert.appendChild( icon( 'warning' ) );
			alert.appendChild( make( 'span', '', T.accountIssue ) );
			body.appendChild( alert );
		}

		// Access level.
		var levels = make( 'fieldset', 'smcp-conn-section' );
		var legend = make( 'legend', 'smcp-conn-section-title', T.accessLevel );
		levels.appendChild( legend );
		var grid = make( 'div', 'smcp-conn-choices' );
		LEVELS.forEach( function ( level ) {
			grid.appendChild( radioCard( level, sel.level ) );
		} );
		levels.appendChild( grid );
		body.appendChild( levels );

		// Custom areas.
		var custom = make( 'div', 'smcp-conn-areas' );
		custom.id = 'smcp-conn-areas';
		custom.hidden = 'custom' !== sel.level;
		var bar = make( 'div', 'smcp-conn-areas-bar' );
		var searchId = 'smcp-conn-area-search';
		var sLabel = make( 'label', 'screen-reader-text', T.searchAreas );
		sLabel.htmlFor = searchId;
		var search = make( 'input', 'smcp-conn-search' );
		search.type = 'search';
		search.id = searchId;
		search.placeholder = T.searchAreas;
		bar.appendChild( sLabel );
		bar.appendChild( search );
		var all = button( 'smcp-conn-linkbtn', T.selectAll );
		var none = button( 'smcp-conn-linkbtn', T.clear );
		bar.appendChild( all );
		bar.appendChild( none );
		custom.appendChild( bar );
		var summary = make( 'p', 'smcp-conn-areas-summary' );
		summary.setAttribute( 'aria-live', 'polite' );
		custom.appendChild( summary );
		var table = make( 'div', 'smcp-conn-area-table' );
		table.setAttribute( 'role', 'group' );
		table.setAttribute( 'aria-label', T.areas );
		custom.appendChild( table );
		var hint = make( 'p', 'smcp-conn-warn', T.noneTicked );
		hint.hidden = true;
		hint.setAttribute( 'role', 'status' );
		custom.appendChild( hint );
		body.appendChild( custom );

		// Key settings.
		var userSel = null;
		var expSel = null;
		var dateInput = null;
		if ( 'key' === kind && ! legacy ) {
			var keySec = make( 'div', 'smcp-conn-section' );
			keySec.appendChild( make( 'h3', 'smcp-conn-section-title', T.keySettings ) );

			userSel = make( 'select' );
			userSel.id = 'smcp-conn-user';
			var known = item.user > 0 && state.users.some( function ( u ) { return u.id === item.user; } );
			if ( item.user_invalid || ( item.user > 0 && ! known ) ) {
				option( userSel, '', T.chooseAccount, true, true );
			}
			option( userSel, '0', state.def && state.def.name ? ( state.def.role ? fmt( T.siteAccountOption, state.def.name, state.def.role ) : fmt( T.siteAccountNamed, state.def.name ) ) : T.siteAccount, 0 === item.user );
			state.users.forEach( function ( u ) {
				option( userSel, String( u.id ), u.role ? fmt( T.userOption, u.name, u.role ) : u.name, u.id === item.user && ! item.user_invalid );
			} );
			keySec.appendChild( field( T.worksAsLabel, userSel, T.worksAsHelp ) );

			expSel = make( 'select' );
			expSel.id = 'smcp-conn-expires';
			var expired = item.expires > 0 && item.expires <= now();
			if ( item.expires > 0 ) {
				option( expSel, 'keep', fmt( expired ? T.keepExpired : T.keepExpiry, dateText( item.expires ) ), true );
			}
			option( expSel, 'never', T.never, ! item.expires );
			EXPIRY_DAYS.forEach( function ( d ) {
				option( expSel, d, T[ 'days' + d ] );
			} );
			option( expSel, 'custom', T.onDate );
			var expField = field( T.expiresLabel, expSel, T.expiresHelp );
			dateInput = make( 'input', 'smcp-conn-date' );
			dateInput.type = 'date';
			dateInput.id = 'smcp-conn-date';
			dateInput.min = todayIso();
			dateInput.hidden = true;
			var dLabel = make( 'label', 'screen-reader-text', T.expiryDate );
			dLabel.htmlFor = dateInput.id;
			expField.appendChild( dLabel );
			expField.appendChild( dateInput );
			keySec.appendChild( expField );
			expSel.addEventListener( 'change', function () {
				dateInput.hidden = 'custom' !== expSel.value;
				if ( ! dateInput.hidden ) {
					dateInput.focus();
				}
			} );
			body.appendChild( keySec );
		} else if ( legacy ) {
			var ln = make( 'p', 'smcp-conn-note' );
			ln.appendChild( icon( 'info-outline' ) );
			ln.appendChild( make( 'span', '', T.legacyNote ) );
			body.appendChild( ln );
		}

		var limit = make( 'p', 'smcp-conn-limit' );
		limit.appendChild( icon( 'shield' ) );
		limit.appendChild( make( 'span', '', T.accessNote ) );
		body.appendChild( limit );
		panel.appendChild( body );

		// Footer.
		var foot = make( 'div', 'smcp-conn-drawer-foot' );
		var err = make( 'p', 'smcp-conn-field-error' );
		err.setAttribute( 'role', 'alert' );
		err.hidden = true;
		foot.appendChild( err );
		var btns = make( 'div', 'smcp-conn-drawer-btns' );
		var cancel = button( 'smcp-dash-btn is-ghost', T.cancel );
		var save = button( 'smcp-dash-btn is-primary', T.save );
		btns.appendChild( cancel );
		btns.appendChild( save );
		foot.appendChild( btns );
		panel.appendChild( foot );

		wrap.appendChild( backdrop );
		wrap.appendChild( panel );
		layer.appendChild( wrap );

		drawer = { open: true, wrap: wrap };

		/* Areas */

		function areaRow( a ) {
			var flags = sel.areas[ a.key ] || { read: false, write: false };
			var row = make( 'div', 'smcp-conn-area' );
			row.dataset.search = String( a.label ).toLowerCase();
			row.hidden = !! areaFilter && row.dataset.search.indexOf( areaFilter ) === -1;
			var info = make( 'span', 'smcp-conn-area-name' );
			info.appendChild( make( 'span', '', a.label ) );
			info.appendChild( make( 'span', 'smcp-conn-area-count', fmt( T.areaCounts, a.read, a.write ) ) );
			row.appendChild( info );

			function box( kindName, on, disabled, labelText ) {
				var l = make( 'label', 'smcp-conn-check' );
				var c = make( 'input' );
				c.type = 'checkbox';
				c.checked = on;
				c.disabled = disabled;
				c.dataset.area = a.key;
				c.dataset.flag = kindName;
				l.appendChild( c );
				l.appendChild( make( 'span', 'smcp-conn-check-text', kindName === 'read' ? T.read : T.write ) );
				l.setAttribute( 'title', labelText );
				c.setAttribute( 'aria-label', labelText );
				return l;
			}
			// Write includes every tool in the area, so Read is ticked and fixed while Write is on.
			row.appendChild( box( 'read', !! flags.read || !! flags.write, !! flags.write || ! a.read, flags.write ? fmt( T.readIncluded, a.label ) : fmt( T.readArea, a.label ) ) );
			row.appendChild( box( 'write', !! flags.write, ! a.write, fmt( T.writeArea, a.label ) ) );
			return row;
		}

		function drawAreas() {
			table.textContent = '';
			if ( ! areas ) {
				table.appendChild( make( 'p', 'smcp-dash-muted', T.loadingAreas ) );
				return;
			}
			var head = make( 'div', 'smcp-conn-area is-head' );
			head.setAttribute( 'aria-hidden', 'true' );
			head.appendChild( make( 'span', '', T.area ) );
			head.appendChild( make( 'span', '', T.read ) );
			head.appendChild( make( 'span', '', T.write ) );
			table.appendChild( head );
			var shown = 0;
			areas.forEach( function ( a ) {
				var row = areaRow( a );
				if ( ! row.hidden ) {
					shown++;
				}
				table.appendChild( row );
			} );
			if ( ! shown ) {
				table.appendChild( make( 'p', 'smcp-dash-muted', T.noAreaMatch ) );
			}
			updateSummary();
		}

		function updateSummary() {
			if ( ! areas ) {
				return;
			}
			var on = areas.filter( function ( a ) {
				var f = sel.areas[ a.key ];
				return f && ( f.read || f.write );
			} ).length;
			summary.textContent = fmt( T.areasOn, on, areas.length );
			hint.hidden = 'custom' !== sel.level || on > 0;
		}

		function ensureAreas() {
			if ( areas ) {
				drawAreas();
				return;
			}
			drawAreas();
			loadAreas().then( drawAreas ).catch( function ( e ) {
				table.textContent = '';
				table.appendChild( make( 'p', 'smcp-conn-field-error', fmt( T.error, e.message ) ) );
			} );
		}

		grid.addEventListener( 'change', function ( e ) {
			if ( 'smcp-conn-level' !== e.target.name ) {
				return;
			}
			sel.level = e.target.value;
			custom.hidden = 'custom' !== sel.level;
			if ( ! custom.hidden ) {
				ensureAreas();
			}
			updateSummary();
		} );

		table.addEventListener( 'change', function ( e ) {
			var c = e.target;
			if ( ! c.dataset || ! c.dataset.area ) {
				return;
			}
			var f = sel.areas[ c.dataset.area ] || { read: false, write: false };
			f[ c.dataset.flag ] = c.checked;
			if ( 'write' === c.dataset.flag && c.checked ) {
				f.read = true;
			}
			sel.areas[ c.dataset.area ] = f;
			var focusKey = c.dataset.area + ':' + c.dataset.flag;
			drawAreas();
			var again = table.querySelector( 'input[data-area="' + focusKey.split( ':' )[ 0 ] + '"][data-flag="' + focusKey.split( ':' )[ 1 ] + '"]' );
			if ( again ) {
				again.focus();
			}
		} );

		function setVisible( on ) {
			( areas || [] ).forEach( function ( a ) {
				if ( areaFilter && String( a.label ).toLowerCase().indexOf( areaFilter ) === -1 ) {
					return;
				}
				sel.areas[ a.key ] = { read: on && a.read > 0 || ( on && a.write > 0 ), write: on && a.write > 0 };
			} );
			drawAreas();
		}

		all.addEventListener( 'click', function () { setVisible( true ); } );
		none.addEventListener( 'click', function () { setVisible( false ); } );
		search.addEventListener( 'input', function () {
			areaFilter = search.value.trim().toLowerCase();
			drawAreas();
		} );

		if ( 'custom' === sel.level ) {
			ensureAreas();
		} else {
			loadAreas().catch( function () { /* loaded again when Custom is chosen */ } );
		}

		/* Open, close, save */

		function close() {
			if ( ! drawer.open ) {
				return;
			}
			drawer.open = false;
			document.removeEventListener( 'keydown', onKey );
			hideOverlay( wrap, function () {
				wrap.remove();
				lockScroll( false );
			} );
			// The opener may have been redrawn; find it again by what it does.
			var back = opener && document.body.contains( opener ) ? opener : root.querySelector( '[data-act="edit-' + kind + '"][data-id="' + cssId( id ) + '"]' );
			if ( back ) {
				back.focus();
			}
		}

		function onKey( e ) {
			if ( modal && modal.open ) {
				return;
			}
			if ( 'Escape' === e.key ) {
				// Esc in the area search clears it first (not every browser does this).
				if ( e.target === search && search.value ) {
					e.preventDefault();
					search.value = '';
					search.dispatchEvent( new Event( 'input' ) );
					return;
				}
				e.preventDefault();
				close();
				return;
			}
			trap( e, panel );
		}

		function accessChanged() {
			if ( sel.level !== access.level ) {
				return true;
			}
			if ( 'custom' !== sel.level ) {
				return false;
			}
			var keys = {};
			Object.keys( sel.areas ).concat( Object.keys( access.areas ) ).forEach( function ( k ) { keys[ k ] = true; } );
			return Object.keys( keys ).some( function ( k ) {
				var a = sel.areas[ k ] || {};
				var b = access.areas[ k ] || {};
				return !! a.read !== !! b.read || !! a.write !== !! b.write;
			} );
		}

		function showError( text, focusNode ) {
			err.hidden = false;
			err.textContent = text;
			if ( focusNode ) {
				focusNode.focus();
			}
		}

		function submit() {
			err.hidden = true;
			var patch = {};
			if ( userSel && '' !== userSel.value && ( parseInt( userSel.value, 10 ) !== item.user || item.user_invalid ) ) {
				patch.user = parseInt( userSel.value, 10 );
			}
			if ( expSel && 'keep' !== expSel.value && ! ( 'never' === expSel.value && ! item.expires ) ) {
				patch.expires = expSel.value;
				if ( 'custom' === expSel.value ) {
					if ( ! dateInput.value ) {
						showError( T.pickDate, dateInput );
						return;
					}
					patch.date = dateInput.value;
				}
			}
			var changed = accessChanged();
			if ( ! changed && ! Object.keys( patch ).length ) {
				close();
				return;
			}

			save.disabled = true;
			cancel.disabled = true;
			save.setAttribute( 'aria-busy', 'true' );
			save.textContent = T.saving;

			var keysRes = null;
			var step = Object.keys( patch ).length ? api( 'connect/keys/' + encodeURIComponent( item.id ), { method: 'PATCH', body: patch } ) : Promise.resolve( null );
			step.then( function ( res ) {
				if ( res && Array.isArray( res.keys ) ) {
					keysRes = res.keys;
					state.keys = res.keys;
				}
				if ( ! changed ) {
					return null;
				}
				var body = { connection: access.connection || ( 'key' === kind ? 'key:' + item.id : item.connection ), level: sel.level };
				if ( 'custom' === sel.level ) {
					body.areas = sel.areas;
				}
				return api( 'connect/access', { method: 'POST', body: body } );
			} ).then( function ( acc ) {
				if ( acc ) {
					var list = 'key' === kind ? state.keys : state.oauth;
					list.forEach( function ( row ) {
						var conn = row.access && row.access.connection;
						if ( conn === acc.connection || ( 'key' === kind && String( row.id ) === String( item.id ) ) ) {
							row.access = acc;
						}
					} );
				}
				// Redraw first so close() can return focus to the new row button.
				sync( 'key' === kind ? { keys: state.keys } : { oauth: state.oauth } );
				close();
				toast( fmt( T.savedFor, name ) );
			} ).catch( function ( e ) {
				if ( keysRes ) {
					sync( { keys: keysRes } );
				}
				save.disabled = false;
				cancel.disabled = false;
				save.removeAttribute( 'aria-busy' );
				save.textContent = T.save;
				showError( fmt( T.error, e.message ) );
			} );
		}

		x.addEventListener( 'click', close );
		cancel.addEventListener( 'click', close );
		backdrop.addEventListener( 'click', close );
		save.addEventListener( 'click', submit );
		document.addEventListener( 'keydown', onKey );

		lockScroll( true );
		showOverlay( wrap );
		var first = 'user' === focusField && userSel ? userSel : grid.querySelector( 'input:checked' );
		( first || x ).focus();
	}

	/* Events on the lists */

	root.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-act]' );
		if ( ! b || ! root.contains( b ) ) {
			return;
		}
		var id = b.dataset.id;
		switch ( b.dataset.act ) {
			case 'rename':
				startRename( id );
				break;
			case 'edit-key':
				openDrawer( 'key', id );
				break;
			case 'pick-account':
				openDrawer( 'key', id, 'user' );
				break;
			case 'edit-oauth':
				openDrawer( 'oauth', id );
				break;
			case 'pause':
				setPaused( id, true );
				break;
			case 'resume':
				setPaused( id, false );
				break;
			case 'delete-key':
				removeKey( id, b );
				break;
			case 'disconnect':
				disconnect( id, b );
				break;
			case 'new-key':
				goCreateKey();
				break;
			case 'connect':
				goConnect();
				break;
			case 'retry':
				retry();
				break;
		}
	} );

	// Create the toast live region early so screen readers announce the first toast.
	getLayer();

	var newKey = root.querySelector( '.smcp-conn-new-key' );
	if ( newKey ) {
		newKey.addEventListener( 'click', goCreateKey );
	}

	var searchBox = el( 'smcp-conn-search' );
	if ( searchBox ) {
		searchBox.addEventListener( 'input', function () {
			query = searchBox.value.trim().toLowerCase();
			drawKeys();
		} );
	}

	/* Browser sign-in settings card */

	( function signinSettings() {
		var card = el( 'smcp-signin-settings' );
		if ( ! card ) {
			return;
		}
		var status = el( 'smcp-signin-status' );
		var accessSel = el( 'smcp-signin-access' );
		var accessBox = el( 'smcp-signin-access-custom' );
		var accessNum = el( 'smcp-signin-access-num' );
		var accessUnit = el( 'smcp-signin-access-unit' );
		var refreshSel = el( 'smcp-signin-refresh' );
		var refreshBox = el( 'smcp-signin-refresh-custom' );
		var refreshNum = el( 'smcp-signin-refresh-num' );
		var dcr = el( 'smcp-signin-dcr' );
		var warn = el( 'smcp-signin-dcr-warn' );
		var timer = 0;

		function say( text, tone ) {
			window.clearTimeout( timer );
			status.textContent = text;
			status.className = 'smcp-dash-msg smcp-signin-status' + ( tone ? ' is-' + tone : '' );
			if ( 'ok' === tone ) {
				timer = window.setTimeout( function () { status.textContent = ''; }, 3000 );
			}
		}

		function save( body, onFail ) {
			say( T.saving );
			return api( 'connect/oauth-settings', { method: 'POST', body: body } ).then( function () {
				say( T.saved, 'ok' );
			} ).catch( function ( e ) {
				say( fmt( T.error, e.message ), 'error' );
				if ( onFail ) {
					onFail();
				}
			} );
		}

		function fieldError( input, text ) {
			input.setAttribute( 'aria-invalid', text ? 'true' : 'false' );
			if ( text ) {
				say( text, 'error' );
			}
		}

		function syncUnitMax() {
			accessNum.max = '3600' === accessUnit.value ? '24' : '1440';
		}

		function saveAccessCustom() {
			var n = parseInt( accessNum.value, 10 );
			var secs = n * parseInt( accessUnit.value, 10 );
			if ( ! n || secs < 300 || secs > 86400 ) {
				fieldError( accessNum, T.accessRange );
				return;
			}
			fieldError( accessNum, '' );
			save( { access_ttl: secs } );
		}

		function saveRefreshCustom() {
			var n = parseInt( refreshNum.value, 10 );
			if ( ! n || n < 1 || n > 365 ) {
				fieldError( refreshNum, T.refreshRange );
				return;
			}
			fieldError( refreshNum, '' );
			save( { refresh_ttl: n * 86400 } );
		}

		accessSel.addEventListener( 'change', function () {
			accessBox.hidden = 'custom' !== accessSel.value;
			if ( accessBox.hidden ) {
				save( { access_ttl: parseInt( accessSel.value, 10 ) } );
			} else {
				accessNum.focus();
			}
		} );
		accessNum.addEventListener( 'change', saveAccessCustom );
		accessUnit.addEventListener( 'change', function () {
			syncUnitMax();
			saveAccessCustom();
		} );
		syncUnitMax();

		refreshSel.addEventListener( 'change', function () {
			refreshBox.hidden = 'custom' !== refreshSel.value;
			if ( refreshBox.hidden ) {
				save( { refresh_ttl: parseInt( refreshSel.value, 10 ) * 86400 } );
			} else {
				refreshNum.focus();
			}
		} );
		refreshNum.addEventListener( 'change', saveRefreshCustom );

		dcr.addEventListener( 'change', function () {
			var on = dcr.checked;
			warn.hidden = on;
			dcr.disabled = true;
			save( { dcr_enabled: on }, function () {
				dcr.checked = ! on;
				warn.hidden = ! on;
			} ).then( function () {
				dcr.disabled = false;
			} );
		} );
	}() );

	window.smcpConnections = {
		render: render,
		fail: fail
	};
}() );
