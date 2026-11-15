/* global smcpModelPicker */
/**
 * Searchable model picker. Upgrades every model input that uses a <datalist>
 * on Smart MCP pages: a light dropdown that matches every typed word in any
 * order, highlights matches, works with the keyboard and still accepts a
 * custom model name. The page scripts keep filling the <datalist>; the picker
 * reads it each time it opens.
 */
( function () {
	'use strict';

	var cfg = window.smcpModelPicker || {};
	var t = cfg.i18n || {};
	var recommended = cfg.recommended || {};
	var LIMIT = 150;

	function el( tag, cls, text ) {
		var node = document.createElement( tag );
		if ( cls ) {
			node.className = cls;
		}
		if ( text ) {
			node.textContent = text;
		}
		return node;
	}

	function fmt( text, value ) {
		return String( text || '' ).replace( '%s', value );
	}

	// Which provider an input belongs to, so the recommended model can be shown.
	function providerOf( input ) {
		if ( input.dataset.provider ) {
			return input.dataset.provider;
		}
		var radio = document.querySelector( 'input[name="smcp-active-provider"]:checked' );
		if ( radio && 'smcp-active-model' === input.id ) {
			return radio.value;
		}
		var card = document.querySelector( '.smcp-choice-card[data-provider][aria-checked="true"]' );
		if ( card && 'smcp-onboarding-model' === input.id ) {
			return card.dataset.provider;
		}
		var tg = document.getElementById( 'telegram_provider' );
		if ( tg && 'telegram_model' === input.id ) {
			return tg.value || tg.dataset.global || '';
		}
		return '';
	}

	// Wrap the matching parts of a model id in <mark>.
	function highlight( text, words ) {
		var frag = document.createDocumentFragment();
		var lower = text.toLowerCase();
		var marks = [];
		words.forEach( function ( w ) {
			var at = lower.indexOf( w );
			if ( w && at > -1 ) {
				marks.push( [ at, at + w.length ] );
			}
		} );
		marks.sort( function ( a, b ) {
			return a[ 0 ] - b[ 0 ];
		} );
		var pos = 0;
		marks.forEach( function ( m ) {
			if ( m[ 0 ] < pos ) {
				return;
			}
			frag.appendChild( document.createTextNode( text.slice( pos, m[ 0 ] ) ) );
			frag.appendChild( el( 'mark', '', text.slice( m[ 0 ], m[ 1 ] ) ) );
			pos = m[ 1 ];
		} );
		frag.appendChild( document.createTextNode( text.slice( pos ) ) );
		return frag;
	}

	function enhance( input ) {
		var listId = input.getAttribute( 'list' );
		var list = listId ? document.getElementById( listId ) : null;
		if ( ! list || input.dataset.smcpPicker ) {
			return;
		}
		input.dataset.smcpPicker = '1';
		input.removeAttribute( 'list' );
		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-expanded', 'false' );

		var wrap = el( 'div', 'smcp-mp' );
		input.parentNode.insertBefore( wrap, input );
		wrap.appendChild( input );

		var panel = el( 'div', 'smcp-mp-panel' );
		panel.id = ( input.id || listId ) + '-picker';
		panel.setAttribute( 'role', 'listbox' );
		panel.hidden = true;
		wrap.appendChild( panel );
		input.setAttribute( 'aria-controls', panel.id );

		var items = [];
		var active = -1;
		var typed = false;

		function models() {
			return Array.prototype.map.call( list.options, function ( o ) {
				return o.value;
			} ).filter( Boolean );
		}

		function choose( value ) {
			input.value = value;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			close();
		}

		function setActive( i ) {
			if ( items[ active ] ) {
				items[ active ].classList.remove( 'is-active' );
			}
			active = i;
			if ( items[ active ] ) {
				items[ active ].classList.add( 'is-active' );
				items[ active ].scrollIntoView( { block: 'nearest' } );
				input.setAttribute( 'aria-activedescendant', items[ active ].id );
			}
		}

		function render() {
			var all = models();
			var current = input.value.trim();
			var query = typed ? current.toLowerCase() : '';
			var words = query.split( /\s+/ ).filter( Boolean );
			var rec = recommended[ providerOf( input ) ] || '';

			var matches = all.filter( function ( id ) {
				var lower = id.toLowerCase();
				return words.every( function ( w ) {
					return lower.indexOf( w ) > -1;
				} );
			} );
			if ( rec && words.every( function ( w ) {
				return rec.toLowerCase().indexOf( w ) > -1;
			} ) ) {
				matches = [ rec ].concat( matches.filter( function ( id ) {
					return id !== rec;
				} ) );
			}

			panel.innerHTML = '';
			items = [];
			active = -1;

			if ( ! all.length && ! rec ) {
				panel.appendChild( el( 'div', 'smcp-mp-empty', t.noList ) );
			} else {
				panel.appendChild( el( 'div', 'smcp-mp-count', words.length ? fmt( t.matches, matches.length ) : fmt( t.total, all.length ) ) );
			}

			matches.slice( 0, LIMIT ).forEach( function ( id, i ) {
				var item = el( 'div', 'smcp-mp-item' );
				item.id = panel.id + '-' + i;
				item.setAttribute( 'role', 'option' );
				var slash = id.indexOf( '/' );
				if ( slash > 0 ) {
					var vendor = el( 'span', 'smcp-mp-vendor' );
					vendor.appendChild( highlight( id.slice( 0, slash + 1 ), words ) );
					item.appendChild( vendor );
					item.appendChild( highlight( id.slice( slash + 1 ), words ) );
				} else {
					item.appendChild( highlight( id, words ) );
				}
				if ( id === rec ) {
					item.appendChild( el( 'span', 'smcp-mp-tag', t.recommended ) );
				}
				if ( id === current ) {
					item.classList.add( 'is-selected' );
					item.setAttribute( 'aria-selected', 'true' );
				}
				item.addEventListener( 'mousedown', function ( e ) {
					e.preventDefault();
					choose( id );
				} );
				panel.appendChild( item );
				items.push( item );
			} );

			if ( matches.length > LIMIT ) {
				panel.appendChild( el( 'div', 'smcp-mp-more', fmt( t.more, matches.length - LIMIT ) ) );
			}
			if ( words.length && ! matches.length ) {
				panel.appendChild( el( 'div', 'smcp-mp-empty', fmt( t.custom, current ) ) );
			}
		}

		function open() {
			render();
			panel.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			var selected = panel.querySelector( '.is-selected' );
			if ( selected ) {
				selected.scrollIntoView( { block: 'nearest' } );
			}
		}

		function close() {
			panel.hidden = true;
			typed = false;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
		}

		input.addEventListener( 'focus', open );
		input.addEventListener( 'click', function () {
			if ( panel.hidden ) {
				open();
			}
		} );
		input.addEventListener( 'input', function ( e ) {
			// Our own choose() also fires input; only real typing filters.
			if ( e.isTrusted ) {
				typed = true;
				open();
			}
		} );
		input.addEventListener( 'blur', function () {
			window.setTimeout( close, 120 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( panel.hidden ) {
					open();
				}
				var next = active + ( 'ArrowDown' === e.key ? 1 : -1 );
				setActive( Math.max( 0, Math.min( items.length - 1, next ) ) );
			} else if ( 'Enter' === e.key && ! panel.hidden ) {
				e.preventDefault();
				if ( items[ active ] ) {
					items[ active ].dispatchEvent( new MouseEvent( 'mousedown' ) );
				} else {
					close();
				}
			} else if ( 'Escape' === e.key && ! panel.hidden ) {
				e.preventDefault();
				close();
			}
		} );
	}

	function init() {
		document.querySelectorAll( 'input[list]' ).forEach( function ( input ) {
			var list = document.getElementById( input.getAttribute( 'list' ) );
			if ( list && 'DATALIST' === list.tagName && /model/i.test( input.id + ' ' + list.id ) ) {
				enhance( input );
			}
		} );
	}

	// Pages that draw their forms with JavaScript (Pro Bulk Writer) call this after each redraw.
	cfg.refresh = init;
	window.smcpModelPicker = cfg;

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );
