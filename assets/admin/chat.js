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
			el( 'div', { class: 'smcp-chat-empty-icon' }, '💬' ),
			el( 'h2', {}, 'Start a conversation' ),
			el( 'p', {}, 'Type a message below to begin chatting with your site.' )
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
				el( 'span', { class: 'smcp-chat-hint' }, 'Enter to send · Shift+Enter for a new line' ),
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
					onclick: function () { openConversation( conv.id ); }
				}, conv.title || 'Untitled' ),
				el( 'button', {
					class: 'smcp-chat-list-delete',
					title: 'Delete conversation',
					onclick: function () { deleteConversation( conv.id ); }
				}, '×' )
			] );
			listEl.appendChild( item );
		} );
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
		var text = String( content || '' );
		var container = el( 'div', { class: 'smcp-chat-markdown' } );
		// Simple line-based rendering with basic inline code and code blocks.
		var lines = text.split( '\n' );
		var inCode = false;
		var codeBuf = [];
		lines.forEach( function ( line ) {
			if ( line.trim().indexOf( '```' ) === 0 ) {
				if ( inCode ) {
					container.appendChild( el( 'pre', { class: 'smcp-chat-code' }, codeBuf.join( '\n' ) ) );
					codeBuf = [];
					inCode = false;
				} else {
					inCode = true;
				}
				return;
			}
			if ( inCode ) {
				codeBuf.push( line );
				return;
			}
			if ( '' === line.trim() ) {
				container.appendChild( el( 'div', { class: 'smcp-chat-para' }, '\u00a0' ) );
				return;
			}
			container.appendChild( el( 'div', { class: 'smcp-chat-para', html: inlineMarkup( line ) } ) );
		} );
		if ( inCode && codeBuf.length ) {
			container.appendChild( el( 'pre', { class: 'smcp-chat-code' }, codeBuf.join( '\n' ) ) );
		}
		return container;
	}

	function inlineMarkup( line ) {
		// Escape first, then wrap `code` spans.
		var out = esc( line );
		out = out.replace( /`([^`]+)`/g, '<code>$1</code>' );
		return out;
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

	function sendMessage() {
		var text = inputEl.value.trim();
		if ( ! text || state.streaming ) {
			return;
		}
		inputEl.value = '';

		// Show the user message immediately.
		state.messages.push( { role: 'user', content: text } );
		renderMessages();

		// Assistant placeholder.
		var assistantEl = el( 'div', { class: 'smcp-chat-msg is-assistant' }, [
			el( 'div', { class: 'smcp-chat-bubble' }, [
				el( 'div', { class: 'smcp-chat-bubble-meta' }, 'Smart MCP' ),
				el( 'div', { class: 'smcp-chat-bubble-content smcp-chat-streaming' }, '…' )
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
				return handleEvent( event, data, contentEl, function ( newId ) {
					conversationId = newId;
				} );
			} );
		} ).catch( function ( err ) {
			if ( err.name === 'AbortError' ) {
				return;
			}
			contentEl.textContent = 'Something went wrong. Please try again.';
		} ).finally( function () {
			state.streaming = false;
			state.streamAbort = null;
			setSendDisabled( false );
			contentEl.classList.remove( 'smcp-chat-streaming' );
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

	function appendDelta( contentEl, text ) {
		var streaming = contentEl.querySelector( '.smcp-chat-streaming' );
		if ( streaming ) {
			streaming.textContent = '';
			streaming.classList.remove( 'smcp-chat-streaming' );
		}
		var last = contentEl.querySelector( '.smcp-chat-markdown' );
		if ( ! last ) {
			last = el( 'div', { class: 'smcp-chat-markdown' } );
			contentEl.appendChild( last );
		}
		var para = last.querySelector( '.smcp-chat-para:last-child' );
		if ( ! para ) {
			para = el( 'div', { class: 'smcp-chat-para' } );
			last.appendChild( para );
		}
		para.appendChild( document.createTextNode( text ) );
		scrollToBottom();
	}

	function appendToolResult( contentEl, data ) {
		var card = el( 'div', { class: 'smcp-chat-tool-card' }, [
			el( 'div', { class: 'smcp-chat-tool-card-title' }, '🔧 ' + esc( data.name || 'Tool' ) ),
			el( 'pre', { class: 'smcp-chat-tool-card-body' }, JSON.stringify( data.result || data, null, 2 ) )
		] );
		contentEl.appendChild( card );
		scrollToBottom();
	}

	function appendApproval( contentEl, data ) {
		var card = el( 'div', { class: 'smcp-chat-approval' }, [
			el( 'div', { class: 'smcp-chat-approval-title' }, '⚠️ Approval required' ),
			el( 'div', { class: 'smcp-chat-approval-tool' }, 'Tool: ' + esc( data.tool || '' ) ),
			el( 'pre', { class: 'smcp-chat-approval-params' }, JSON.stringify( data.parameters || {}, null, 2 ) ),
			el( 'div', { class: 'smcp-chat-approval-actions' }, [
				el( 'button', {
					class: 'smcp-btn smcp-btn-approve',
					onclick: function () { decideApproval( data.id, 'approved' ); }
				}, 'Approve' ),
				el( 'button', {
					class: 'smcp-btn smcp-btn-deny',
					onclick: function () { decideApproval( data.id, 'rejected' ); }
				}, 'Deny' )
			] )
		] );
		contentEl.appendChild( card );
		scrollToBottom();
	}

	function appendProgress( contentEl, data ) {
		var line = el( 'div', { class: 'smcp-chat-progress' }, ( data.icon || '•' ) + ' ' + esc( data.message || '' ) );
		contentEl.appendChild( line );
		scrollToBottom();
	}

	function appendError( contentEl, message ) {
		contentEl.appendChild( el( 'div', { class: 'smcp-chat-error' }, '⚠️ ' + esc( message ) ) );
		scrollToBottom();
	}

	function decideApproval( id, decision ) {
		api( 'POST', 'approvals/' + id + '/decide', { decision: decision } ).then( function () {
			// The stream continues server-side; nothing else to do here.
		} ).catch( function () {
			window.alert( 'Could not submit your decision.' );
		} );
	}

	// ---------------------------------------------------------------------
	// Init
	// ---------------------------------------------------------------------

	buildLayout();
	loadConversations();
	inputEl.focus();
})();