/* Campaign panel. */
( function () {
	'use strict';

	var C = window.campaignsmithAdmin;
	var root = document.getElementById( 'campaignsmith-app' );
	if ( ! C || ! root ) {
		return;
	}
	var t = C.i18n;
	var TYPES = [ 'bxgy', 'cheapest', 'spend', 'payment', 'fixed' ];
	var SCOPES = [ 'all', 'categories', 'brands', 'products' ];
	var STATES = [ 'all', 'active', 'scheduled', 'passive', 'ended' ];
	var CHIP_LIMIT = 30;

	var ui = { state: 'all', type: '', search: '', page: 1, selected: {}, request: 0 };

	/* ---------------------------------------------------------------- Helpers */

	function h( tag, props ) {
		var el = document.createElement( tag );
		Object.keys( props || {} ).forEach( function ( key ) {
			var value = props[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key.indexOf( 'on' ) === 0 ) {
				el.addEventListener( key.slice( 2 ), value );
			} else if ( key === 'class' ) {
				el.className = value;
			} else if ( key === 'value' || key === 'checked' || key === 'disabled' || key === 'indeterminate' ) {
				el[ key ] = value;
			} else {
				el.setAttribute( key, value === true ? '' : value );
			}
		} );
		for ( var i = 2; i < arguments.length; i++ ) {
			add( el, arguments[ i ] );
		}
		return el;
	}

	function add( el, child ) {
		if ( Array.isArray( child ) ) {
			child.forEach( function ( item ) {
				add( el, item );
			} );
		} else if ( child !== null && child !== undefined && child !== false && child !== '' ) {
			el.appendChild( child.nodeType ? child : document.createTextNode( String( child ) ) );
		}
	}

	function fill( el ) {
		el.textContent = '';
		for ( var i = 1; i < arguments.length; i++ ) {
			add( el, arguments[ i ] );
		}
	}

	function fmt( text ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var next = 0;
		return text.replace( /%(?:(\d+)\$)?s|%%/g, function ( match, index ) {
			if ( match === '%%' ) {
				return '%';
			}
			return args[ index ? index - 1 : next++ ];
		} );
	}

	function number( value ) {
		try {
			return Number( value ).toLocaleString( C.locale );
		} catch ( e ) {
			return String( value );
		}
	}

	function percent( value ) {
		return fmt( C.percent, number( value ) );
	}

	var ICONS = {
		close: 'M6 6l12 12M18 6L6 18',
		plus: 'M12 5v14M5 12h14',
		gear: 'M4 7h10M18 7h2M4 17h2M10 17h10M16 5v4M8 15v4',
		edit: 'M4 20h4L19 9l-4-4L4 16v4z',
		stats: 'M5 20V11M12 20V4M19 20v-6',
		copy: 'M9 9h11v11H9zM5 15H4V4h11v1',
		trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
		bxgy: 'M4 8h16v12H4zM8 8V6a4 4 0 018 0v2M9 14h6',
		cheapest: 'M12 4v14M6 12l6 6 6-6',
		payment: 'M3 6h18v12H3zM3 10h18M7 15h4',
		spend: 'M4 18l5-5 4 4 7-8M15 9h5v5',
		fixed: 'M5 19L19 5M8 9a2 2 0 100-4 2 2 0 000 4zM16 19a2 2 0 100-4 2 2 0 000 4z'
	};

	function icon( name ) {
		var ns = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'class', 'csmith-icon' );
		svg.setAttribute( 'aria-hidden', 'true' );
		var path = document.createElementNS( ns, 'path' );
		path.setAttribute( 'd', ICONS[ name ] );
		svg.appendChild( path );
		return svg;
	}

	function api( method, path, data ) {
		var options = { path: '/campaignsmith/v1' + path, method: method };
		if ( data ) {
			options.data = data;
		}
		return window.wp.apiFetch( options );
	}

	function query( params ) {
		return '?' + Object.keys( params ).map( function ( key ) {
			return key + '=' + encodeURIComponent( params[ key ] );
		} ).join( '&' );
	}

	function debounce( fn, wait ) {
		var timer;
		return function () {
			var args = arguments;
			window.clearTimeout( timer );
			timer = window.setTimeout( function () {
				fn.apply( null, args );
			}, wait );
		};
	}

	var uid = 0;
	function id() {
		uid += 1;
		return 'csmith-' + uid;
	}

	/* ---------------------------------------------------------------- Toast */

	var toastBox = h( 'div', { class: 'csmith-toasts', role: 'status', 'aria-live': 'polite' } );

	function toast( message, bad ) {
		var el = h( 'div', { class: 'csmith-toast' + ( bad ? ' is-bad' : '' ) }, message );
		toastBox.appendChild( el );
		window.setTimeout( function () {
			el.remove();
		}, 4500 );
	}

	function fail( error ) {
		toast( error && error.message ? error.message : t.error, true );
	}

	/* ---------------------------------------------------------------- Modal */

	function modal( title, options ) {
		var opener = document.activeElement;
		var titleId = id();
		var body = h( 'div', { class: 'csmith-modal__body' } );
		var foot = h( 'div', { class: 'csmith-modal__foot' } );
		var panel = h( 'div', { class: 'csmith-modal__panel' + ( options.wide ? ' is-wide' : '' ), role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId },
			h( 'div', { class: 'csmith-modal__head' },
				h( 'h2', { id: titleId }, title ),
				h( 'button', { type: 'button', class: 'csmith-iconbtn', 'aria-label': t.close, onclick: tryClose }, icon( 'close' ) )
			),
			body,
			foot
		);
		var overlay = h( 'div', { class: 'csmith csmith-modal' }, panel );

		function tryClose() {
			if ( options.dirty && options.dirty() && ! window.confirm( t.discard ) ) {
				return;
			}
			close();
		}

		function close() {
			document.removeEventListener( 'keydown', onKey, true );
			document.body.classList.remove( 'csmith-locked' );
			overlay.remove();
			if ( opener && document.contains( opener ) ) {
				opener.focus();
			}
		}

		function onKey( event ) {
			if ( event.key === 'Escape' ) {
				if ( overlay.querySelector( '.csmith-picker.is-open' ) ) {
					return;
				}
				event.preventDefault();
				tryClose();
			} else if ( event.key === 'Tab' ) {
				var items = Array.prototype.filter.call( panel.querySelectorAll( 'button, input, select, a[href], [tabindex="0"]' ), function ( el ) {
					return ! el.disabled && el.offsetParent !== null;
				} );
				var first = items[ 0 ];
				var last = items[ items.length - 1 ];
				if ( event.shiftKey && document.activeElement === first ) {
					event.preventDefault();
					last.focus();
				} else if ( ! event.shiftKey && document.activeElement === last ) {
					event.preventDefault();
					first.focus();
				}
			}
		}

		var downOnOverlay = false;
		overlay.addEventListener( 'mousedown', function ( event ) {
			downOnOverlay = event.target === overlay;
		} );
		overlay.addEventListener( 'click', function ( event ) {
			if ( downOnOverlay && event.target === overlay ) {
				tryClose();
			}
		} );
		document.addEventListener( 'keydown', onKey, true );
		document.body.classList.add( 'csmith-locked' );
		document.body.appendChild( overlay );
		window.setTimeout( function () {
			var focus = body.querySelector( 'input, select' ) || panel.querySelector( 'button' );
			if ( focus ) {
				focus.focus();
			}
		}, 0 );

		return { body: body, foot: foot, close: close, tryClose: tryClose };
	}

	/* ---------------------------------------------------------------- Fields */

	function field( key, label, control, note ) {
		var controlId = control.id || id();
		control.id = controlId;
		var errorId = id();
		control.setAttribute( 'aria-describedby', errorId );
		var clear = function () {
			var box = control.closest( '.csmith-field' );
			if ( box && box.classList.contains( 'has-error' ) ) {
				box.classList.remove( 'has-error' );
				box.querySelector( '.csmith-error' ).textContent = '';
			}
		};
		control.addEventListener( 'input', clear );
		control.addEventListener( 'change', clear );
		return h( 'div', { class: 'csmith-field', 'data-field': key },
			h( 'label', { for: controlId }, label ),
			control,
			note ? h( 'p', { class: 'csmith-note' }, note ) : null,
			h( 'p', { class: 'csmith-error', id: errorId, role: 'alert' } )
		);
	}

	function input( type, value, onchange, extra ) {
		return h( 'input', Object.assign( {
			type: type,
			value: value,
			class: 'csmith-input',
			oninput: function ( event ) {
				onchange( event.target.value );
			}
		}, extra || {} ) );
	}

	function select( value, list, onchange, extra ) {
		var el = h( 'select', Object.assign( {
			class: 'csmith-input',
			onchange: function ( event ) {
				onchange( event.target.value );
			}
		}, extra || {} ), list.map( function ( item ) {
			return h( 'option', { value: item[ 0 ] }, item[ 1 ] );
		} ) );
		el.value = value;
		return el;
	}

	function toggle( label, value, onchange, note ) {
		var box = h( 'input', { type: 'checkbox', checked: !! value, onchange: function ( event ) {
			onchange( event.target.checked );
		} } );
		return h( 'label', { class: 'csmith-switchrow' },
			h( 'span', { class: 'csmith-switch' }, box, h( 'span', { class: 'csmith-switch__track' } ) ),
			h( 'span', {}, label, note ? h( 'span', { class: 'csmith-note' }, note ) : null )
		);
	}

	function showErrors( container, fields ) {
		container.querySelectorAll( '[data-field]' ).forEach( function ( el ) {
			var message = fields[ el.getAttribute( 'data-field' ) ] || '';
			el.classList.toggle( 'has-error', !! message );
			el.querySelector( '.csmith-error' ).textContent = message;
		} );
		var first = container.querySelector( '.has-error' );
		if ( first ) {
			first.scrollIntoView( { block: 'center' } );
			var control = first.querySelector( 'input, select' );
			if ( control ) {
				control.focus( { preventScroll: true } );
			}
		}
	}

	/* Searchable multi-select with chips. */
	function picker( kind, items, onchange ) {
		var listId = id();
		var found = [];
		var index = -1;
		var request = 0;
		var expanded = false;

		var chips = h( 'div', { class: 'csmith-chips' } );
		var list = h( 'ul', { class: 'csmith-picker__list', id: listId, role: 'listbox', 'aria-multiselectable': 'true' } );
		var box = h( 'input', {
			type: 'text', class: 'csmith-input', placeholder: t[ 'pick_' + kind ], autocomplete: 'off',
			role: 'combobox', 'aria-expanded': 'false', 'aria-controls': listId, 'aria-autocomplete': 'list', 'aria-label': t[ 'pick_' + kind ]
		} );
		var el = h( 'div', { class: 'csmith-picker' }, chips, box, list );

		function has( itemId ) {
			return items.some( function ( item ) {
				return item.id === itemId;
			} );
		}

		function flip( item ) {
			if ( has( item.id ) ) {
				items = items.filter( function ( other ) {
					return other.id !== item.id;
				} );
			} else {
				items = items.concat( [ item ] );
			}
			changed();
		}

		function changed() {
			onchange( items );
			drawChips();
			drawList();
		}

		function drawChips() {
			var shown = expanded ? items : items.slice( 0, CHIP_LIMIT );
			fill( chips,
				shown.map( function ( item ) {
					return h( 'span', { class: 'csmith-chip' },
						h( 'span', {}, item.name ),
						h( 'button', { type: 'button', 'aria-label': t.remove + ': ' + item.name, onclick: function () {
							flip( item );
							box.focus();
						} }, icon( 'close' ) )
					);
				} ),
				items.length > shown.length ? h( 'button', { type: 'button', class: 'csmith-link', onclick: function () {
					expanded = true;
					drawChips();
				} }, fmt( t.showMore, items.length - shown.length ) ) : null,
				items.length > 1 ? h( 'span', { class: 'csmith-chips__meta' },
					fmt( t.nSelected, number( items.length ) ),
					h( 'button', { type: 'button', class: 'csmith-link', onclick: function () {
						items = [];
						changed();
					} }, t.clearAll )
				) : null
			);
		}

		function drawList() {
			fill( list, found.length ? found.map( function ( item, i ) {
				return h( 'li', {
					id: listId + '-' + i, role: 'option', 'aria-selected': has( item.id ) ? 'true' : 'false',
					class: i === index ? 'is-current' : '',
					onmousedown: function ( event ) {
						event.preventDefault();
						index = i;
						flip( item );
					}
				}, h( 'span', { class: 'csmith-check' } ), item.name );
			} ) : h( 'li', { class: 'is-empty' }, t.noResults ) );
			if ( index >= 0 ) {
				box.setAttribute( 'aria-activedescendant', listId + '-' + index );
				if ( list.children[ index ] ) {
					list.children[ index ].scrollIntoView( { block: 'nearest' } );
				}
			} else {
				box.removeAttribute( 'aria-activedescendant' );
			}
		}

		function open( state ) {
			el.classList.toggle( 'is-open', state );
			box.setAttribute( 'aria-expanded', state ? 'true' : 'false' );
		}

		function load() {
			var current = ++request;
			api( 'POST', '/search/' + kind, { q: box.value.trim() } ).then( function ( result ) {
				if ( current !== request || document.activeElement !== box ) {
					return;
				}
				found = result;
				index = -1;
				drawList();
				open( true );
			}, fail );
		}

		box.addEventListener( 'focus', load );
		box.addEventListener( 'input', debounce( load, 250 ) );
		box.addEventListener( 'blur', function () {
			open( false );
		} );
		box.addEventListener( 'keydown', function ( event ) {
			var isOpen = el.classList.contains( 'is-open' );
			if ( event.key === 'ArrowDown' || event.key === 'ArrowUp' ) {
				event.preventDefault();
				if ( ! isOpen ) {
					load();
				} else if ( found.length ) {
					index = ( index + ( event.key === 'ArrowDown' ? 1 : -1 ) + found.length ) % found.length;
					drawList();
				}
			} else if ( event.key === 'Enter' ) {
				event.preventDefault();
				if ( isOpen && index >= 0 ) {
					flip( found[ index ] );
				}
			} else if ( event.key === 'Escape' && isOpen ) {
				event.stopPropagation();
				open( false );
			} else if ( event.key === 'Backspace' && box.value === '' && items.length ) {
				flip( items[ items.length - 1 ] );
			}
		} );

		drawChips();
		return el;
	}

	/* ---------------------------------------------------------------- Campaign form */

	function blank() {
		return {
			id: 0, name: '', type: 'bxgy', status: 'active', scope: 'all', scope_ids: [], start_at: '', end_at: '',
			rules: {}, options: { badge_text: '', badge_color: '', show_badge: true, exclude_sale: false, stackable: true }
		};
	}

	function openForm( source, scopeItems ) {
		var data = Object.assign( blank(), JSON.parse( JSON.stringify( source || {} ) ) );
		data.options = Object.assign( blank().options, data.options );

		// Every type keeps its own values while the user switches between types.
		var rules = {
			bxgy: { buy: 3, pay: 2, repeat: 'repeat' },
			cheapest: { buy: 2, percent: 50, repeat: 'repeat' },
			spend: { threshold: 3000, amount: 500, max: '', repeat: 'repeat' },
			payment: { methods: [ { method: '', kind: 'percent', value: 5 } ] },
			fixed: { kind: 'percent', value: 10 }
		};
		Object.assign( rules[ data.type ], data.rules );

		var picked = { categories: [], brands: [], products: [] };
		if ( data.scope !== 'all' ) {
			picked[ data.scope ] = scopeItems || [];
		}

		var saving = false;
		var initial = '';
		var dialog = modal( data.id ? t.editCampaign : t.newCampaign, { dirty: function () {
			return ! saving && payload() !== initial;
		} } );

		var rulesBox = h( 'div', { class: 'csmith-stack' } );
		var scopeBox = h( 'div', {} );
		var preview = h( 'span', { class: 'csmith-badge' } );
		var colorBox = h( 'div', { class: 'csmith-color' } );

		function payload() {
			return JSON.stringify( {
				name: data.name, type: data.type, status: data.status, scope: data.scope,
				scope_ids: data.scope === 'all' ? [] : picked[ data.scope ].map( function ( item ) {
					return item.id;
				} ),
				rules: rules[ data.type ], options: data.options, start_at: data.start_at, end_at: data.end_at
			} );
		}

		function num( value ) {
			return parseFloat( String( value ).replace( ',', '.' ) ) || 0;
		}

		function discountText( kind, value ) {
			var parsed = num( value );
			return kind === 'amount' ? number( parsed ) + ' ' + C.currency : percent( parsed );
		}

		function autoLabel() {
			var r = rules[ data.type ];
			if ( data.type === 'bxgy' ) {
				return fmt( t.exBxgy, r.buy || '?', r.pay || '?' );
			}
			if ( data.type === 'cheapest' ) {
				return fmt( t.autoCheapest, r.buy || '?', discountText( 'percent', r.percent ) );
			}
			if ( data.type === 'spend' ) {
				return fmt( r.repeat === 'once' ? t.autoSpendOnce : t.autoSpend, discountText( 'amount', r.amount ), discountText( 'amount', r.threshold ) );
			}
			if ( data.type === 'fixed' ) {
				return fmt( t.autoFixed, discountText( r.kind, r.value ) );
			}
			if ( r.methods.length === 1 ) {
				var gateway = C.gateways.filter( function ( item ) {
					return item.id === r.methods[ 0 ].method;
				} )[ 0 ];
				return fmt( t.autoPayment, discountText( r.methods[ 0 ].kind, r.methods[ 0 ].value ), gateway ? gateway.title : '…' );
			}
			return t.type_payment;
		}

		function drawPreview() {
			preview.textContent = data.options.badge_text.trim() || autoLabel();
			preview.style.background = data.options.badge_color || C.settings.badge_color;
			preview.style.color = C.settings.badge_text_color;
			badgeInput.placeholder = autoLabel();
		}

		function drawColor() {
			var pick = h( 'input', { type: 'color', value: data.options.badge_color || C.settings.badge_color, 'aria-label': t.fBadgeColor, oninput: function ( event ) {
				data.options.badge_color = event.target.value;
				drawPreview();
				reset.hidden = false;
			} } );
			var reset = h( 'button', { type: 'button', class: 'csmith-link', onclick: function () {
				data.options.badge_color = '';
				drawColor();
				drawPreview();
			} }, t.fDefaultColor );
			reset.hidden = ! data.options.badge_color;
			fill( colorBox, pick, reset );
		}

		function setRule( key, redraw ) {
			return function ( value ) {
				rules[ data.type ][ key ] = value;
				if ( redraw ) {
					drawRules();
				}
				drawExample();
				drawPreview();
			};
		}

		var example = h( 'p', { class: 'csmith-example' } );

		function drawExample() {
			var r = rules[ data.type ];
			var buy = parseInt( r.buy, 10 );
			var pay = parseInt( r.pay, 10 );
			var parts = [];
			if ( data.type === 'spend' ) {
				var step = num( r.threshold );
				var off = num( r.amount );
				var max = num( r.max );
				if ( step <= 0 || off <= 0 || off >= step ) {
					fill( example );
					return;
				}
				( r.repeat === 'repeat' ? [ 1, 2, 3 ] : [ 1, 3 ] ).forEach( function ( n ) {
					var steps = r.repeat === 'repeat' ? n : 1;
					var discount = max > 0 ? Math.min( max, steps * off ) : steps * off;
					parts.push( fmt( t.exSpend, discountText( 'amount', step * n ), discountText( 'amount', discount ) ) );
				} );
				fill( example, h( 'strong', {}, t.inCart ), ' ', parts.join( ' · ' ) );
				return;
			}
			if ( data.type !== 'bxgy' && data.type !== 'cheapest' ) {
				fill( example );
				return;
			}
			if ( ! buy || buy < 2 || ( data.type === 'bxgy' && ( ! pay || pay >= buy ) ) ) {
				fill( example );
				return;
			}
			( r.repeat === 'repeat' ? [ 1, 2, 3 ] : [ 1 ] ).forEach( function ( n ) {
				parts.push( data.type === 'bxgy' ? fmt( t.exBxgy, buy * n, pay * n ) : fmt( t.exCheapest, buy * n, n ) );
			} );
			fill( example, h( 'strong', {}, t.inCart ), ' ', parts.join( ' · ' ) );
		}

		function drawRules() {
			var r = rules[ data.type ];
			var num = { min: 1, step: 1, inputmode: 'numeric' };
			var repeat = function () {
				return field( 'repeat', t.fRepeat, select( r.repeat, [ [ 'repeat', t.repeat ], [ 'once', t.once ] ], setRule( 'repeat' ) ) );
			};

			if ( data.type === 'bxgy' ) {
				fill( rulesBox,
					h( 'div', { class: 'csmith-grid' },
						field( 'buy', t.fBuy, input( 'number', r.buy, setRule( 'buy' ), Object.assign( {}, num, { min: 2 } ) ) ),
						field( 'pay', t.fPay, input( 'number', r.pay, setRule( 'pay' ), num ) )
					),
					repeat(), example
				);
			} else if ( data.type === 'cheapest' ) {
				fill( rulesBox,
					h( 'div', { class: 'csmith-grid' },
						field( 'buy', t.fBuy, input( 'number', r.buy, setRule( 'buy' ), Object.assign( {}, num, { min: 2 } ) ) ),
						field( 'percent', t.fPercent, input( 'number', r.percent, setRule( 'percent' ), { min: 0, max: 100, step: 'any' } ) )
					),
					repeat(), example
				);
			} else if ( data.type === 'spend' ) {
				var money = { min: 0, step: 'any', inputmode: 'decimal' };
				fill( rulesBox,
					h( 'div', { class: 'csmith-grid' },
						field( 'threshold', t.fThreshold, input( 'number', r.threshold, setRule( 'threshold' ), money ) ),
						field( 'amount', t.fSpendAmount, input( 'number', r.amount, setRule( 'amount' ), money ) )
					),
					h( 'div', { class: 'csmith-grid' },
						field( 'repeat', t.fRepeat, select( r.repeat, [ [ 'repeat', t.repeatSpend ], [ 'once', t.onceSpend ] ], setRule( 'repeat' ) ) ),
						field( 'max', t.fMax, input( 'number', r.max, setRule( 'max' ), money ), t.fMaxNote )
					),
					example,
					h( 'p', { class: 'csmith-note' }, t.spendNote )
				);
			} else if ( data.type === 'fixed' ) {
				fill( rulesBox, h( 'div', { class: 'csmith-grid' },
					field( 'kind', t.fKind, select( r.kind, kinds(), setRule( 'kind', true ) ) ),
					field( 'value', t.fValue, input( 'number', r.value, setRule( 'value' ), { min: 0, step: 'any' } ), r.kind === 'amount' ? t.amountNote : '' )
				) );
			} else {
				drawMethods( r );
			}
			drawExample();
		}

		function kinds() {
			return [ [ 'percent', t.kindPercent ], [ 'amount', t.kindAmount ] ];
		}

		function drawMethods( r ) {
			var options = [ [ '', t.chooseMethod ] ].concat( C.gateways.map( function ( gateway ) {
				return [ gateway.id, gateway.title + ( gateway.enabled ? '' : ' (' + t.disabledMethod + ')' ) ];
			} ) );
			var rows = r.methods.map( function ( row, i ) {
				var known = ! row.method || C.gateways.some( function ( gateway ) {
					return gateway.id === row.method;
				} );
				var set = function ( key, redraw ) {
					return function ( value ) {
						row[ key ] = value;
						if ( redraw ) {
							drawRules();
						}
						drawPreview();
					};
				};
				return h( 'div', { class: 'csmith-method' },
					select( row.method, known ? options : options.concat( [ [ row.method, row.method ] ] ), set( 'method' ), { 'aria-label': t.fMethod } ),
					select( row.kind, kinds(), set( 'kind', true ), { 'aria-label': t.fKind } ),
					input( 'number', row.value, set( 'value' ), { min: 0, step: 'any', 'aria-label': t.fValue } ),
					r.methods.length > 1 ? h( 'button', { type: 'button', class: 'csmith-iconbtn', 'aria-label': t.remove, onclick: function () {
						r.methods.splice( i, 1 );
						drawRules();
						drawPreview();
					} }, icon( 'trash' ) ) : h( 'span', {} )
				);
			} );
			fill( rulesBox, h( 'div', { class: 'csmith-field', 'data-field': 'methods', role: 'group', 'aria-label': t.fMethods },
				h( 'span', { class: 'csmith-label' }, t.fMethods ),
				rows,
				h( 'button', { type: 'button', class: 'csmith-btn is-quiet', onclick: function () {
					r.methods.push( { method: '', kind: 'percent', value: 5 } );
					drawRules();
					drawPreview();
				} }, icon( 'plus' ), t.addMethod ),
				r.methods.some( function ( row ) {
					return row.kind === 'amount';
				} ) ? h( 'p', { class: 'csmith-note' }, t.payAmountNote ) : null,
				h( 'p', { class: 'csmith-error', role: 'alert' } )
			) );
		}

		function drawScope() {
			if ( data.scope === 'all' ) {
				fill( scopeBox );
				return;
			}
			if ( data.scope === 'brands' && ! C.hasBrands ) {
				fill( scopeBox, h( 'p', { class: 'csmith-note' }, t.noBrands ) );
				return;
			}
			var kind = data.scope;
			fill( scopeBox, h( 'div', { class: 'csmith-field', 'data-field': 'scope_ids' },
				picker( kind, picked[ kind ], function ( items ) {
					picked[ kind ] = items;
				} ),
				h( 'p', { class: 'csmith-error', role: 'alert' } )
			) );
		}

		var typeName = id();
		var typeCards = h( 'div', { class: 'csmith-cards', role: 'radiogroup', 'aria-label': t.fType }, TYPES.map( function ( type ) {
			return h( 'label', { class: 'csmith-card' },
				h( 'input', { type: 'radio', name: typeName, value: type, checked: data.type === type, onchange: function () {
					data.type = type;
					drawRules();
					drawPreview();
				} } ),
				h( 'span', { class: 'csmith-card__in' },
					h( 'span', { class: 'csmith-typeicon is-' + type }, icon( type ) ),
					h( 'span', {}, h( 'strong', {}, t[ 'type_' + type ] ), h( 'span', { class: 'csmith-note' }, t[ 'hint_' + type ] ) )
				)
			);
		} ) );

		var scopeName = id();
		var scopeTabs = h( 'div', { class: 'csmith-segment', role: 'radiogroup', 'aria-label': t.fScope }, SCOPES.map( function ( scope ) {
			return h( 'label', {},
				h( 'input', { type: 'radio', name: scopeName, value: scope, checked: data.scope === scope, onchange: function () {
					data.scope = scope;
					drawScope();
				} } ),
				h( 'span', {}, t[ 'scope_' + scope ] )
			);
		} ) );

		var badgeInput = input( 'text', data.options.badge_text, function ( value ) {
			data.options.badge_text = value;
			drawPreview();
		}, { maxlength: 60 } );

		var option = function ( key ) {
			return function ( value ) {
				data.options[ key ] = value;
			};
		};

		add( dialog.body, [
			field( 'name', t.fName, input( 'text', data.name, function ( value ) {
				data.name = value;
			}, { placeholder: t.fNamePh, maxlength: 190 } ) ),
			h( 'section', {}, h( 'h3', {}, t.fType ), typeCards ),
			h( 'section', {}, h( 'h3', {}, t.secRules ), rulesBox ),
			h( 'section', {}, h( 'h3', {}, t.secScope ), scopeTabs, scopeBox ),
			h( 'section', {}, h( 'h3', {}, t.secDates ),
				h( 'div', { class: 'csmith-grid' },
					field( 'start_at', t.fStart, input( 'datetime-local', data.start_at, function ( value ) {
						data.start_at = value;
					} ) ),
					field( 'end_at', t.fEnd, input( 'datetime-local', data.end_at, function ( value ) {
						data.end_at = value;
					} ) )
				),
				h( 'p', { class: 'csmith-note' }, fmt( t.dateNote, C.timezone ) )
			),
			h( 'section', {}, h( 'h3', {}, t.secLook ),
				h( 'div', { class: 'csmith-grid' },
					field( 'badge_text', t.fBadge, badgeInput, t.fBadgeNote ),
					h( 'div', { class: 'csmith-field' }, h( 'span', { class: 'csmith-label' }, t.fBadgeColor ), colorBox )
				),
				h( 'div', { class: 'csmith-preview' }, h( 'span', {}, t.preview ), preview ),
				toggle( t.fShowBadge, data.options.show_badge, option( 'show_badge' ) ),
				toggle( t.fExcludeSale, data.options.exclude_sale, option( 'exclude_sale' ) ),
				toggle( t.fStackable, data.options.stackable, option( 'stackable' ), t.fStackableNote ),
				toggle( t.fActive, data.status === 'active', function ( value ) {
					data.status = value ? 'active' : 'passive';
				} )
			)
		] );

		var saveButton = h( 'button', { type: 'button', class: 'csmith-btn is-primary', onclick: function () {
			saveButton.disabled = true;
			api( data.id ? 'PUT' : 'POST', '/campaigns' + ( data.id ? '/' + data.id : '' ), JSON.parse( payload() ) ).then( function () {
				saving = true;
				dialog.close();
				toast( t.saved );
				load();
			}, function ( error ) {
				saveButton.disabled = false;
				showErrors( dialog.body, ( error.data && error.data.fields ) || {} );
				fail( error );
			} );
		} }, t.save );
		add( dialog.foot, [ h( 'button', { type: 'button', class: 'csmith-btn', onclick: dialog.tryClose }, t.cancel ), saveButton ] );

		drawRules();
		drawScope();
		drawColor();
		drawPreview();
		initial = scopeItems && ! data.id ? '' : payload();
	}

	function edit( campaign ) {
		api( 'GET', '/campaigns/' + campaign.id ).then( function ( full ) {
			openForm( full, full.scope_items );
		}, fail );
	}

	/* ---------------------------------------------------------------- Settings */

	function openSettings() {
		var data = Object.assign( {}, C.settings );
		var before = JSON.stringify( data );
		var dialog = modal( t.settings, { dirty: function () {
			return JSON.stringify( data ) !== before;
		} } );
		var set = function ( key ) {
			return function ( value ) {
				data[ key ] = value;
			};
		};
		var color = function ( key, label ) {
			return field( key, label, input( 'color', data[ key ], set( key ), { class: 'csmith-colorinput' } ) );
		};

		add( dialog.body, [
			h( 'section', {}, h( 'h3', {}, t.setDisplay ),
				toggle( t.setLoop, data.show_loop, set( 'show_loop' ) ),
				toggle( t.setSingle, data.show_single, set( 'show_single' ) ),
				toggle( t.setCart, data.show_cart, set( 'show_cart' ) ),
				h( 'div', { class: 'csmith-grid is-three' },
					field( 'badge_position', t.setPosition, select( data.badge_position, [ [ 'left', t.posLeft ], [ 'right', t.posRight ], [ 'below', t.posBelow ] ], set( 'badge_position' ) ) ),
					color( 'badge_color', t.setBg ),
					color( 'badge_text_color', t.setFg )
				)
			),
			h( 'section', {}, h( 'h3', {}, t.setBehaviour ),
				toggle( t.setCoupons, data.combine_with_coupons, set( 'combine_with_coupons' ), t.setCouponsNote ),
				toggle( t.setTrack, data.track_views, set( 'track_views' ), t.setTrackNote ),
				field( 'brand_taxonomy', t.setBrand, select( data.brand_taxonomy, [ [ '', t.setBrandAuto ] ].concat( C.brands.map( function ( brand ) {
					return [ brand.value, brand.label ];
				} ) ), set( 'brand_taxonomy' ) ) )
			),
			h( 'section', {}, h( 'h3', {}, t.setData ), toggle( t.setDelete, data.delete_data, set( 'delete_data' ) ) )
		] );

		var saveButton = h( 'button', { type: 'button', class: 'csmith-btn is-primary', onclick: function () {
			saveButton.disabled = true;
			api( 'POST', '/settings', data ).then( function ( saved ) {
				C.settings = saved;
				dialog.close();
				toast( t.settingsSaved );
			}, function ( error ) {
				saveButton.disabled = false;
				fail( error );
			} );
		} }, t.saveSettings );
		add( dialog.foot, [ h( 'button', { type: 'button', class: 'csmith-btn', onclick: dialog.tryClose }, t.cancel ), saveButton ] );
	}

	/* ---------------------------------------------------------------- Results */

	function openStats( campaign ) {
		var dialog = modal( campaign.name, { wide: true } );
		add( dialog.body, h( 'p', { class: 'csmith-note' }, t.loading ) );
		add( dialog.foot, h( 'button', { type: 'button', class: 'csmith-btn', onclick: dialog.close }, t.close ) );

		api( 'GET', '/campaigns/' + campaign.id + '/stats' ).then( function ( data ) {
			var s = data.totals;
			var rate = function ( value ) {
				return value === null ? '–' : percent( value );
			};
			var tiles = [
				[ t.statRevenue, s.revenue_text ], [ t.statOrders, number( s.orders ) ], [ t.statUnits, number( s.quantity ) ], [ t.statAverage, s.average ],
				[ t.statDiscount, s.discount_text ], [ t.statViews, number( s.views ) ], [ t.statShare, rate( s.view_share ) ], [ t.statConversion, rate( s.conversion ) ]
			];
			if ( s.pending ) {
				tiles.push( [ t.statPending, number( s.pending ) ] );
			}

			fill( dialog.body,
				h( 'div', { class: 'csmith-statehead' }, pill( campaign.state ), h( 'span', { class: 'csmith-note' }, dates( campaign ) ) ),
				h( 'dl', { class: 'csmith-tiles' }, tiles.map( function ( tile ) {
					return h( 'div', {}, h( 'dt', {}, tile[ 0 ] ), h( 'dd', {}, tile[ 1 ] ) );
				} ) ),
				h( 'p', { class: 'csmith-note' }, t.statNote ),
				! s.views && ! data.products.length ? h( 'p', { class: 'csmith-blank' }, t.noData ) : [
					h( 'div', { class: 'csmith-charts' },
						chart( t.chartViews, data.days, 'views', function ( day ) {
							return number( day.views );
						} ),
						chart( t.chartRevenue, data.days, 'revenue', function ( day ) {
							return day.revenue_text;
						} )
					),
					h( 'h3', {}, t.statProducts ),
					h( 'div', { class: 'csmith-scroll' }, h( 'table', { class: 'csmith-mini' },
						h( 'thead', {}, h( 'tr', {}, [ t.colProduct, t.colViews, t.colOrders, t.colConversion, t.colQuantity, t.colRevenue ].map( function ( text ) {
							return h( 'th', { scope: 'col' }, text );
						} ) ) ),
						h( 'tbody', {}, data.products.map( function ( row ) {
							return h( 'tr', {},
								h( 'th', { scope: 'row' }, row.name ),
								h( 'td', {}, number( row.views ) ), h( 'td', {}, number( row.orders ) ), h( 'td', {}, rate( row.conversion ) ),
								h( 'td', {}, number( row.quantity ) ), h( 'td', {}, row.revenue_text )
							);
						} ) )
					) )
				]
			);
		}, function ( error ) {
			fill( dialog.body, h( 'p', { class: 'csmith-blank' }, error.message || t.error ) );
		} );
	}

	function chart( title, days, key, text ) {
		var max = Math.max.apply( null, days.map( function ( day ) {
			return day[ key ];
		} ) );
		var peak = days.filter( function ( day ) {
			return day[ key ] === max;
		} )[ 0 ];
		var tip = h( 'div', { class: 'csmith-chart__tip', role: 'status' } );
		var plot = h( 'div', { class: 'csmith-chart__plot' }, days.map( function ( day, i ) {
			var bar = h( 'span', { class: 'csmith-chart__bar' } );
			bar.style.height = max > 0 && day[ key ] > 0 ? Math.max( 2, 100 * day[ key ] / max ) + '%' : '0';
			var show = function () {
				tip.textContent = day.day + ': ' + text( day );
				tip.style.left = ( 100 * ( i + 0.5 ) / days.length ) + '%';
				tip.classList.add( 'is-on' );
				tip.classList.toggle( 'is-end', i > days.length * 0.7 );
				tip.classList.toggle( 'is-start', i < days.length * 0.3 );
			};
			var hide = function () {
				tip.classList.remove( 'is-on' );
			};
			return h( 'button', { type: 'button', class: 'csmith-chart__col', 'aria-label': day.day + ': ' + text( day ), onmouseenter: show, onfocus: show, onmouseleave: hide, onblur: hide }, bar );
		} ) );
		return h( 'figure', { class: 'csmith-chart' },
			h( 'figcaption', {}, h( 'strong', {}, title ), h( 'span', {}, max > 0 ? peak.day + ': ' + text( peak ) : '–' ) ),
			h( 'div', { class: 'csmith-chart__wrap' }, plot, tip ),
			h( 'div', { class: 'csmith-chart__axis' }, h( 'span', {}, days[ 0 ].day ), h( 'span', {}, days[ days.length - 1 ].day ) )
		);
	}

	/* ---------------------------------------------------------------- List */

	var summaryBox = h( 'dl', { class: 'csmith-summary' } );
	var tabsBox = h( 'div', { class: 'csmith-tabs', role: 'group' } );
	var bulkBox = h( 'div', { class: 'csmith-bulk' } );
	var listBox = h( 'div', { class: 'csmith-list' } );
	var pagerBox = h( 'div', { class: 'csmith-pager' } );

	function stateLabel( state ) {
		return state === 'ended' ? t.past : t[ state ];
	}

	function pill( state ) {
		return h( 'span', { class: 'csmith-pill is-' + state }, t[ state ] );
	}

	function dates( campaign ) {
		return ( campaign.start_text || t.fromNow ) + ' → ' + ( campaign.end_text || t.noEnd );
	}

	function scopeText( campaign ) {
		return t[ 'scope_' + campaign.scope ] + ( campaign.scope === 'all' ? '' : ' (' + number( campaign.scope_ids.length ) + ')' );
	}

	function selectedIds() {
		return Object.keys( ui.selected ).map( Number );
	}

	function load() {
		var current = ++ui.request;
		listBox.setAttribute( 'aria-busy', 'true' );
		api( 'GET', '/campaigns' + query( { state: ui.state, type: ui.type, search: ui.search, page: ui.page } ) ).then( function ( data ) {
			if ( current !== ui.request ) {
				return;
			}
			if ( ! data.items.length && ui.page > 1 ) {
				ui.page = Math.max( 1, data.pages );
				load();
				return;
			}
			draw( data );
		}, function ( error ) {
			if ( current !== ui.request ) {
				return;
			}
			listBox.removeAttribute( 'aria-busy' );
			fill( listBox, h( 'div', { class: 'csmith-blank' }, h( 'p', {}, error.message || t.error ), h( 'button', { type: 'button', class: 'csmith-btn', onclick: load }, t.retry ) ) );
		} );
	}

	function draw( data ) {
		ui.selected = {};
		listBox.removeAttribute( 'aria-busy' );

		var s = data.summary;
		fill( summaryBox, [
			[ t.sumActive, number( s.active ), t.now ], [ t.sumRevenue, s.revenue_text, t.last30 ], [ t.sumOrders, number( s.orders ), t.last30 ],
			[ t.sumDiscount, s.discount_text, t.last30 ], [ t.sumViews, number( s.views ), t.last30 ]
		].map( function ( item ) {
			return h( 'div', {}, h( 'dt', {}, item[ 0 ] ), h( 'dd', {}, item[ 1 ] ), h( 'dd', { class: 'csmith-note' }, item[ 2 ] ) );
		} ) );

		fill( tabsBox, STATES.map( function ( state ) {
			return h( 'button', { type: 'button', 'aria-pressed': ui.state === state ? 'true' : 'false', onclick: function () {
				ui.state = state;
				ui.page = 1;
				load();
			} }, stateLabel( state ), h( 'span', { class: 'csmith-count' }, number( data.counts[ state ] ) ) );
		} ) );

		drawBulk();

		if ( ! data.items.length ) {
			fill( listBox, h( 'div', { class: 'csmith-blank' }, data.counts.all ? h( 'p', {}, t.nothing ) : [
				h( 'h2', {}, t.empty ), h( 'p', {}, t.emptyText ),
				h( 'button', { type: 'button', class: 'csmith-btn is-primary', onclick: function () {
					openForm();
				} }, icon( 'plus' ), t.newCampaign )
			] ) );
			fill( pagerBox );
			return;
		}

		var boxes = [];
		var master = h( 'input', { type: 'checkbox', 'aria-label': t.selectAll, onchange: function () {
			boxes.forEach( function ( item ) {
				item.box.checked = master.checked;
				mark( item.id, master.checked );
			} );
			drawBulk();
		} } );

		function mark( campaignId, on ) {
			if ( on ) {
				ui.selected[ campaignId ] = true;
			} else {
				delete ui.selected[ campaignId ];
			}
		}

		fill( listBox, h( 'table', { class: 'csmith-table' },
			h( 'thead', {}, h( 'tr', {},
				h( 'th', { scope: 'col', class: 'is-check' }, master ),
				[ t.colCampaign, t.colDates, t.colState, t.colViews, t.colOrders, t.colRevenue ].map( function ( text, i ) {
					return h( 'th', { scope: 'col', class: i > 2 ? 'is-num' : '' }, text );
				} ),
				h( 'th', { scope: 'col' } )
			) ),
			h( 'tbody', {}, data.items.map( function ( campaign ) {
				var box = h( 'input', { type: 'checkbox', 'aria-label': t.select + ': ' + campaign.name, onchange: function () {
					mark( campaign.id, box.checked );
					master.checked = selectedIds().length === boxes.length;
					drawBulk();
				} } );
				boxes.push( { id: campaign.id, box: box } );
				return row( campaign, box );
			} ) )
		) );

		fill( pagerBox, data.pages > 1 ? [
			h( 'button', { type: 'button', class: 'csmith-btn', disabled: ui.page <= 1, onclick: function () {
				ui.page -= 1;
				load();
			} }, t.previous ),
			h( 'span', {}, fmt( t.page, ui.page, data.pages ) ),
			h( 'button', { type: 'button', class: 'csmith-btn', disabled: ui.page >= data.pages, onclick: function () {
				ui.page += 1;
				load();
			} }, t.next )
		] : null );
	}

	function row( campaign, box ) {
		var sw = h( 'input', { type: 'checkbox', checked: campaign.status === 'active', disabled: campaign.state === 'ended', 'aria-label': t.toggle + ': ' + campaign.name, onchange: function () {
			sw.disabled = true;
			api( 'POST', '/campaigns/' + campaign.id + '/status', { status: sw.checked ? 'active' : 'passive' } ).then( load, function ( error ) {
				sw.checked = ! sw.checked;
				sw.disabled = false;
				fail( error );
			} );
		} } );
		var action = function ( name, label, fn ) {
			return h( 'button', { type: 'button', class: 'csmith-iconbtn', title: label, 'aria-label': label + ': ' + campaign.name, onclick: fn }, icon( name ) );
		};

		return h( 'tr', {},
			h( 'td', { class: 'is-check' }, box ),
			h( 'td', { class: 'is-main' }, h( 'div', {},
				h( 'span', { class: 'csmith-typeicon is-' + campaign.type }, icon( campaign.type ) ),
				h( 'span', {},
					h( 'button', { type: 'button', class: 'csmith-name', onclick: function () {
						edit( campaign );
					} }, campaign.name ),
					h( 'span', { class: 'csmith-note' }, campaign.label + ' · ' + scopeText( campaign ) )
				)
			) ),
			h( 'td', { class: 'csmith-dates', 'data-label': t.colDates }, h( 'span', {}, campaign.start_text || t.fromNow ), h( 'span', {}, campaign.end_text || t.noEnd ) ),
			h( 'td', { 'data-label': t.colState }, h( 'span', { class: 'csmith-state' }, h( 'label', { class: 'csmith-switch' }, sw, h( 'span', { class: 'csmith-switch__track' } ) ), pill( campaign.state ) ) ),
			h( 'td', { class: 'is-num', 'data-label': t.colViews }, number( campaign.totals.views ) ),
			h( 'td', { class: 'is-num', 'data-label': t.colOrders }, number( campaign.totals.orders ) ),
			h( 'td', { class: 'is-num', 'data-label': t.colRevenue }, campaign.totals.revenue_text ),
			h( 'td', { class: 'is-actions' }, h( 'span', {},
				action( 'stats', t.stats, function () {
					openStats( campaign );
				} ),
				action( 'edit', t.edit, function () {
					edit( campaign );
				} ),
				action( 'copy', t.duplicate, function () {
					api( 'POST', '/campaigns/' + campaign.id + '/duplicate' ).then( function () {
						toast( t.duplicated );
						load();
					}, fail );
				} ),
				action( 'trash', t.delete, function () {
					if ( window.confirm( fmt( t.confirmDelete, campaign.name ) ) ) {
						api( 'DELETE', '/campaigns/' + campaign.id ).then( function () {
							toast( t.deleted );
							load();
						}, fail );
					}
				} )
			) )
		);
	}

	function drawBulk() {
		var ids = selectedIds();
		if ( ! ids.length ) {
			fill( bulkBox );
			return;
		}
		var run = function ( action ) {
			return function () {
				if ( action === 'delete' && ! window.confirm( fmt( t.confirmBulk, ids.length ) ) ) {
					return;
				}
				api( 'POST', '/campaigns/bulk', { ids: ids, action: action } ).then( function () {
					toast( t.updated );
					load();
				}, fail );
			};
		};
		fill( bulkBox,
			h( 'strong', {}, fmt( t.selected, number( ids.length ) ) ),
			h( 'button', { type: 'button', class: 'csmith-btn is-quiet', onclick: run( 'active' ) }, t.activate ),
			h( 'button', { type: 'button', class: 'csmith-btn is-quiet', onclick: run( 'passive' ) }, t.deactivate ),
			h( 'button', { type: 'button', class: 'csmith-btn is-quiet is-danger', onclick: run( 'delete' ) }, t.delete )
		);
	}

	/* ---------------------------------------------------------------- Page */

	add( root, [
		h( 'header', { class: 'csmith-head' },
			h( 'div', {}, h( 'h2', {}, t.title ), h( 'p', {}, t.subtitle ) ),
			h( 'div', { class: 'csmith-head__actions' },
				h( 'button', { type: 'button', class: 'csmith-btn', onclick: openSettings }, icon( 'gear' ), t.settings ),
				h( 'button', { type: 'button', class: 'csmith-btn is-primary', onclick: function () {
					openForm();
				} }, icon( 'plus' ), t.newCampaign )
			)
		),
		summaryBox,
		h( 'div', { class: 'csmith-panel' },
			h( 'div', { class: 'csmith-bar' },
				tabsBox,
				h( 'div', { class: 'csmith-filters' },
					select( '', [ [ '', t.allTypes ] ].concat( TYPES.map( function ( type ) {
						return [ type, t[ 'type_' + type ] ];
					} ) ), function ( value ) {
						ui.type = value;
						ui.page = 1;
						load();
					}, { 'aria-label': t.fType } ),
					h( 'input', { type: 'search', class: 'csmith-input', placeholder: t.search, 'aria-label': t.search, oninput: debounce( function ( event ) {
						ui.search = event.target.value;
						ui.page = 1;
						load();
					}, 300 ) } )
				)
			),
			bulkBox, listBox, pagerBox
		)
	] );
	document.body.appendChild( toastBox );
	fill( listBox, h( 'p', { class: 'csmith-blank' }, t.loading ) );
	load();

	if ( C.selection.length ) {
		// Arriving from the product list: open the form for those products, and only once.
		window.history.replaceState( null, '', window.location.href.replace( /&selection=1/, '' ) );
		openForm( { scope: 'products' }, C.selection );
	}
}() );
