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

	var sidebarEl, listEl, mainEl, messagesEl, inputEl, sendBtn, emptyEl;

	function buildLayout() {
		root.className = 'smcp-chat';

		var header = el( 'header', { class: 'smcp-chat-header' }, [
			el( 'div', { class: 'smcp-chat-title' }, [
				el( 'h1', {}, 'Smart MCP Chat' ),
				el( 'p', {}, 'Ask your site anything. The AI can read, write and manage your content with your approval.' )
			] ),
			el( 'button', {
				class: 'smcp-btn smcp-btn-primary',
				onclick: newConversation
			}, '+ New chat' )
		] );

		sidebarEl = el( 'aside', { class: 'smcp-chat-sidebar' }, [
			el( 'div', { class: 'smcp-chat-sidebar-title' }, 'Conversations' ),
			listEl = el( 'ul', { class: 'smcp-chat-list' } )
		] );

		emptyEl = el( 'div', { class: 'smcp-chat-empty' }, [
			// Inline SVG, not an emoji, so it looks the same everywhere and never swaps fonts on load.
			el( 'div', {
				class: 'smcp-chat-empty-icon',
				'aria-hidden': 'true',
				html: '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-5.1A8 8 0 1 1 21 12Z"/><path d="M12 8.2l.9 2 2 .9-2 .9-.9 2-.9-2-2-.9 2-.9.9-2Z" fill="currentColor" stroke="none"/></svg>'
			} ),
			el( 'h2', {}, 'Start a conversation' ),
			el( 'p', {}, 'Type a message below to begin chatting with your site.' ),
			el( 'p', { class: 'smcp-chat-tip' }, 'Tip: this chat is best for everyday tasks, one thing at a time. Very large jobs, like editing dozens of posts or building a long page in one go, can hit the time limit for requests from your site. For long jobs, connect Claude, ChatGPT or another AI app on the Smart MCP > Connect page; those apps do not have this limit.' )
		] );

		messagesEl = el( 'div', { class: 'smcp-chat-messages' }, [ emptyEl ] );

		var composer = el( 'div', { class: 'smcp-chat-composer' }, [
			el( 'textarea', {
				class: 'smcp-chat-input',
				rows: '3',
				placeholder: 'Message Smart MCP…',
				onkeydown: onInputKeydown
			} ),
			el( 'div', { class: 'smcp-chat-composer-actions' }, [
				el( 'span', { class: 'smcp-chat-hint' }, 'Enter to send · Shift+Enter for a new line · Split big jobs into smaller steps' ),
				sendBtn = el( 'button', {
					class: 'smcp-btn smcp-btn-primary',
					onclick: sendMessage
				}, 'Send' )
			] )
		] );

		mainEl = el( 'div', { class: 'smcp-chat-main' }, [ messagesEl, composer ] );

		root.appendChild( header );
		root.appendChild( el( 'div', { class: 'smcp-chat-body' }, [ sidebarEl, mainEl ] ) );

		inputEl = root.querySelector( '.smcp-chat-input' );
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
		if ( ! state.conversations.length ) {
			listEl.appendChild( el( 'li', { class: 'smcp-chat-list-empty' }, 'No conversations yet.' ) );
			return;
		}
		state.conversations.forEach( function ( conv ) {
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
		inputEl.focus();
	}

	function openConversation( id ) {
		if ( state.streaming ) {
			return;
		}
		state.currentId = id;
		loadMessages( id );
		renderConversations();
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
		messagesEl.innerHTML = '';
		if ( ! state.messages.length ) {
			messagesEl.appendChild( emptyEl );
			return;
		}
		state.messages.forEach( function ( msg ) {
			// Turns that only called tools are saved with no text; skip them.
			if ( 'user' !== msg.role && '' === String( msg.content || '' ).trim() ) {
				return;
			}
			messagesEl.appendChild( renderMessage( msg.role, msg.content ) );
		} );
		scrollToBottom();
	}

	function renderMessage( role, content ) {
		var isUser = role === 'user';
		var bubble = el( 'div', { class: 'smcp-chat-bubble' }, [
			el( 'div', { class: 'smcp-chat-bubble-meta' }, isUser ? 'You' : 'Smart MCP' ),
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

	function inlineMarkup( line ) {
		// Escape first. Code spans are set aside so nothing inside them is formatted.
		var codes = [];
		var out = esc( line ).replace( /`([^`]+)`/g, function ( m, inner ) {
			codes.push( '<code>' + inner + '</code>' );
			return '\u0000' + ( codes.length - 1 ) + '\u0000';
		} );
		out = out
			.replace( /\*\*([^*]+?)\*\*/g, '<strong>$1</strong>' )
			.replace( /__([^_]+?)__/g, '<strong>$1</strong>' )
			.replace( /(^|[\s(])\*([^*\s][^*]*?)\*(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>' )
			.replace( /(^|[\s(])_([^_\s][^_]*?)_(?=[\s).,!?:;]|$)/g, '$1<em>$2</em>' )
			.replace( /\[([^\]]+)\]\((https?:\/\/[^\s)"]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>' );
		return out.replace( /\u0000(\d+)\u0000/g, function ( m, i ) {
			return codes[ Number( i ) ];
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
		if ( ! text || state.streaming ) {
			return;
		}
		if ( 'string' !== typeof preset ) {
			inputEl.value = '';
		}

		// Show the user message immediately. Append instead of re-rendering,
		// so earlier streamed replies, tool cards and approvals stay on screen.
		if ( ! state.messages.length && emptyEl.parentNode ) {
			emptyEl.parentNode.removeChild( emptyEl );
		}
		state.messages.push( { role: 'user', content: text } );
		messagesEl.appendChild( renderMessage( 'user', text ) );

		// Assistant placeholder.
		var assistantEl = el( 'div', { class: 'smcp-chat-msg is-assistant' }, [
			el( 'div', { class: 'smcp-chat-bubble' }, [
				el( 'div', { class: 'smcp-chat-bubble-meta' }, 'Smart MCP' ),
				el( 'div', { class: 'smcp-chat-bubble-content' }, [
					el( 'div', { class: 'smcp-chat-thinking' }, 'Thinking…' )
				] )
			] )
		] );
		messagesEl.appendChild( assistantEl );
		scrollToBottom();

		var contentEl = assistantEl.querySelector( '.smcp-chat-bubble-content' );
		var full = '';
		var conversationId = state.currentId;

		state.streaming = true;
		setSendDisabled( true );

		var body = { message: text };
		if ( conversationId ) {
			body.conversation_id = conversationId;
		}

		var controller = new AbortController();
		state.streamAbort = controller;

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
				throw new Error( 'HTTP ' + res.status );
			}
			return res.body.getReader();
		} ).then( function ( reader ) {
			var buffer = '';
			return pump( reader, buffer, contentEl, function ( event, data ) {
				if ( event === 'delta' ) {
					full += data.content || '';
				}
				return handleEvent( event, data, contentEl, function ( newId ) {
					conversationId = newId;
				} );
			} );
		} ).catch( function ( err ) {
			if ( err.name === 'AbortError' ) {
				return;
			}
			clearThinking( contentEl );
			appendError( contentEl, /HTTP 50[24]/.test( String( err.message ) ) ?
				'The server took too long and stopped the request. This happens on some hosting with big tasks. Try a smaller request, for example a few items at a time.' :
				'The connection was interrupted. If you asked for a big task, try a smaller request. Otherwise, please try again.' );
		} ).finally( function () {
			if ( full ) {
				state.messages.push( { role: 'assistant', content: full } );
			}
			state.streaming = false;
			flushFollowups();
			state.streamAbort = null;
			setSendDisabled( false );
			if ( clearThinking( contentEl ) ) {
				appendError( contentEl, 'No reply came back. The task may have been too large for the server time limit. Try a smaller request.' );
			}
			if ( conversationId && conversationId !== state.currentId ) {
				state.currentId = conversationId;
				loadConversations();
			}
		} );
	}

	function setSendDisabled( disabled ) {
		sendBtn.disabled = disabled;
		sendBtn.textContent = disabled ? '…' : 'Send';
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

	function appendToolResult( contentEl, data ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
		var card = el( 'div', { class: 'smcp-chat-tool-card' }, [
			el( 'div', { class: 'smcp-chat-tool-card-title' }, '🔧 ' + ( data.name || 'Tool' ) ),
			el( 'pre', { class: 'smcp-chat-tool-card-body' }, JSON.stringify( data.result || data, null, 2 ) )
		] );
		contentEl.appendChild( card );
		scrollToBottom();
	}

	function appendApproval( contentEl, data ) {
		clearThinking( contentEl );
		closeTextBlock( contentEl );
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
		var line = el( 'div', { class: 'smcp-chat-progress' }, ( data.icon || '•' ) + ' ' + ( data.message || '' ) );
		contentEl.appendChild( line );
		scrollToBottom();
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
	loadConversations();
	inputEl.focus();
})();