/* SmartMCP Chat — vanilla JS chat workspace.
 *
 * Replaces the previous compiled React bundle with a readable, un-minified
 * implementation. It talks to the same REST endpoints and consumes the same
 * server-sent events, so no server changes are required.
 *
 * Global: smartMcp (localized by wp_localize_script) with:
 *   - restUrl  : base REST URL for the smart-mcp/v1 namespace
 *   - nonce    : wp_rest nonce for same-site admin requests
 */
(function () {
	'use strict';

	var root = document.getElementById( 'smart-mcp-root' );
	if ( ! root ) {
		return;
	}

	var restUrl = window.smartMcp && window.smartMcp.restUrl ? window.smartMcp.restUrl : '/wp-json/smart-mcp/v1/';
	// Older localized data has no providerOk; treat that as ready so the chat keeps working.
	var providerOk = ! window.smartMcp || false !== window.smartMcp.providerOk;
	var i18n = window.smartMcp && window.smartMcp.i18n ? window.smartMcp.i18n : {};
	var nonce = window.smartMcp && window.smartMcp.nonce ? window.smartMcp.nonce : '';

	// ---------------------------------------------------------------------
	// Small DOM helpers
	// ---------------------------------------------------------------------

	function el( tag, attrs, children ) {
		var node = document.createElement( tag );
		if ( attrs ) {
			Object.keys( attrs ).forEach( function ( key ) {
				if ( key === 'class' ) {
					node.className = attrs[ key ];
				} else if ( key === 'html' ) {
					node.innerHTML = attrs[ key ];
				} else if ( key === 'dataset' ) {
					Object.keys( attrs[ key ] ).forEach( function ( dk ) {
						node.dataset[ dk ] = attrs[ key ][ dk ];
					} );
				} else if ( key.indexOf( 'on' ) === 0 && typeof attrs[ key ] === 'function' ) {
					node.addEventListener( key.slice( 2 ), attrs[ key ] );
				} else {
					node.setAttribute( key, attrs[ key ] );
				}
			} );
		}
		if ( children ) {
			( Array.isArray( children ) ? children : [ children ] ).forEach( function ( child ) {
				if ( child === null || child === undefined ) {
					return;
				}
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			} );
		}
		return node;
	}

	function esc( text ) {
		var div = document.createElement( 'div' );
		div.textContent = String( text || '' );
		return div.innerHTML;
	}

	function formatTime( iso ) {
		if ( ! iso ) {
			return '';
		}
		var d = new Date( String( iso ).replace( ' ', 'T' ) );
		if ( isNaN( d.getTime() ) ) {
			return '';
		}
		return d.toLocaleTimeString( undefined, { hour: '2-digit', minute: '2-digit' } );
	}

	// ---------------------------------------------------------------------
	// REST helpers
	// ---------------------------------------------------------------------

	function api( method, path, body ) {
		var opts = {
			method: method,
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': nonce
			}
		};
		if ( body !== undefined ) {
			opts.headers[ 'Content-Type' ] = 'application/json';
			opts.body = JSON.stringify( body );
		}
		return fetch( restUrl + path, opts ).then( function ( res ) {
			if ( ! res.ok ) {
				throw new Error( 'HTTP ' + res.status );
			}
			return res.json();
		} );
	}

	// ---------------------------------------------------------------------
	// State
	// ---------------------------------------------------------------------

	var state = {
		conversations: [],
		currentId: 0,
		messages: [],
		streaming: false,
		streamAbort: null
	};

	// ---------------------------------------------------------------------
	// Rendering
	// ---------------------------------------------------------------------

	var sidebarEl, listEl, mainEl, messagesEl, threadEl, inputEl, sendBtn, emptyEl, checkBtn, bannerEl, titleEl, searchEl;
	var hostCheck = null;
	var workingTimer = null;

	var ICONS = {
		plus: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
		search: '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
		sidebar: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16"/></svg>',
		send: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>',
		stop: '<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="2.5"/></svg>',
		chevron: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>',
		key: '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.7-8.7M17 6l2.5 2.5M14.5 8.5 17 11"/></svg>'
	};

	var SUGGESTIONS = [
		'Write a short blog post about our latest news and save it as a draft',
		'Find posts without a featured image and add one',
		'Review the pending comments',
		'What can you do on my site?'
	];

	var SIDE_KEY = 'smcpChatSidebar';

	function setSidebar( open ) {
		root.classList.toggle( 'is-side-closed', ! open );
		try {
			window.localStorage.setItem( SIDE_KEY, open ? '1' : '0' );
		} catch ( e ) {}
	}

	// Size the chat to the space left under the header and any admin notices,
	// so the whole box stays on screen and only the messages scroll.
	function fitToScreen( bodyEl ) {
		var GAP = 16;
		var last = '';
		function fit() {
			var top = bodyEl.getBoundingClientRect().top + window.pageYOffset;
			var height = window.matchMedia( '(max-width: 782px)' ).matches ? '' : Math.max( 460, window.innerHeight - top - GAP ) + 'px';
			if ( height !== last ) {
				last = height;
				bodyEl.style.height = height;
			}
		}
		fit();
		window.addEventListener( 'resize', fit );
		window.addEventListener( 'load', fit );
		// Notices added or dismissed later move the chat up or down.
		if ( window.ResizeObserver ) {
			new window.ResizeObserver( fit ).observe( document.getElementById( 'wpbody-content' ) || document.body );
		}
		// WordPress moves admin notices under the page title after load, and
		// dismissing one removes it; neither always changes the page height.
		if ( window.MutationObserver ) {
			var queued = false;
			new window.MutationObserver( function ( records ) {
				var outside = records.some( function ( r ) { return ! root.contains( r.target ); } );
				if ( outside && ! queued ) {
					queued = true;
					window.requestAnimationFrame( function () {
						queued = false;
						fit();
					} );
				}
			} ).observe( document.getElementById( 'wpbody-content' ) || document.body, { childList: true, subtree: true } );
		}
	}

	function buildLayout() {
		root.className = 'smcp-chat';

		checkBtn = el( 'button', {
			class: 'smcp-chat-side-link smcp-chat-check-btn',
			type: 'button',
			onclick: openSystemCheck
		}, [ el( 'span', { class: 'smcp-chat-check-dot', 'aria-hidden': 'true' } ), 'System check' ] );
		bannerEl = el( 'div', { class: 'smcp-chat-banner', hidden: 'hidden' } );

		searchEl = el( 'input', {
			type: 'search',
			class: 'smcp-chat-search',
			placeholder: 'Search chats',
			'aria-label': 'Search chats',
			oninput: function () { renderConversations(); }
		} );

		sidebarEl = el( 'aside', { class: 'smcp-chat-sidebar', 'aria-label': 'Chats' }, [
			el( 'button', { class: 'smcp-chat-new', type: 'button', onclick: newConversation, html: ICONS.plus + '<span>New chat</span>' } ),
			el( 'label', { class: 'smcp-chat-search-wrap', html: ICONS.search }, [ searchEl ] ),
			el( 'div', { class: 'smcp-chat-sidebar-title' }, 'Recents' ),
			listEl = el( 'ul', { class: 'smcp-chat-list' } ),
			el( 'div', { class: 'smcp-chat-side-foot' }, [ checkBtn ] )
		] );

		titleEl = el( 'div', { class: 'smcp-chat-title' }, 'New chat' );
		var topbar = el( 'div', { class: 'smcp-chat-topbar' }, [
			el( 'button', {
				class: 'smcp-chat-icon-btn',
				type: 'button',
				'aria-label': 'Show or hide chats',
				html: ICONS.sidebar,
				onclick: function () { setSidebar( root.classList.contains( 'is-side-closed' ) ); }
			} ),
			titleEl,
			el( 'button', { class: 'smcp-chat-icon-btn smcp-chat-new-mini', type: 'button', 'aria-label': 'New chat', html: ICONS.plus, onclick: newConversation } )
		] );

		var siteName = window.smartMcp && window.smartMcp.siteName ? window.smartMcp.siteName : '';
		var chips = el( 'div', { class: 'smcp-chat-suggestions' }, SUGGESTIONS.map( function ( text ) {
			return el( 'button', {
				type: 'button',
				class: 'smcp-chat-suggestion',
				onclick: function () {
					inputEl.value = text;
					autosize();
					inputEl.focus();
				}
			}, text );
		} ) );
		var providersLink = window.smartMcp && window.smartMcp.providersUrl ? window.smartMcp.providersUrl : '';
		emptyEl = providerOk ? el( 'div', { class: 'smcp-chat-empty' }, [
			el( 'h2', {}, 'What can I help you with?' ),
			el( 'p', {}, siteName ? 'Ask in plain words. I work directly on ' + siteName + '.' : 'Ask in plain words. I work directly on your site.' ),
			chips
		] ) : el( 'div', { class: 'smcp-chat-empty smcp-chat-setup' }, [
			el( 'span', { class: 'smcp-chat-setup-icon', 'aria-hidden': 'true', html: ICONS.key } ),
			el( 'h2', {}, i18n.noProviderTitle || 'Add an AI provider first' ),
			el( 'p', {}, i18n.noProviderText || 'The chat needs an AI provider and its API key. Add one on the AI Providers page, then come back here to chat.' ),
			el( 'a', { class: 'smcp-chat-setup-btn', href: providersLink }, i18n.noProviderButton || 'Add a provider' )
		] );

		threadEl = el( 'div', { class: 'smcp-chat-thread' }, [ emptyEl ] );
		messagesEl = el( 'div', { class: 'smcp-chat-messages' }, [ threadEl ] );

		var model = window.smartMcp && window.smartMcp.model ? window.smartMcp.model : '';
		var providersUrl = window.smartMcp && window.smartMcp.providersUrl ? window.smartMcp.providersUrl : '';
		var composer = el( 'div', { class: 'smcp-chat-composer-wrap' }, [
			el( 'div', { class: 'smcp-chat-composer' }, [
				el( 'textarea', {
					class: 'smcp-chat-input',
					rows: '1',
					placeholder: providerOk ? 'Message Smart MCP…' : ( i18n.noProviderInput || 'Add an AI provider to start chatting' ),
					'aria-label': 'Message',
					onkeydown: onInputKeydown,
					oninput: function () { autosize(); }
				} ),
				el( 'div', { class: 'smcp-chat-composer-actions' }, [
					model ? el( 'a', { class: 'smcp-chat-model', href: providersUrl, title: 'Change the model in Settings > AI providers' }, model ) : el( 'span' ),
					sendBtn = el( 'button', {
						class: 'smcp-chat-send',
						type: 'button',
						'aria-label': 'Send message',
						html: ICONS.send,
						onclick: function () {
							if ( state.streaming ) {
								stopMessage();
							} else {
								sendMessage();
							}
						}
					} )
				] )
			] ),
			providerOk
				? el( 'p', { class: 'smcp-chat-hint' }, 'Enter to send, Shift+Enter for a new line. Big jobs work best in smaller steps.' )
				: el( 'p', { class: 'smcp-chat-hint is-warn' }, [
					( i18n.noProviderNotice || 'No AI provider is set up, so new messages cannot be sent. Your earlier chats can still be read.' ) + ' ',
					el( 'a', { href: providersLink }, i18n.noProviderButton || 'Add a provider' )
				] )
		] );

		mainEl = el( 'div', { class: 'smcp-chat-main' }, [ topbar, bannerEl, messagesEl, composer ] );

		var bodyEl = el( 'div', { class: 'smcp-chat-body' }, [ sidebarEl, mainEl ] );
		root.appendChild( bodyEl );
		fitToScreen( bodyEl );

		inputEl = root.querySelector( '.smcp-chat-input' );
		if ( ! providerOk ) {
			inputEl.disabled = true;
			sendBtn.disabled = true;
			root.classList.add( 'is-no-provider' );
		}

		var side = '';
		try {
			side = window.localStorage.getItem( SIDE_KEY ) || '';
		} catch ( e ) {}
		setSidebar( '0' !== side && window.innerWidth > 960 );
	}

	// The message box grows with the text, up to a limit.
	function autosize() {
		inputEl.style.height = 'auto';
		inputEl.style.height = Math.min( inputEl.scrollHeight, 220 ) + 'px';
	}

	function updateTitle() {
		var conv = state.conversations.filter( function ( c ) { return c.id === state.currentId; } )[ 0 ];
		titleEl.textContent = conv ? ( conv.title || 'Untitled' ) : 'New chat';
		root.classList.toggle( 'is-empty', ! state.messages.length );
	}

	// ---------------------------------------------------------------------
	// Conversations
	// ---------------------------------------------------------------------

	function loadConversations() {
		api( 'GET', 'conversations' ).then( function ( data ) {
			state.conversations = data.conversations || [];
			renderConversations();
		} ).catch( function () {
			renderConversations();
		} );
	}

	function renderConversations() {
		listEl.innerHTML = '';
		updateTitle();
		var query = searchEl && searchEl.value ? searchEl.value.trim().toLowerCase() : '';
		var shown = state.conversations.filter( function ( conv ) {
			return ! query || String( conv.title || 'Untitled' ).toLowerCase().indexOf( query ) !== -1;
		} );
		if ( ! shown.length ) {
			listEl.appendChild( el( 'li', { class: 'smcp-chat-list-empty' }, query ? 'No chats match.' : 'No chats yet.' ) );
			return;
		}
		shown.forEach( function ( conv ) {
			var item = el( 'li', { class: 'smcp-chat-list-item' + ( conv.id === state.currentId ? ' is-active' : '' ) }, [
				el( 'button', {
					class: 'smcp-chat-list-link',
					title: conv.title || 'Untitled',
					onclick: function () { openConversation( conv.id ); },
					ondblclick: function () { startRename( item, conv ); }
				}, conv.title || 'Untitled' ),
				el( 'button', {
					class: 'smcp-chat-list-action smcp-chat-list-rename',
					title: 'Rename conversation',
					'aria-label': 'Rename conversation',
					html: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>',
					onclick: function () { startRename( item, conv ); }
				} ),
				el( 'button', {
					class: 'smcp-chat-list-action smcp-chat-list-delete',
					title: 'Delete conversation',
					'aria-label': 'Delete conversation',
					onclick: function () { deleteConversation( conv.id ); }
				}, '×' )
			] );
			listEl.appendChild( item );
		} );
	}

	// Inline rename: Enter or clicking away saves, Escape cancels.
	function startRename( item, conv ) {
		if ( item.classList.contains( 'is-renaming' ) ) {
			return;
		}
		var original = conv.title || '';
		var done = false;
		var input = el( 'input', {
			type: 'text',
			class: 'smcp-chat-list-input',
			maxlength: '120',
			'aria-label': 'Conversation name'
		} );
		input.value = original;

		function finish( save ) {
			if ( done ) {
				return;
			}
			done = true;
			var title = input.value.trim();
			if ( ! save || ! title || title === original ) {
				renderConversations();
				return;
			}
			conv.title = title;
			renderConversations();
			api( 'POST', 'conversations/' + conv.id, { title: title } ).then( function ( data ) {
				if ( data && data.title ) {
					conv.title = data.title;
					renderConversations();
				}
			} ).catch( function () {
				conv.title = original;
				renderConversations();
				window.alert( 'Could not rename the conversation.' );
			} );
		}

		input.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Enter' ) {
				e.preventDefault();
				finish( true );
			} else if ( e.key === 'Escape' ) {
				e.preventDefault();
				finish( false );
			}
		} );
		input.addEventListener( 'blur', function () { finish( true ); } );

		item.classList.add( 'is-renaming' );
		item.innerHTML = '';
		item.appendChild( input );
		input.focus();
		input.select();
	}

	function newConversation() {
		if ( state.streaming ) {
			return;
		}
		state.currentId = 0;
		state.messages = [];
		renderMessages();
		renderConversations();
		if ( window.innerWidth <= 960 ) {
			setSidebar( false );
		}
		inputEl.focus();
	}

	function openConversation( id ) {
		if ( state.streaming ) {
			return;
		}
		state.currentId = id;
		loadMessages( id );
		renderConversations();
		if ( window.innerWidth <= 960 ) {
			setSidebar( false );
		}
	}

	function deleteConversation( id ) {
		if ( state.streaming ) {
			return;
		}
		if ( ! window.confirm( 'Delete this conversation?' ) ) {
			return;
		}
		api( 'DELETE', 'conversations/' + id ).then( function () {
			if ( state.currentId === id ) {
				state.currentId = 0;
				state.messages = [];
				renderMessages();
			}
			loadConversations();
		} ).catch( function () {
			window.alert( 'Could not delete the conversation.' );
		} );
	}

	function loadMessages( id ) {
		api( 'GET', 'conversations/' + id + '/messages' ).then( function ( data ) {
			state.messages = data.messages || [];
			renderMessages();
		} ).catch( function () {
			state.messages = [];
			renderMessages();
		} );
	}

	// ---------------------------------------------------------------------
	// Messages
	// ---------------------------------------------------------------------

	function renderMessages() {
		threadEl.innerHTML = '';
		updateTitle();
		if ( ! state.messages.length ) {
			threadEl.appendChild( emptyEl );
			return;
		}
		state.messages.forEach( function ( msg ) {
			// Turns that only called tools are saved with no text; skip them.
			if ( 'user' !== msg.role && '' === String( msg.content || '' ).trim() ) {
				return;
			}
			threadEl.appendChild( renderMessage( msg.role, msg.content ) );
		} );
		scrollToBottom();
	}

	function renderMessage( role, content ) {
		var isUser = role === 'user';
		var bubble = el( 'div', { class: 'smcp-chat-bubble' }, [
			el( 'div', { class: 'smcp-chat-bubble-content' }, renderContent( content ) )
		] );
		return el( 'div', { class: 'smcp-chat-msg ' + ( isUser ? 'is-user' : 'is-assistant' ) }, [ bubble ] );
	}

	function renderContent( content ) {
		var container = el( 'div', { class: 'smcp-chat-markdown' } );
		container.appendChild( renderMarkdown( String( content || '' ) ) );
		return container;
	}

	/**
	 * Small, safe Markdown renderer for assistant replies.
	 *
	 * Text is HTML-escaped before any formatting is applied, and links are
	 * only created for http(s) URLs, so model output can never inject markup.
	 * Supports paragraphs, line breaks, headings (shown as bold lines),
	 * bullet and numbered lists, code blocks, inline code, bold, italics
	 * and links.
	 */
	function renderMarkdown( text ) {
		var frag = document.createDocumentFragment();
		var lines = text.replace( /\r\n?/g, '\n' ).split( '\n' );
		var para = [];
		var list = null;
		var listType = '';
		var code = null;

		function flushPara() {
			if ( para.length ) {
				frag.appendChild( el( 'p', { class: 'smcp-chat-para', html: para.map( inlineMarkup ).join( '<br>' ) } ) );
				para = [];
			}
		}
		function flushList() {
			if ( list ) {
				frag.appendChild( list );
				list = null;
				listType = '';
			}
		}

		lines.forEach( function ( line ) {
			if ( /^\s*```/.test( line ) ) {
				if ( code ) {
					frag.appendChild( el( 'pre', { class: 'smcp-chat-code' }, code.join( '\n' ) ) );
					code = null;
				} else {
					flushPara();
					flushList();
					code = [];
				}
				return;
			}
			if ( code ) {
				code.push( line );
				return;
			}

			var bullet = line.match( /^\s*[-*•]\s+(.*)$/ );
			var number = line.match( /^\s*\d+[.)]\s+(.*)$/ );
			if ( bullet || number ) {
				var type = bullet ? 'ul' : 'ol';
				flushPara();
				if ( listType !== type ) {
					flushList();
					list = el( type, { class: 'smcp-chat-list-md' } );
					listType = type;
				}
				list.appendChild( el( 'li', { html: inlineMarkup( ( bullet || number )[ 1 ] ) } ) );
				return;
			}

			if ( '' === line.trim() ) {
				flushPara();
				flushList();
				return;
			}

			var heading = line.match( /^\s*#{1,6}\s+(.*)$/ );
			if ( heading ) {
				flushPara();
				flushList();
				frag.appendChild( el( 'p', { class: 'smcp-chat-para smcp-chat-heading', html: inlineMarkup( heading[ 1 ].replace( /\*\*/g, '' ) ) } ) );
				return;
			}

			flushList();
			para.push( line );
		} );

		if ( code ) {
			frag.appendChild( el( 'pre', { class: 'smcp-chat-code' }, code.join( '\n' ) ) );
		}
		flushPara();
		flushList();
		return frag;
	}

	// Only links to this site are clickable; links to other sites are shown as text for safety.
	var siteHosts = window.smartMcp && window.smartMcp.siteHosts ? window.smartMcp.siteHosts : [ window.location.hostname ];

	function isSiteLink( url ) {
		try {
			var parsed = new URL( url.replace( /&amp;/g, '&' ) );
			return ( 'https:' === parsed.protocol || 'http:' === parsed.protocol ) && siteHosts.indexOf( parsed.hostname ) !== -1;
		} catch ( e ) {
			return false;
		}
	}

	// url and label are already HTML-escaped.
	function linkMarkup( label, url ) {
		if ( isSiteLink( url ) ) {
			return '<a href="' + url.replace( /"/g, '%22' ).replace( /'/g, '%27' ) + '" target="_blank" rel="noopener noreferrer">' + label + '</a>';
		}
		return '<span class="smcp-chat-extlink" title="External link, shown as text for safety">' + label + ( label === url ? '' : ' (' + url + ')' ) + '</span>';
	}

	function inlineMarkup( line ) {
		// Escape first. Code spans and links are set aside so nothing inside them is formatted.
		var held = [];
		var hold = function ( html ) {
			held.push( html );
			return '\u0000' + ( held.length - 1 ) + '\u0000';
		};
		var out = esc( line )
			.replace( /`([^`]+)`/g, function ( m, inner ) {
				return hold( '<code>' + inner + '</code>' );
			} )
			.replace( /\[([^\]]+)\]\((https?:\/\/[^\s)"'<>]+)\)/g, function ( m, label, url ) {
				return hold( linkMarkup( label, url ) );
			} )
			.replace( /(^|[\s(])(https?:\/\/[^\s<>()"']+?)(?=[.,!?:;]?(?:\s|\)|$))/g, function ( m, before, url ) {
				return before + hold( isSiteLink( url ) ? linkMarkup( url, url ) : url );
			} );
		out = out
			.replace( /\*\*([^*]+?)\*\*/g, '<strong>$1</strong>' )
			.replace( /__([^_]+?)__/g, '<strong>$1</strong>' )
			.replace( /(^|[\s(])\*([^*\s][^*]*?)\*(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>' )
			.replace( /(^|[\s(])_([^_\s][^_]*?)_(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>' );
		return out.replace( /\u0000(\d+)\u0000/g, function ( m, i ) {
			return held[ Number( i ) ];
		} );
	}

	function isNearBottom() {
		return messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight < 120;
	}

	function scrollToBottom() {
		messagesEl.scrollTop = messagesEl.scrollHeight;
	}

	// ---------------------------------------------------------------------
	// Streaming chat
	// ---------------------------------------------------------------------

	function onInputKeydown( e ) {
		if ( e.key === 'Enter' && ! e.shiftKey ) {
			e.preventDefault();
			sendMessage();
		}
	}

	function sendMessage( preset ) {
		var text = 'string' === typeof preset ? preset : inputEl.value.trim();
		if ( ! text || state.streaming || ! providerOk ) {
			return;
		}
		if ( 'string' !== typeof preset ) {
			inputEl.value = '';
			autosize();
		}

		// Show the user message immediately. Append instead of re-rendering,
		// so earlier streamed replies, tool cards and approvals stay on screen.
		if ( ! state.messages.length && emptyEl.parentNode ) {
			emptyEl.parentNode.removeChild( emptyEl );
		}
		state.messages.push( { role: 'user', content: text } );
		root.classList.remove( 'is-empty' );
		threadEl.appendChild( renderMessage( 'user', text ) );

		// Assistant placeholder.
		var assistantEl = el( 'div', { class: 'smcp-chat-msg is-assistant' }, [
			el( 'div', { class: 'smcp-chat-bubble' }, [
				el( 'div', { class: 'smcp-chat-bubble-content' }, [
					el( 'div', { class: 'smcp-chat-thinking' }, 'Thinking…' )
				] )
			] )
		] );
		threadEl.appendChild( assistantEl );
		scrollToBottom();

		var contentEl = assistantEl.querySelector( '.smcp-chat-bubble-content' );
		var full = '';
		var conversationId = state.currentId;

		state.streaming = true;
		setSendDisabled( true );

		var body = { message: text };
		try {
			body.timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
		} catch ( e ) {}
		if ( conversationId ) {
			body.conversation_id = conversationId;
		}

		var controller = new AbortController();
		state.streamAbort = controller;
		state.streamConversation = conversationId || null;
		state.startedAt = Date.now();
		startWorkingTimer();

		var gotEnd = false;
		var sawWork = false;

		fetch( restUrl + 'chat', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce
			},
			body: JSON.stringify( body ),
			signal: controller.signal
		} ).then( function ( res ) {
			if ( ! res.ok ) {
				return res.text().then( function ( text ) {
					throw failure( 'http', res.status, text );
				} );
			}
			if ( ( res.headers.get( 'content-type' ) || '' ).indexOf( 'text/event-stream' ) === -1 ) {
				throw failure( 'not-stream', res.status, '' );
			}
			return res.body.getReader();
		} ).then( function ( reader ) {
			var buffer = '';
			return pump( reader, buffer, contentEl, function ( event, data ) {
				if ( event === 'delta' ) {
					full += data.content || '';
				}
				if ( event === 'done' || event === 'error' ) {
					gotEnd = true;
				}
				if ( event === 'tool_result' || event === 'progress' ) {
					sawWork = true;
				}
				return handleEvent( event, data, contentEl, function ( newId ) {
					conversationId = newId;
					state.streamConversation = newId;
				} );
			} );
		} ).then( function () {
			if ( ! gotEnd ) {
				throw failure( 'cut', 200, '' );
			}
		} ).catch( function ( err ) {
			if ( err.name === 'AbortError' ) {
				if ( state.stopped ) {
					clearThinking( contentEl );
					closeTextBlock( contentEl );
					contentEl.appendChild( el( 'p', { class: 'smcp-chat-stopped' }, 'Stopped. Anything finished before you stopped is saved, and you can ask the AI to undo it.' ) );
				}
				return;
			}
			clearThinking( contentEl );
			if ( ! err.kind ) {
				err = failure( 'cut', 0, '' );
			}
			appendProblem( contentEl, explainFailure( err, Date.now() - state.startedAt, sawWork ) );
		} ).finally( function () {
			stopWorkingTimer();
			closeActivity( contentEl, true );
			if ( full ) {
				state.messages.push( { role: 'assistant', content: full } );
			}
			state.streaming = false;
			state.stopped = false;
			state.streamConversation = null;
			flushFollowups();
			state.streamAbort = null;
			setSendDisabled( false );
			if ( clearThinking( contentEl ) ) {
				appendProblem( contentEl, {
					title: 'No reply came back',
					text: 'The AI finished without writing an answer. Please send your message again, or ask in a different way.',
					actions: [ 'retry' ]
				} );
			}
			if ( conversationId && conversationId !== state.currentId ) {
				state.currentId = conversationId;
				loadConversations();
			}
		} );
	}

	/**
	 * A failure with a kind, the HTTP status and the response body.
	 */
	function failure( kind, status, body ) {
		var err = new Error( kind );
		err.kind = kind;
		err.status = status;
		err.body = body || '';
		return err;
	}

	function duration( ms ) {
		var total = Math.round( ms / 1000 );
		if ( total < 3 ) {
			return 'a moment';
		}
		var min = Math.floor( total / 60 );
		var sec = total % 60;
		return min ? min + ' min ' + sec + ' s' : sec + ' seconds';
	}

	/**
	 * Turn a failure into a title, a plain explanation and next steps.
	 */
	function explainFailure( err, elapsed, sawWork ) {
		var saved = sawWork ? ' Steps the AI finished before that are saved; you can see them in Smart MCP > Audit Log.' : '';
		var code = '';
		try {
			code = ( JSON.parse( err.body ) || {} ).code || '';
		} catch ( e ) {
			code = '';
		}
		if ( ! navigator.onLine ) {
			return { title: 'You are offline', text: 'Your device lost its internet connection. Check it, then send the message again.', actions: [ 'retry' ] };
		}
		if ( 'rest_cookie_invalid_nonce' === code || 401 === err.status || 403 === err.status ) {
			return { title: 'Your login session ended', text: 'WordPress needs you to sign in again. Reload this page, then send your message again.', actions: [ 'reload' ] };
		}
		if ( 404 === err.status ) {
			return { title: 'The chat could not reach your site', text: 'The WordPress REST API (/wp-json/) is blocked or turned off, often by a security plugin or a server rule. Allow /wp-json/smart-mcp/ in that plugin, or ask your host.', actions: [ 'check' ] };
		}
		if ( 413 === err.status ) {
			return { title: 'The message was too large', text: 'Your server refused a request this big. Send a shorter message or split the text into parts.', actions: [] };
		}
		if ( 429 === err.status ) {
			return { title: 'Too many requests', text: 'Your host or a firewall is limiting requests to your site. Wait a minute, then try again.', actions: [ 'retry' ] };
		}
		if ( 500 === err.status ) {
			return { title: 'Your site hit a server error', text: 'A PHP error stopped the request after ' + duration( elapsed ) + '. Your hosting error log has the details. If it keeps happening, contact your host or our support with the time it happened.' + saved, actions: [ 'retry', 'check' ] };
		}
		if ( err.status >= 502 && err.status <= 530 ) {
			return { title: 'Your host stopped the request', text: 'The task ran for ' + duration( elapsed ) + ', longer than your hosting allows for one request.' + saved + ' Ask the AI to continue, or to do the job in smaller steps.', actions: [ 'continue', 'check' ] };
		}
		if ( 'not-stream' === err.kind ) {
			return { title: 'Something blocked the reply', text: 'Your site answered with a web page instead of a chat reply. A security, cache or maintenance plugin may be intercepting /wp-json/. Exclude /wp-json/smart-mcp/ from it, or ask your host.', actions: [ 'check' ] };
		}
		if ( 'cut' === err.kind ) {
			return { title: 'The connection closed before the AI finished', text: 'It closed after ' + duration( elapsed ) + '. Your host or a proxy probably limits how long one request can run.' + saved + ' Ask the AI to continue, or to work in smaller steps. The system check shows what your hosting allows.', actions: [ 'continue', 'check' ] };
		}
		return { title: 'Something went wrong', text: 'The request did not finish (' + ( err.status ? 'HTTP ' + err.status : err.message ) + '). Please try again.' + saved, actions: [ 'retry', 'check' ] };
	}

	/**
	 * Show a problem card with next steps.
	 */
	function appendProblem( contentEl, problem ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
		var last = state.messages.filter( function ( m ) { return 'user' === m.role; } ).pop();
		var labels = { retry: 'Try again', 'continue': 'Continue', check: 'Run system check', reload: 'Reload page' };
		var buttons = ( problem.actions || [] ).map( function ( action ) {
			return el( 'button', {
				type: 'button',
				class: 'smcp-btn ' + ( 'check' === action ? 'smcp-btn-secondary' : 'smcp-btn-primary' ),
				onclick: function () {
					if ( 'check' === action ) {
						openSystemCheck();
					} else if ( 'reload' === action ) {
						window.location.reload();
					} else if ( 'continue' === action ) {
						sendMessage( 'Continue where you stopped. Work in small steps.' );
					} else if ( last ) {
						sendMessage( last.content );
					}
				}
			}, labels[ action ] || action );
		} );
		var card = el( 'div', { class: 'smcp-chat-error smcp-chat-problem', role: 'alert' }, [
			el( 'strong', {}, problem.title ),
			el( 'p', {}, problem.text )
		] );
		if ( buttons.length ) {
			card.appendChild( el( 'div', { class: 'smcp-chat-problem-actions' }, buttons ) );
		}
		contentEl.appendChild( card );
		scrollToBottom();
	}

	/**
	 * While a reply runs, show how long it has been working.
	 */
	function startWorkingTimer() {
		stopWorkingTimer();
		workingTimer = window.setInterval( function () {
			var node = messagesEl.querySelector( '.smcp-chat-thinking' );
			if ( ! node || ! state.startedAt ) {
				return;
			}
			var seconds = Math.round( ( Date.now() - state.startedAt ) / 1000 );
			var base = node.getAttribute( 'data-label' ) || node.textContent;
			node.setAttribute( 'data-label', base );
			node.textContent = seconds < 15 ? base : base + ' ' + duration( seconds * 1000 ) + ( seconds >= 45 ? '. Long tasks can take a few minutes; keep this page open.' : '' );
		}, 1000 );
	}

	function stopWorkingTimer() {
		if ( workingTimer ) {
			window.clearInterval( workingTimer );
			workingTimer = null;
		}
	}

	// ---------------------------------------------------------------------
	// System check
	// ---------------------------------------------------------------------

	function loadHostCheck() {
		api( 'GET', 'host-check' ).then( function ( data ) {
			hostCheck = data;
			renderCheckState();
		} ).catch( function () {} );
	}

	function renderCheckState() {
		if ( ! hostCheck ) {
			return;
		}
		checkBtn.setAttribute( 'data-status', hostCheck.summary );
		var key = 'smcpCheckDismissed';
		var dismissed = '';
		try {
			dismissed = window.localStorage.getItem( key ) || '';
		} catch ( e ) {
			dismissed = '';
		}
		var problems = hostCheck.checks.filter( function ( c ) { return 'ok' !== c.status; } );
		var signature = problems.map( function ( c ) { return c.id + ':' + c.status; } ).join( ',' );
		bannerEl.innerHTML = '';
		if ( ! problems.length || dismissed === signature ) {
			bannerEl.hidden = true;
			return;
		}
		bannerEl.hidden = false;
		bannerEl.className = 'smcp-chat-banner is-' + hostCheck.summary;
		bannerEl.appendChild( el( 'span', {}, 'fail' === hostCheck.summary ?
			'Your hosting can cut off longer AI tasks. See what to change for the best chat experience.' :
			'Check your hosting settings once for the best chat experience.' ) );
		bannerEl.appendChild( el( 'button', { type: 'button', class: 'smcp-btn smcp-btn-secondary', onclick: openSystemCheck }, 'View system check' ) );
		bannerEl.appendChild( el( 'button', {
			type: 'button',
			class: 'smcp-chat-banner-close',
			'aria-label': 'Dismiss',
			onclick: function () {
				try {
					window.localStorage.setItem( key, signature );
				} catch ( e ) {}
				bannerEl.hidden = true;
			}
		}, '×' ) );
	}

	function openSystemCheck() {
		var existing = document.querySelector( '.smcp-check-overlay' );
		if ( existing ) {
			existing.parentNode.removeChild( existing );
		}
		var body = el( 'div', { class: 'smcp-check-body' }, el( 'p', {}, 'Checking your server…' ) );
		var testStatus = el( 'p', { class: 'smcp-check-test-status' }, 'Sends a reply in small parts for 30 seconds, like a long AI task.' );
		var testBtn = el( 'button', { type: 'button', class: 'smcp-btn smcp-btn-primary' }, 'Run live reply test' );
		var overlay;
		var onKey;
		var close = function () {
			if ( overlay.parentNode ) {
				overlay.parentNode.removeChild( overlay );
			}
			document.removeEventListener( 'keydown', onKey );
			checkBtn.focus();
		};
		onKey = function ( e ) {
			if ( 'Escape' === e.key ) {
				close();
			}
		};
		var closeBtn = el( 'button', { type: 'button', class: 'smcp-check-close', 'aria-label': 'Close', onclick: close }, '×' );
		overlay = el( 'div', { class: 'smcp-check-overlay' }, [
			el( 'div', { class: 'smcp-check-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'smcp-check-title' }, [
				el( 'div', { class: 'smcp-check-head' }, [
					el( 'div', {}, [
						el( 'h2', { id: 'smcp-check-title' }, 'System check' ),
						el( 'p', {}, 'What the chat needs from your hosting, compared with your server.' )
					] ),
					closeBtn
				] ),
				body,
				el( 'div', { class: 'smcp-check-test' }, [ testBtn, testStatus ] ),
				el( 'p', { class: 'smcp-check-foot' }, 'Your host can change most of these in its control panel. For very long jobs, Claude, ChatGPT and other AI apps connected on Smart MCP > Connections do not depend on these limits.' )
			] )
		] );
		overlay.addEventListener( 'click', function ( e ) {
			if ( e.target === overlay ) {
				close();
			}
		} );
		root.appendChild( overlay );
		document.addEventListener( 'keydown', onKey );
		closeBtn.focus();
		testBtn.onclick = function () {
			runStreamTest( testBtn, testStatus, body );
		};
		api( 'GET', 'host-check' ).then( function ( data ) {
			hostCheck = data;
			renderCheckState();
			renderCheckTable( body );
		} ).catch( function () {
			body.innerHTML = '';
			body.appendChild( el( 'p', {}, 'The check could not run. Reload the page and try again.' ) );
		} );
	}

	function renderCheckTable( body ) {
		var icons = { ok: '✓', warn: '!', fail: '✕' };
		var names = { ok: 'Good', warn: 'Check', fail: 'Problem' };
		body.innerHTML = '';
		var rows = hostCheck.checks.map( function ( c ) {
			var label = el( 'td', {}, [ el( 'strong', {}, c.label ) ] );
			if ( 'ok' !== c.status && c.help ) {
				label.appendChild( el( 'p', {}, c.help ) );
			}
			return el( 'tr', { class: 'is-' + c.status }, [
				el( 'td', {}, [ el( 'span', { class: 'smcp-check-icon', title: names[ c.status ] || '' }, icons[ c.status ] || '' ) ] ),
				label,
				el( 'td', {}, c.recommended ),
				el( 'td', {}, c.current )
			] );
		} );
		body.appendChild( el( 'table', { class: 'smcp-check-table' }, [
			el( 'thead', {}, el( 'tr', {}, [ el( 'th', {}, '' ), el( 'th', {}, 'Check' ), el( 'th', {}, 'Recommended' ), el( 'th', {}, 'Your site' ) ] ) ),
			el( 'tbody', {}, rows )
		] ) );
	}

	function hostName( headers ) {
		var server = ( headers.get( 'server' ) || '' ).toLowerCase();
		if ( headers.get( 'cf-ray' ) || 'cloudflare' === server ) {
			return 'Cloudflare';
		}
		if ( 'hcdn' === server ) {
			return 'Hostinger';
		}
		if ( headers.get( 'x-sucuri-id' ) ) {
			return 'Sucuri';
		}
		if ( server.indexOf( 'litespeed' ) !== -1 ) {
			return 'LiteSpeed';
		}
		return server.split( '/' )[ 0 ];
	}

	function runStreamTest( button, status, body ) {
		button.disabled = true;
		var start = Date.now();
		var firstTick = 0;
		var lastTick = 0;
		var ticks = 0;
		var done = false;
		var server = '';
		status.textContent = 'Testing… 0 of 30 seconds';
		fetch( restUrl + 'host-check/stream', {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': nonce }
		} ).then( function ( res ) {
			server = hostName( res.headers );
			if ( ! res.ok || ! res.body ) {
				throw failure( 'http', res.status, '' );
			}
			var reader = res.body.getReader();
			var decoder = new TextDecoder();
			var buffer = '';
			var read = function () {
				return reader.read().then( function ( chunk ) {
					if ( chunk.done ) {
						return;
					}
					buffer += decoder.decode( chunk.value );
					var parts = buffer.split( '\n\n' );
					buffer = parts.pop();
					parts.forEach( function ( block ) {
						if ( block.indexOf( 'event: tick' ) === 0 ) {
							ticks++;
							lastTick = Date.now();
							firstTick = firstTick || lastTick;
							status.textContent = 'Testing… ' + Math.round( ( lastTick - start ) / 1000 ) + ' of 30 seconds';
						} else if ( block.indexOf( 'event: done' ) === 0 ) {
							done = true;
						}
					} );
					return read();
				} );
			};
			return read();
		} ).catch( function () {} ).then( function () {
			var seconds = Math.round( ( ( lastTick || Date.now() ) - start ) / 1000 );
			var buffered = ticks > 2 && ( lastTick - firstTick ) < 3000;
			return api( 'POST', 'host-check/result', { complete: done, buffered: buffered, seconds: seconds, server: server } ).then( function ( data ) {
				hostCheck = data;
				renderCheckState();
				renderCheckTable( body );
				if ( done && ! buffered ) {
					status.textContent = 'Live replies work on your hosting.';
				} else if ( buffered ) {
					status.textContent = 'Replies arrive all at once on your hosting. See the Live replies row.';
				} else {
					status.textContent = 'Your hosting closed the connection after ' + seconds + ' seconds. See the Live replies row.';
				}
			} );
		} ).catch( function () {
			status.textContent = 'The test could not finish. Reload the page and try again.';
		} ).finally( function () {
			button.disabled = false;
		} );
	}

	function setSendDisabled( busy ) {
		sendBtn.disabled = false;
		sendBtn.innerHTML = busy ? ICONS.stop : ICONS.send;
		sendBtn.classList.toggle( 'is-stop', busy );
		sendBtn.setAttribute( 'aria-label', busy ? 'Stop the AI' : 'Send message' );
		sendBtn.title = busy ? 'Stop' : 'Send';
	}

	/**
	 * Stop the running reply: ask the server to stop after the current step, then close the stream.
	 */
	function stopMessage() {
		if ( ! state.streaming || state.stopped ) {
			return;
		}
		state.stopped = true;
		sendBtn.disabled = true;
		var finish = function () {
			if ( state.streamAbort ) {
				state.streamAbort.abort();
			}
		};
		if ( state.streamConversation ) {
			api( 'POST', 'chat/stop', { conversation_id: state.streamConversation } ).then( finish, finish );
		} else {
			finish();
		}
	}

	function pump( reader, buffer, contentEl, onEvent ) {
		return reader.read().then( function ( chunk ) {
			if ( chunk.done ) {
				return;
			}
			buffer += new TextDecoder().decode( chunk.value );
			var parts = buffer.split( '\n\n' );
			buffer = parts.pop();
			parts.forEach( function ( block ) {
				parseSse( block, contentEl, onEvent );
			} );
			return pump( reader, buffer, contentEl, onEvent );
		} );
	}

	function parseSse( block, contentEl, onEvent ) {
		var event = 'message';
		var data = '';
		block.split( '\n' ).forEach( function ( line ) {
			if ( line.indexOf( 'event:' ) === 0 ) {
				event = line.slice( 6 ).trim();
			} else if ( line.indexOf( 'data:' ) === 0 ) {
				data += line.slice( 5 ).trim();
			}
		} );
		if ( ! data ) {
			return;
		}
		var parsed;
		try {
			parsed = JSON.parse( data );
		} catch ( e ) {
			return;
		}
		onEvent( event, parsed );
	}

	function handleEvent( event, data, contentEl, setConversationId ) {
		// The AI named the chat after the reply; only the list changes.
		if ( event === 'title' ) {
			state.conversations.forEach( function ( conv ) {
				if ( conv.id === data.id && data.title ) {
					conv.title = data.title;
				}
			} );
			renderConversations();
			return;
		}
		renderEvent( event, data, contentEl, setConversationId );
		// Until the reply ends, keep a pulse line under the newest output so
		// the wait while the AI or a tool works never looks frozen.
		if ( event !== 'done' && event !== 'error' ) {
			showWorking( contentEl );
		} else {
			clearThinking( contentEl );
		}
	}

	function renderEvent( event, data, contentEl, setConversationId ) {
		if ( event === 'conversation' && data.id ) {
			setConversationId( data.id );
			return;
		}
		if ( event === 'delta' ) {
			appendDelta( contentEl, data.content || '' );
			return;
		}
		if ( event === 'tool_result' ) {
			appendToolResult( contentEl, data );
			return;
		}
		if ( event === 'approval' ) {
			appendApproval( contentEl, data );
			return;
		}
		if ( event === 'progress' ) {
			appendProgress( contentEl, data );
			return;
		}
		if ( event === 'error' ) {
			appendError( contentEl, data.message || 'An error occurred.' );
			return;
		}
		if ( event === 'done' ) {
			// Streaming finished; nothing more to render.
			return;
		}
	}

	/**
	 * Remove the "Thinking…" / "Working…" indicator. Returns true when the
	 * reply has nothing else in it yet.
	 */
	function clearThinking( contentEl ) {
		var thinking = contentEl.querySelector( '.smcp-chat-thinking' );
		if ( thinking ) {
			thinking.parentNode.removeChild( thinking );
		}
		// Streamed text is drawn on the next frame, so also check the flag.
		return ! contentEl.smcpHasText && '' === contentEl.textContent.trim();
	}

	/**
	 * Move the indicator to the end of the reply. It reads "Thinking…"
	 * before any output and "Working…" after it.
	 */
	function showWorking( contentEl ) {
		var empty = clearThinking( contentEl );
		contentEl.appendChild( el( 'div', { class: 'smcp-chat-thinking' }, empty ? 'Thinking…' : 'Working…' ) );
		if ( isNearBottom() ) {
			scrollToBottom();
		}
	}

	/**
	 * End the current text block, so text after a tool card or progress
	 * line starts a new block below it.
	 */
	function closeTextBlock( contentEl ) {
		contentEl.smcpText = null;
	}

	function appendDelta( contentEl, text ) {
		clearThinking( contentEl );
		if ( '' !== text.trim() ) {
			closeActivity( contentEl, false );
		}
		var block = contentEl.smcpText;
		if ( ! block ) {
			block = contentEl.smcpText = { el: el( 'div', { class: 'smcp-chat-markdown' } ), raw: '', queued: false };
			contentEl.appendChild( block.el );
		}
		block.raw += text;
		if ( '' !== text.trim() ) {
			contentEl.smcpHasText = true;
		}
		if ( block.queued ) {
			return;
		}
		// Re-render at most once per frame while text streams in.
		block.queued = true;
		var follow = isNearBottom();
		window.requestAnimationFrame( function () {
			block.queued = false;
			block.el.innerHTML = '';
			block.el.appendChild( renderMarkdown( block.raw ) );
			if ( follow ) {
				scrollToBottom();
			}
		} );
	}

	function toolLabel( name ) {
		var text = String( name || 'tool' ).replace( /_/g, ' ' );
		return text.charAt( 0 ).toUpperCase() + text.slice( 1 );
	}

	/**
	 * The open group of steps in this reply, created on first use. Steps in a
	 * row share one line ("Used 3 tools") that opens to show each of them.
	 */
	function activity( contentEl ) {
		if ( contentEl.smcpActivity ) {
			return contentEl.smcpActivity;
		}
		var summary = el( 'summary', { class: 'smcp-chat-activity-summary' } );
		var list = el( 'ol', { class: 'smcp-chat-activity-list' } );
		var group = { node: el( 'details', { class: 'smcp-chat-activity is-running' }, [ summary, list ] ), summary: summary, list: list, tools: 0, failed: 0, started: Date.now() };
		contentEl.appendChild( group.node );
		contentEl.smcpActivity = group;
		updateActivity( group, false );
		return group;
	}

	function updateActivity( group, done ) {
		var parts = [];
		if ( done ) {
			var secs = Math.round( ( Date.now() - group.started ) / 1000 );
			parts.push( group.tools ? 'Used ' + group.tools + ( 1 === group.tools ? ' tool' : ' tools' ) : 'Worked' );
			if ( secs >= 3 ) {
				parts.push( duration( secs * 1000 ) );
			}
			if ( group.failed ) {
				parts.push( group.failed + ' failed' );
			}
		} else {
			parts.push( 'Working' );
			if ( group.tools ) {
				parts.push( group.tools + ( 1 === group.tools ? ' step' : ' steps' ) );
			}
		}
		group.summary.innerHTML = ICONS.chevron + '<span>' + esc( parts.join( ' · ' ) ) + '</span>';
	}

	function closeActivity( contentEl, final ) {
		var group = contentEl.smcpActivity;
		if ( ! group ) {
			return;
		}
		group.node.classList.remove( 'is-running' );
		updateActivity( group, true );
		contentEl.smcpActivity = null;
		if ( final ) {
			contentEl.querySelectorAll( '.smcp-chat-activity.is-running' ).forEach( function ( node ) {
				node.classList.remove( 'is-running' );
			} );
		}
	}

	function appendToolResult( contentEl, data ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
		var group = activity( contentEl );
		var result = data.result || data;
		var ok = ! ( result && false === result.success ) && ! data.blocked;
		group.tools++;
		if ( ! ok ) {
			group.failed++;
		}
		group.list.appendChild( el( 'li', { class: ok ? 'is-ok' : 'is-fail' }, [
			el( 'details', {}, [
				el( 'summary', {}, [ el( 'span', { class: 'smcp-chat-step-mark', 'aria-hidden': 'true' }, ok ? '✓' : '!' ), toolLabel( data.name ) ] ),
				el( 'pre', { class: 'smcp-chat-tool-card-body' }, JSON.stringify( result, null, 2 ) )
			] )
		] ) );
		updateActivity( group, false );
		if ( isNearBottom() ) {
			scrollToBottom();
		}
	}

	function appendApproval( contentEl, data ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
		closeActivity( contentEl, false );
		var actions = el( 'div', { class: 'smcp-chat-approval-actions' } );
		var card = el( 'div', { class: 'smcp-chat-approval' }, [
			el( 'div', { class: 'smcp-chat-approval-title' }, 'Approval needed' ),
			el( 'div', { class: 'smcp-chat-approval-tool' }, 'The AI wants to run ' ),
			el( 'details', { class: 'smcp-chat-approval-details' }, [
				el( 'summary', {}, 'Details' ),
				el( 'pre', { class: 'smcp-chat-approval-params' }, JSON.stringify( data.parameters || {}, null, 2 ) )
			] ),
			actions
		] );
		card.querySelector( '.smcp-chat-approval-tool' ).appendChild( el( 'code', {}, data.tool || '' ) );
		var approve = el( 'button', { class: 'smcp-btn smcp-btn-approve', type: 'button' }, 'Approve and run' );
		var deny = el( 'button', { class: 'smcp-btn smcp-btn-deny', type: 'button' }, 'Deny' );
		approve.addEventListener( 'click', function () { decideApproval( data, 'approved', card ); } );
		deny.addEventListener( 'click', function () { decideApproval( data, 'rejected', card ); } );
		actions.appendChild( approve );
		actions.appendChild( deny );
		contentEl.appendChild( card );
		scrollToBottom();
	}

	// Notes for the AI after an approval decision, sent once the current reply ends.
	var followups = [];

	function flushFollowups() {
		if ( followups.length && ! state.streaming ) {
			sendMessage( followups.shift() );
		}
	}

	function setApprovalOutcome( card, text, cls ) {
		var actions = card.querySelector( '.smcp-chat-approval-actions' );
		actions.innerHTML = '';
		actions.appendChild( el( 'div', { class: 'smcp-chat-approval-outcome ' + cls }, text ) );
		card.classList.add( 'is-decided' );
	}

	function appendProgress( contentEl, data ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
		var group = activity( contentEl );
		group.list.appendChild( el( 'li', { class: 'smcp-chat-progress' }, data.message || '' ) );
		if ( isNearBottom() ) {
			scrollToBottom();
		}
	}

	function appendError( contentEl, message ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
		contentEl.appendChild( el( 'div', { class: 'smcp-chat-error' }, '⚠️ ' + message ) );
		scrollToBottom();
	}

	function decideApproval( data, decision, card ) {
		card.querySelectorAll( 'button' ).forEach( function ( b ) {
			b.disabled = true;
		} );
		api( 'POST', 'approvals/' + data.id + '/decide', { decision: decision } ).then( function ( res ) {
			var note;
			if ( 'rejected' === decision ) {
				setApprovalOutcome( card, 'Denied. ' + data.tool + ' did not run.', 'is-denied' );
				note = 'I denied running ' + data.tool + '. Do not run it; tell me what you would do instead, if anything.';
			} else if ( res.blocked || ( res.result && false === res.result.success ) ) {
				var why = res.message || ( res.result && ( res.result.error || res.result.message ) ) || 'unknown error';
				setApprovalOutcome( card, 'Approved, but it failed: ' + why, 'is-error' );
				note = 'I approved ' + data.tool + ', but it failed: ' + why + '. Please continue.';
			} else {
				setApprovalOutcome( card, 'Approved. ' + data.tool + ' ran.', 'is-approved' );
				var result = JSON.stringify( res.result || {} );
				if ( result.length > 1500 ) {
					result = result.slice( 0, 1500 ) + '…';
				}
				note = 'I approved ' + data.tool + ' and it ran. Result: ' + result + '. Please continue.';
			}
			followups.push( note );
			flushFollowups();
		} ).catch( function ( err ) {
			// Keep the buttons so the decision can be tried again.
			card.querySelectorAll( 'button' ).forEach( function ( b ) {
				b.disabled = false;
			} );
			var old = card.querySelector( '.smcp-chat-approval-error' );
			if ( old ) {
				old.remove();
			}
			card.appendChild( el( 'div', { class: 'smcp-chat-approval-error' }, 'Could not submit your decision: ' + ( err.message || '' ) ) );
		} );
	}

	// ---------------------------------------------------------------------
	// Init
	// ---------------------------------------------------------------------

	buildLayout();
	updateTitle();
	loadConversations();
	loadHostCheck();

	// Other pages (for example Security) can open the chat with a question ready: ?ask=...
	var params = new URLSearchParams( window.location.search );
	if ( params.get( 'ask' ) ) {
		inputEl.value = params.get( 'ask' ).slice( 0, 2000 );
		autosize();
		params.delete( 'ask' );
		window.history.replaceState( null, '', window.location.pathname + '?' + params.toString() );
	}
	if ( providerOk ) {
		inputEl.focus();
	}
})();