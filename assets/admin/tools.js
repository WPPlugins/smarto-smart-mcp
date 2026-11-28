/* Smart MCP Tools page: per-tool on/off and Ask first per channel, presets, critical switch and hold mode. */
( function () {
	'use strict';

	var cfg = window.smartMcpAdmin || {};
	var T = ( window.smcpTools && window.smcpTools.i18n ) || {};

	var RISKS = [ 'low', 'medium', 'high', 'critical' ];
	var RISK_LABELS = { low: 'groupRead', medium: 'groupChange', high: 'groupRisky', critical: 'groupCritical' };
	var PRESET_LABELS = { strict: 'presetStrict', standard: 'presetStandard', full_control: 'presetFull' };

	var channel = ( window.smcpTools && window.smcpTools.channel ) || 'external';
	var data = null;
	var pending = {};
	var rows = [];
	var groups = [];
	var collapsed = {};
	// Groups opened or closed by hand while a search or filter is on; cleared when it ends.
	var searchToggled = {};
	var statusMsg = '';
	var statusTimer = 0;
	var resultsTimer = 0;
	var busy = false;
	var loading = false;
	var loadToken = 0;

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
			return r.json().catch( function () { return {}; } ).then( function ( res ) {
				if ( ! r.ok ) {
					throw new Error( res.message || ( 'HTTP ' + r.status ) );
				}
				return res;
			} );
		} );
	}

	function askLocked( tool ) {
		return 'low' === tool.risk || ( 'critical' === tool.risk && !! data && ! data.critical );
	}

	function pendingCount() {
		return Object.keys( pending ).length;
	}

	/* Policy rules, the same as the server decides them. */

	function isBlocked( risk, ask ) {
		if ( 'critical' === risk && ! data.critical ) {
			return true;
		}
		if ( 'strict' === data.policy_effective && ( 'high' === risk || 'critical' === risk ) ) {
			return true !== ask;
		}
		return false;
	}

	function asks( risk, ask ) {
		var policy = data.policy_effective;
		if ( 'low' === risk ) {
			return false;
		}
		if ( true === ask ) {
			return true;
		}
		if ( false === ask && ! ( 'strict' === policy && 'medium' !== risk ) ) {
			return false;
		}
		if ( 'strict' === policy ) {
			return 'medium' === risk;
		}
		if ( 'standard' === policy ) {
			return 'medium' !== risk;
		}
		return false;
	}

	/* On and off as the AI sees it: live is false when a Smart MCP Pro feature switch turns the tool off. */
	function view( tool ) {
		var p = pending[ tool.name ] || {};
		var on = undefined !== p.on ? p.on : tool.on;
		var ask = Object.prototype.hasOwnProperty.call( p, 'ask' ) ? p.ask : tool.ask;
		var live = on && ! tool.extension_off;
		var blocked = live && isBlocked( tool.risk, ask );
		return {
			on: on,
			live: live,
			ask: ask,
			blocked: blocked,
			askEffective: live && ! blocked && asks( tool.risk, ask )
		};
	}

	function outcome( risk, ask ) {
		if ( isBlocked( risk, ask ) ) {
			return 'block';
		}
		return asks( risk, ask ) ? 'ask' : 'run';
	}

	/* An Ask first value that gives the same result as the preset is stored as no choice (null). */
	function askValue( tool, value ) {
		return outcome( tool.risk, value ) === outcome( tool.risk, null ) ? null : value;
	}

	/* An off row keeps no queued Ask first change. */
	function dropAsk( tool ) {
		var p = pending[ tool.name ];
		if ( p && Object.prototype.hasOwnProperty.call( p, 'ask' ) ) {
			setPending( tool, 'ask', tool.ask );
		}
	}

	function setPending( tool, key, value ) {
		var p = pending[ tool.name ] || {};
		if ( value === tool[ key ] ) {
			delete p[ key ];
		} else {
			p[ key ] = value;
		}
		if ( Object.keys( p ).length ) {
			pending[ tool.name ] = p;
		} else {
			delete pending[ tool.name ];
		}
		clearStatus();
	}

	/* Status and save bar. */

	function clearStatus() {
		window.clearTimeout( statusTimer );
		statusMsg = '';
	}

	function flashStatus( text, keep ) {
		clearStatus();
		statusMsg = text;
		updateBar();
		if ( ! keep ) {
			statusTimer = window.setTimeout( function () {
				statusMsg = '';
				updateBar();
			}, 3000 );
		}
	}

	function updateBar() {
		var count = pendingCount();
		var bar = el( 'smcp-tools-savebar' );
		var text = statusMsg;
		if ( ! text && count ) {
			text = 1 === count ? T.changesOne : fmt( T.changesMany, count );
		}
		el( 'smcp-tools-status' ).textContent = text;
		bar.hidden = ! ( count || statusMsg );
		el( 'smcp-tools-save' ).disabled = busy || ! count;
		el( 'smcp-tools-discard' ).disabled = busy || ! count;
	}

	window.addEventListener( 'beforeunload', function ( event ) {
		if ( pendingCount() ) {
			event.preventDefault();
			event.returnValue = T.confirmLeave;
		}
	} );

	/* Rendering. */

	function groupLabel( risk ) {
		return T[ RISK_LABELS[ risk ] ];
	}

	function renderChannel() {
		var isTelegram = 'telegram' === channel;
		el( 'smcp-tools-app' ).dataset.channel = channel;
		el( 'smcp-tools-channel-note' ).textContent = data && ! data.policy_shared ? T.telegramNote : ( data ? T.sharedNote : '' );
		var criticalDesc = el( 'smcp-tools-critical-desc' );
		if ( criticalDesc ) {
			criticalDesc.textContent = isTelegram ? T.criticalDescTelegram : T.criticalDescApps;
		}
		Array.prototype.forEach.call( el( 'smcp-tools-presets' ).querySelectorAll( '[data-telegram-only]' ), function ( node ) {
			node.hidden = ! isTelegram;
		} );
	}

	function renderControls() {
		renderChannel();
		if ( ! data ) {
			return;
		}
		Array.prototype.forEach.call( document.querySelectorAll( 'input[name="smcp-tools-preset"]' ), function ( radio ) {
			radio.checked = radio.value === data.policy;
		} );
		var label = T[ PRESET_LABELS[ data.policy_effective ] ] || data.policy_effective;
		el( 'smcp-tools-effective' ).textContent = fmt( T.inForce, label );
		el( 'smcp-tools-critical' ).checked = !! data.critical;
		Array.prototype.forEach.call( document.querySelectorAll( 'input[name="smcp-tools-hold"]' ), function ( radio ) {
			radio.checked = radio.value === data.hold;
		} );
	}

	function addBadge( box, cls, text ) {
		box.appendChild( make( 'span', 'smcp-dash-badge ' + cls, text ) );
	}

	function updateSummary() {
		var box = el( 'smcp-tools-summary' );
		box.textContent = '';
		if ( ! data ) {
			return;
		}
		var on = 0;
		var ask = 0;
		var total = data.tools.length;
		data.tools.forEach( function ( tool ) {
			var v = view( tool );
			if ( v.live ) {
				on++;
			}
			if ( v.askEffective ) {
				ask++;
			}
		} );
		addBadge( box, 'is-ok', fmt( T.summaryCount, on, data.tools.length ) );
		addBadge( box, 'is-warn', fmt( T.summaryAsk, ask ) );
		addBadge( box, '', fmt( T.offCount, total - on ) );
		if ( data.held_count ) {
			addBadge( box, 'is-warn', 1 === data.held_count ? T.heldOne : fmt( T.heldMany, data.held_count ) );
		}
	}

	function refreshRow( row ) {
		var tool = row.tool;
		var v = view( tool );
		row.sw.checked = v.live;
		row.sw.disabled = !! tool.extension_off;
		row.sw.setAttribute( 'aria-label', tool.extension_off ? fmt( T.offInProFor, tool.name ) : tool.name );
		row.el.classList.toggle( 'is-off', ! v.live );
		row.el.classList.toggle( 'is-changed', !! pending[ tool.name ] );
		row.el.classList.toggle( 'is-blocked', v.blocked );
		row.ask.checked = v.askEffective;
		row.ask.disabled = askLocked( tool ) || ! v.live;
		row.askLabel.hidden = 'low' === tool.risk;

		row.chips.textContent = '';
		if ( tool.capability ) {
			row.chips.appendChild( make( 'span', 'smcp-tools-chip is-cap', tool.capability ) );
		}
		if ( tool.held ) {
			var held = make( 'span', 'smcp-tools-chip is-new', T.badgeNew );
			held.title = T.waitingReview;
			row.chips.appendChild( held );
		}
		if ( ! tool.available ) {
			row.chips.appendChild( make( 'span', 'smcp-tools-chip is-note', T.needsWoo ) );
		}
		if ( tool.extension_off ) {
			var pro = make( 'a', 'smcp-tools-chip is-note', T.offInPro );
			var urls = window.smcpTools || {};
			pro.href = data && data.extension_groups && data.extension_groups.length ? '#smcp-tools-extensions' : ( ( 'external' === channel ? urls.connectUrl : urls.settingsUrl ) || urls.connectUrl || '#' );
			pro.title = fmt( T.offInProFor, tool.name );
			row.chips.appendChild( pro );
		}
		if ( v.blocked ) {
			var criticalOff = 'critical' === tool.risk && ! data.critical;
			row.chips.appendChild( make( 'span', 'smcp-tools-chip is-note', criticalOff ? T.blockedCritical : T.blockedStrict ) );
		} else if ( 'low' !== tool.risk && null === v.ask ) {
			row.chips.appendChild( make( 'span', 'smcp-tools-chip', T.fromPreset ) );
		}
	}

	function refreshGroup( group ) {
		var on = 0;
		var eligible = 0;
		var asking = 0;
		group.rows.forEach( function ( row ) {
			var v = view( row.tool );
			if ( v.live ) {
				on++;
			}
			if ( ! askLocked( row.tool ) && v.live ) {
				eligible++;
				if ( v.askEffective ) {
					asking++;
				}
			}
		} );
		group.count.textContent = fmt( T.groupCount, on, group.rows.length );
		if ( group.ask ) {
			group.ask.checked = eligible > 0 && asking === eligible;
			group.ask.indeterminate = asking > 0 && asking < eligible;
		}
	}

	function refreshAll() {
		rows.forEach( refreshRow );
		groups.forEach( refreshGroup );
		updateSummary();
		updateBar();
	}

	function refreshGroupOf( group ) {
		group.rows.forEach( refreshRow );
		refreshGroup( group );
		updateSummary();
		updateBar();
	}

	function setCollapsed( group, isCollapsed ) {
		collapsed[ group.risk ] = isCollapsed;
		paintGroup( group, isCollapsed );
	}

	// Show a group open or closed without changing what the user chose.
	function paintGroup( group, isCollapsed ) {
		group.body.hidden = isCollapsed;
		group.el.classList.toggle( 'is-open', ! isCollapsed );
		group.toggle.setAttribute( 'aria-expanded', isCollapsed ? 'false' : 'true' );
		group.toggle.setAttribute( 'aria-label', fmt( isCollapsed ? T.expandGroup : T.collapseGroup, groupLabel( group.risk ) ) );
	}

	function bulk( group, key, value ) {
		group.rows.forEach( function ( row ) {
			if ( row.el.hidden ) {
				return;
			}
			if ( 'on' === key && ( ! row.tool.available || row.tool.extension_off ) ) {
				return;
			}
			if ( 'on' === key ) {
				setPending( row.tool, 'on', value );
				if ( ! value ) {
					dropAsk( row.tool );
				}
				return;
			}
			var v = view( row.tool );
			if ( askLocked( row.tool ) || ! v.live || ( ! value && v.blocked && null === v.ask ) ) {
				return;
			}
			setPending( row.tool, 'ask', askValue( row.tool, value ) );
		} );
		refreshGroupOf( group );
	}

	function buildRow( tool ) {
		var item = make( 'div', 'smcp-tools-row' );
		var main = make( 'div', 'smcp-tools-row-main' );
		main.appendChild( make( 'span', 'smcp-tools-name', tool.name ) );
		var desc = make( 'span', 'smcp-tools-desc', tool.description );
		desc.title = tool.description;
		main.appendChild( desc );
		var chips = make( 'div', 'smcp-tools-chips' );
		main.appendChild( chips );
		item.appendChild( main );

		var askLabel = make( 'label', 'smcp-tools-ask' );
		var ask = make( 'input' );
		ask.type = 'checkbox';
		ask.setAttribute( 'aria-label', fmt( T.askFirstFor, tool.name ) );
		askLabel.appendChild( ask );
		askLabel.appendChild( make( 'span', '', T.askFirst ) );
		item.appendChild( askLabel );

		var swLabel = make( 'label', 'smcp-dash-switch' );
		var sw = make( 'input' );
		sw.type = 'checkbox';
		sw.setAttribute( 'aria-label', tool.name );
		swLabel.appendChild( sw );
		swLabel.appendChild( make( 'span', 'smcp-dash-switch-track' ) );
		item.appendChild( swLabel );

		var row = { tool: tool, el: item, sw: sw, ask: ask, askLabel: askLabel, chips: chips, search: ( tool.name + ' ' + tool.description ).toLowerCase(), group: null, area: null };

		sw.addEventListener( 'change', function () {
			if ( tool.extension_off ) {
				refreshRow( row );
				return;
			}
			setPending( tool, 'on', sw.checked );
			if ( ! sw.checked ) {
				dropAsk( tool );
			}
			refreshRow( row );
			refreshGroup( row.group );
			updateSummary();
			updateBar();
		} );
		ask.addEventListener( 'change', function () {
			var v = view( tool );
			if ( ! v.live ) {
				refreshRow( row );
				return;
			}
			if ( ! ask.checked && v.blocked && null === v.ask ) {
				ask.checked = false;
				return;
			}
			setPending( tool, 'ask', askValue( tool, ask.checked ) );
			refreshRow( row );
			refreshGroup( row.group );
			updateSummary();
			updateBar();
		} );
		return row;
	}

	function areaSort( a, b ) {
		if ( 'other' === a.key && 'other' !== b.key ) {
			return 1;
		}
		if ( 'other' !== a.key && 'other' === b.key ) {
			return -1;
		}
		return a.label.localeCompare( b.label );
	}

	function buildGroup( risk, tools ) {
		var id = 'smcp-tools-group-body-' + risk;
		var group = { risk: risk, rows: [], areas: [] };

		var box = make( 'section', 'smcp-tools-group' );
		var head = make( 'div', 'smcp-tools-group-head' );
		var toggle = make( 'button', 'smcp-tools-group-toggle' );
		toggle.type = 'button';
		toggle.setAttribute( 'aria-controls', id );
		toggle.appendChild( make( 'span', 'dashicons dashicons-arrow-down-alt2' ) );
		head.appendChild( toggle );
		head.appendChild( make( 'h2', 'smcp-tools-group-title', groupLabel( risk ) ) );
		var count = make( 'span', 'smcp-tools-group-count' );
		head.appendChild( count );

		var actions = make( 'div', 'smcp-tools-group-actions' );
		var enable = make( 'button', 'smcp-dash-btn is-ghost is-sm', T.enableAll );
		enable.type = 'button';
		enable.setAttribute( 'aria-label', fmt( T.enableAllIn, groupLabel( risk ) ) );
		var disable = make( 'button', 'smcp-dash-btn is-ghost is-sm', T.disableAll );
		disable.type = 'button';
		disable.setAttribute( 'aria-label', fmt( T.disableAllIn, groupLabel( risk ) ) );
		actions.appendChild( enable );
		actions.appendChild( disable );
		var ask = null;
		if ( 'low' !== risk ) {
			var askLabel = make( 'label', 'smcp-tools-ask' );
			ask = make( 'input' );
			ask.type = 'checkbox';
			ask.setAttribute( 'aria-label', fmt( T.askFirstIn, groupLabel( risk ) ) );
			askLabel.appendChild( ask );
			askLabel.appendChild( make( 'span', '', T.askFirst ) );
			actions.appendChild( askLabel );
		}
		head.appendChild( actions );
		box.appendChild( head );

		var body = make( 'div', 'smcp-tools-group-body' );
		body.id = id;
		box.appendChild( body );

		var byArea = {};
		tools.forEach( function ( tool ) {
			var key = tool.area && tool.area.key ? tool.area.key : 'other';
			if ( ! byArea[ key ] ) {
				byArea[ key ] = { key: key, label: tool.area && tool.area.label ? tool.area.label : key, rows: [] };
			}
			byArea[ key ].rows.push( buildRow( tool ) );
		} );
		Object.keys( byArea ).map( function ( key ) {
			return byArea[ key ];
		} ).sort( areaSort ).forEach( function ( area ) {
			area.title = make( 'h3', 'smcp-tools-area', area.label );
			body.appendChild( area.title );
			area.rows.sort( function ( a, b ) {
				return a.tool.name.localeCompare( b.tool.name );
			} ).forEach( function ( row ) {
				row.group = group;
				row.area = area;
				body.appendChild( row.el );
				group.rows.push( row );
				rows.push( row );
			} );
			group.areas.push( area );
		} );

		group.el = box;
		group.body = body;
		group.toggle = toggle;
		group.count = count;
		group.ask = ask;

		toggle.addEventListener( 'click', function () {
			var close = 'true' === toggle.getAttribute( 'aria-expanded' );
			if ( isFiltering() ) {
				searchToggled[ group.risk ] = close;
				paintGroup( group, close );
				return;
			}
			setCollapsed( group, close );
		} );
		enable.addEventListener( 'click', function () {
			bulk( group, 'on', true );
		} );
		disable.addEventListener( 'click', function () {
			bulk( group, 'on', false );
		} );
		if ( ask ) {
			ask.addEventListener( 'change', function () {
				bulk( group, 'ask', ask.checked );
			} );
		}
		// Groups start closed; the summary line on each says how many tools are on.
		setCollapsed( group, risk in collapsed ? collapsed[ risk ] : true );
		return group;
	}

	function renderList() {
		var list = el( 'smcp-tools-list' );
		list.textContent = '';
		rows = [];
		groups = [];
		if ( ! data ) {
			return;
		}
		if ( ! data.tools.length ) {
			var card = make( 'div', 'smcp-dash-card smcp-tools-empty-card' );
			card.setAttribute( 'role', 'alert' );
			card.appendChild( make( 'p', '', T.emptyRegistry ) );
			list.appendChild( card );
			refreshAll();
			applyFilter( true );
			return;
		}
		RISKS.forEach( function ( risk ) {
			var tools = data.tools.filter( function ( tool ) {
				return tool.risk === risk;
			} );
			if ( ! tools.length ) {
				return;
			}
			var group = buildGroup( risk, tools );
			groups.push( group );
			list.appendChild( group.el );
		} );
		var empty = make( 'p', 'smcp-dash-muted', T.emptyResults );
		empty.id = 'smcp-tools-empty';
		empty.hidden = true;
		list.appendChild( empty );
		var inactive = make( 'p', 'smcp-dash-muted', '' );
		inactive.id = 'smcp-tools-inactive';
		inactive.setAttribute( 'role', 'status' );
		inactive.hidden = true;
		list.appendChild( inactive );
		refreshAll();
		applyFilter( true );
	}

	function isFiltering() {
		return !! ( el( 'smcp-tools-filter-state' ).value || el( 'smcp-tools-search' ).value.trim() );
	}

	// A search for a supported plugin that is not active says why it has no tools.
	function paintInactive( query ) {
		var note = el( 'smcp-tools-inactive' );
		if ( ! note ) {
			return;
		}
		var labels = ( window.smcpTools && window.smcpTools.inactive ) || [];
		var match = query.length >= 3 ? labels.filter( function ( label ) {
			var name = label.toLowerCase();
			return -1 !== name.indexOf( query ) || -1 !== query.indexOf( name );
		} ) : [];
		note.textContent = match.map( function ( label ) {
			return fmt( T.inactiveHint, label );
		} ).join( ' ' );
		note.hidden = ! match.length;
	}

	function applyFilter( immediate ) {
		var state = el( 'smcp-tools-filter-state' ).value;
		var query = el( 'smcp-tools-search' ).value.trim().toLowerCase();
		if ( ! state && ! query ) {
			searchToggled = {};
		}
		var shown = 0;
		rows.forEach( function ( row ) {
			var v = view( row.tool );
			var ok = true;
			if ( 'on' === state ) {
				ok = v.live;
			} else if ( 'off' === state ) {
				ok = ! v.live;
			} else if ( 'ask' === state ) {
				ok = v.askEffective;
			} else if ( 'held' === state ) {
				ok = row.tool.held;
			}
			if ( ok && query && -1 === row.search.indexOf( query ) ) {
				ok = false;
			}
			row.el.hidden = ! ok;
			if ( ok ) {
				shown++;
			}
		} );
		groups.forEach( function ( group ) {
			var any = false;
			group.areas.forEach( function ( area ) {
				var areaAny = area.rows.some( function ( row ) {
					return ! row.el.hidden;
				} );
				area.title.hidden = ! areaAny;
				any = any || areaAny;
			} );
			group.el.hidden = ! any;
			// While searching or filtering, open the groups that have results.
			var closed = !! collapsed[ group.risk ];
			if ( state || query ) {
				closed = group.risk in searchToggled ? searchToggled[ group.risk ] : ! any;
			}
			paintGroup( group, closed );
		} );
		var empty = el( 'smcp-tools-empty' );
		if ( empty ) {
			empty.hidden = shown > 0;
		}
		paintInactive( query );
		window.clearTimeout( resultsTimer );
		var write = function () {
			el( 'smcp-tools-results' ).textContent = data ? ( 1 === shown ? T.resultsOne : fmt( T.resultsMany, shown ) ) : '';
		};
		if ( immediate ) {
			write();
		} else {
			resultsTimer = window.setTimeout( write, 500 );
		}
	}

	function render() {
		renderControls();
		renderExtensions();
		renderList();
	}

	/* Feature groups an add-on owns (Smart MCP Pro). They save at once through the add-on. */

	function saveExtension( group, option, on ) {
		var sent = channel;
		var body = { channel: sent, group: group, on: on };
		if ( option ) {
			body.option = option;
		}
		clearStatus();
		statusMsg = T.saving;
		setBusy( true );
		return api( 'tools/extension', { method: 'POST', body: body } ).then( function ( res ) {
			setBusy( false );
			if ( sent !== channel ) {
				return;
			}
			data = res;
			render();
			flashStatus( T.saved );
		} ).catch( function ( err ) {
			setBusy( false );
			render();
			flashStatus( fmt( T.saveFailed, err.message ), true );
		} );
	}

	function renderExtensions() {
		var card = el( 'smcp-tools-extensions' );
		var box = el( 'smcp-tools-ext-list' );
		var note = el( 'smcp-tools-ext-note' );
		var groups = data && data.extension_groups ? data.extension_groups : [];
		card.hidden = ! groups.length;
		box.textContent = '';
		note.textContent = 'external' === channel ? note.dataset.base : note.dataset.base + ' ' + T.extSharedNote;
		groups.forEach( function ( group ) {
			var row = make( 'div', 'smcp-tools-ext-row' + ( group.on ? ' is-on' : '' ) );
			var text = make( 'div', 'smcp-tools-ext-text' );
			var id = 'smcp-ext-' + group.key;
			var label = make( 'label', 'smcp-tools-ext-label', group.label );
			label.setAttribute( 'for', id );
			text.appendChild( label );
			text.appendChild( make( 'span', 'smcp-dash-muted', group.description ) );
			if ( group.status ) {
				text.appendChild( make( 'span', 'smcp-tools-ext-status', group.status ) );
			}
			( group.options || [] ).forEach( function ( option ) {
				var sub = make( 'label', 'smcp-tools-ext-sub' );
				var check = make( 'input' );
				check.type = 'checkbox';
				check.checked = !! option.on;
				check.disabled = busy || ! group.on;
				check.addEventListener( 'change', function () {
					saveExtension( group.key, option.key, check.checked );
				} );
				sub.appendChild( check );
				sub.appendChild( document.createTextNode( ' ' + option.label ) );
				text.appendChild( sub );
			} );
			var sw = make( 'label', 'smcp-dash-switch' );
			var input = make( 'input' );
			input.type = 'checkbox';
			input.id = id;
			input.checked = !! group.on;
			input.disabled = busy;
			input.addEventListener( 'change', function () {
				saveExtension( group.key, '', input.checked );
			} );
			sw.appendChild( input );
			sw.appendChild( make( 'span', 'smcp-dash-switch-track' ) );
			row.appendChild( text );
			row.appendChild( sw );
			box.appendChild( row );
		} );
	}

	/* Loading and saving. */

	function setBusy( value ) {
		busy = value;
		updateBar();
	}

	function load() {
		var token = ++loadToken;
		var list = el( 'smcp-tools-list' );
		list.textContent = '';
		list.appendChild( make( 'p', 'smcp-dash-muted', T.loading ) );
		data = null;
		loading = true;
		updateBar();
		renderChannel();
		updateSummary();
		return api( 'tools?channel=' + encodeURIComponent( channel ) ).then( function ( res ) {
			if ( token !== loadToken ) {
				return;
			}
			loading = false;
			data = res;
			render();
			updateBar();
		} ).catch( function ( err ) {
			if ( token !== loadToken ) {
				return;
			}
			loading = false;
			updateBar();
			list.textContent = '';
			list.appendChild( make( 'p', 'smcp-dash-muted', fmt( T.loadFailed, err.message ) ) );
			flashStatus( fmt( T.loadFailed, err.message ), true );
		} );
	}

	function post( path, body, discard ) {
		var sent = channel;
		var before = data ? data.fingerprint : '';
		body.channel = sent;
		clearStatus();
		setBusy( true );
		statusMsg = T.saving;
		updateBar();
		return api( 'tools/' + path, { method: 'POST', body: body } ).then( function ( res ) {
			if ( sent !== channel ) {
				setBusy( false );
				return false;
			}
			data = res;
			if ( discard ) {
				pending = {};
			}
			setBusy( false );
			render();
			flashStatus( T.saved );
			// Only when the tool list AI apps get changed with this save.
			if ( 'external' === channel && before && res.fingerprint && before !== res.fingerprint ) {
				el( 'smcp-tools-reload-note' ).hidden = false;
			}
			return true;
		} ).catch( function ( err ) {
			setBusy( false );
			renderControls();
			flashStatus( fmt( T.saveFailed, err.message ), true );
			return false;
		} );
	}

	/* Events. */

	function bind() {
		// Each tab is a normal link (full page load). Ask first when unsaved choices would be lost.
		Array.prototype.forEach.call( el( 'smcp-tools-channel' ).querySelectorAll( 'a' ), function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				if ( link.dataset.channel === channel ) {
					event.preventDefault();
					return;
				}
				if ( busy ) {
					event.preventDefault();
					return;
				}
				if ( pendingCount() ) {
					if ( ! window.confirm( T.confirmDiscard ) ) {
						event.preventDefault();
						return;
					}
					// Confirmed: skip the second "leave page" prompt.
					pending = {};
				}
			} );
		} );

		Array.prototype.forEach.call( document.querySelectorAll( 'input[name="smcp-tools-preset"]' ), function ( radio ) {
			radio.addEventListener( 'change', function () {
				if ( ! radio.checked ) {
					return;
				}
				if ( ! window.confirm( T.confirmPreset ) ) {
					renderControls();
					return;
				}
				post( 'preset', { policy: radio.value }, true );
			} );
		} );

		el( 'smcp-tools-critical' ).addEventListener( 'change', function ( event ) {
			var on = event.target.checked;
			if ( on && ! window.confirm( T.confirmCritical ) ) {
				renderControls();
				return;
			}
			post( 'critical', { on: on }, false );
		} );

		Array.prototype.forEach.call( document.querySelectorAll( 'input[name="smcp-tools-hold"]' ), function ( radio ) {
			radio.addEventListener( 'change', function () {
				if ( radio.checked ) {
					post( 'hold', { mode: radio.value }, false );
				}
			} );
		} );

		el( 'smcp-tools-reset' ).addEventListener( 'click', function () {
			if ( window.confirm( T.confirmReset ) ) {
				post( 'reset', {}, true );
			}
		} );

		el( 'smcp-tools-filter-state' ).addEventListener( 'change', function () {
			applyFilter( true );
		} );
		el( 'smcp-tools-search' ).addEventListener( 'input', function () {
			applyFilter( false );
		} );

		el( 'smcp-tools-discard' ).addEventListener( 'click', function () {
			pending = {};
			clearStatus();
			load();
		} );
		el( 'smcp-tools-save' ).addEventListener( 'click', function () {
			rows.forEach( function ( row ) {
				if ( ! view( row.tool ).live ) {
					dropAsk( row.tool );
				}
			} );
			if ( pendingCount() ) {
				post( 'choices', { choices: pending }, true );
			} else {
				refreshAll();
			}
		} );
	}

	function init() {
		if ( ! el( 'smcp-tools-app' ) ) {
			return;
		}
		el( 'smcp-tools-ext-note' ).dataset.base = el( 'smcp-tools-ext-note' ).textContent;
		bind();
		load();
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
