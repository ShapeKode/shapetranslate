/**
 * Admin behaviour for ShapeTranslate settings and wizard screens.
 *
 * Everything here is progressive: each screen renders and saves without this
 * file, so a failure to load costs presentation rather than function.
 *
 * Browser APIs used beyond ES5: `Element.closest`, `Element.classList`,
 * `HTMLElement.dataset`, `HTMLElement.hidden`, `String.prototype.normalize`,
 * `Element.scrollIntoView` with an options object, and `navigator.clipboard`.
 * Each is either guarded before use or degrades to plain behaviour.
 *
 * @package ShapeTranslate
 */
( function () {
	'use strict';

	/**
	 * Number of options from which the list opens with a search field.
	 *
	 * The bundled language catalog runs to a few hundred entries, which no one
	 * can scroll comfortably. A short list — the handful of languages a site has
	 * already added — is faster to read than to type into, so it stays plain.
	 *
	 * @type {number}
	 */
	var SEARCH_THRESHOLD = 8;

	/**
	 * Milliseconds a type-to-jump query stays open for more keys.
	 *
	 * @type {number}
	 */
	var TYPEAHEAD_TIMEOUT = 600;

	/**
	 * Milliseconds a copy button reports success before returning to its label.
	 *
	 * @type {number}
	 */
	var COPIED_TIMEOUT = 1500;

	/**
	 * Every enhanced select on the screen, for the shared outside-click handler.
	 *
	 * One listener on the document serves all of them. Registering a listener per
	 * select instead would bind the same behaviour to the document once per
	 * language field, and none of those could be unbound afterwards.
	 *
	 * @type {Array}
	 */
	var flagSelects = [];

	/**
	 * Returns a listener that calls one method of one object.
	 *
	 * @param {Object} instance Object owning the method.
	 * @param {string} method   Method name.
	 * @return {Function} Event listener.
	 */
	function bound( instance, method ) {
		return function ( event ) {
			instance[ method ]( event );
		};
	}

	/**
	 * Builds the flag element for one option.
	 *
	 * The wrapper is rendered even when a language has no bundled flag, so every
	 * label in the list starts at the same horizontal position.
	 *
	 * @param {string} url Flag URL, or an empty value.
	 * @return {HTMLElement} Flag wrapper.
	 */
	function buildFlag( url ) {
		var wrapper = document.createElement( 'span' );
		var image;

		wrapper.className = 'shapetranslate-flag-select__flag';

		if ( url ) {
			image = document.createElement( 'img' );

			image.className = 'shapetranslate-flag';
			image.src = url;
			image.alt = '';
			image.width = 18;
			image.height = 12;
			image.loading = 'lazy';
			image.decoding = 'async';
			wrapper.appendChild( image );
		}

		return wrapper;
	}

	/**
	 * Folds text to the form both the index and a query are compared in.
	 *
	 * Accents are stripped so a query typed on a keyboard that has none still
	 * reaches the language it names: `espanol` finds `Español`.
	 *
	 * @param {string} value Raw text.
	 * @return {string} Comparable text.
	 */
	function fold( value ) {
		var text = String( value ).toLowerCase();

		return text.normalize ? text.normalize( 'NFD' ).replace( /[\u0300-\u036F]/g, '' ) : text;
	}

	/**
	 * Dispatches a bubbling `change` event on one element.
	 *
	 * The constructor is used where it exists and the legacy factory elsewhere,
	 * so anything already listening to the select hears the same event either
	 * way.
	 *
	 * @param {HTMLElement} element Element to dispatch on.
	 * @return {void}
	 */
	function fireChange( element ) {
		var event;

		if ( 'function' === typeof window.Event ) {
			event = new window.Event( 'change', { bubbles: true } );
		} else {
			event = document.createEvent( 'Event' );
			event.initEvent( 'change', true, false );
		}

		element.dispatchEvent( event );
	}

	/**
	 * Replaces a select with a listbox that can show a flag beside each option.
	 *
	 * A native option cannot contain an image, so the select stays in the DOM as
	 * the value that is read and submitted, and this listbox drives it. Choosing
	 * an option dispatches `change` on the select, so anything already listening
	 * to it keeps working. When scripting is unavailable the plain select is what
	 * renders, which is why it is hidden here rather than in the stylesheet.
	 *
	 * A list long enough to need one opens with a search field. Filtering hides
	 * the items it excludes rather than rebuilding the list, so an item's place
	 * in `items` keeps matching its option's index in the select.
	 *
	 * @constructor
	 * @param {HTMLElement}       wrapper Container holding one select.
	 * @param {HTMLSelectElement} select  Select the listbox drives.
	 */
	function FlagSelect( wrapper, select ) {
		this.wrapper = wrapper;
		this.select = select;
		this.label = select.id ? document.querySelector( 'label[for="' + select.id + '"]' ) : null;
		this.toggle = document.createElement( 'button' );
		this.panel = document.createElement( 'div' );
		this.list = document.createElement( 'ul' );
		this.items = [];
		this.haystacks = [];
		this.searchable = select.options.length >= SEARCH_THRESHOLD;
		this.search = this.searchable ? document.createElement( 'input' ) : null;
		this.empty = this.searchable ? document.createElement( 'li' ) : null;
		this.matches = [];
		this.activeIndex = -1;
		this.typed = '';
		this.typedTimer = 0;

		// Whichever element holds focus while the list is open is the one that
		// owns `aria-activedescendant`.
		this.focusTarget = this.search || this.list;
	}

	/**
	 * Builds the listbox, wires it up, and puts it on the screen.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.mount = function () {
		this.buildChrome();
		this.buildOptions();
		this.buildSearch();
		this.bindEvents();
		this.insert();

		this.filter( '' );
		this.syncSelected();
		this.renderToggle();
	};

	/**
	 * Creates the toggle, the panel, and the list, and relates them by ARIA.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.buildChrome = function () {
		var toggle = this.toggle;
		var list = this.list;

		toggle.type = 'button';
		toggle.className = 'shapetranslate-flag-select__toggle';
		toggle.id = ( this.select.id || 'shapetranslate-flag-select' ) + '-toggle';
		toggle.setAttribute( 'aria-haspopup', 'listbox' );
		toggle.setAttribute( 'aria-expanded', 'false' );

		this.panel.className = 'shapetranslate-flag-select__panel';
		this.panel.hidden = true;

		list.className = 'shapetranslate-flag-select__list';
		list.id = toggle.id + '-list';
		list.tabIndex = -1;
		list.setAttribute( 'role', 'listbox' );
		toggle.setAttribute( 'aria-controls', list.id );
	};

	/**
	 * Renders one list item per option, and indexes what each one is found by.
	 *
	 * The items are collected in a fragment and inserted once, so a catalog of a
	 * few hundred languages reaches the document in a single operation.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.buildOptions = function () {
		var self = this;
		var fragment = document.createDocumentFragment();

		Array.prototype.forEach.call( this.select.options, function ( option, index ) {
			var item = document.createElement( 'li' );
			var text = document.createElement( 'span' );
			var name = option.textContent.trim();

			item.className = 'shapetranslate-flag-select__option';
			item.id = self.list.id + '-' + index;
			item.setAttribute( 'role', 'option' );
			item.setAttribute( 'aria-selected', 'false' );

			text.className = 'shapetranslate-flag-select__label';
			text.textContent = name;

			item.appendChild( buildFlag( option.dataset.flag ) );
			item.appendChild( text );
			fragment.appendChild( item );
			self.items.push( item );

			// A locale and a language code are what a reader knows a language by as
			// often as its name, so `bn`, `bn_BD` and `Bengali` all have to find it.
			self.haystacks.push(
				fold(
					[
						name,
						option.value,
						option.dataset.languageCode || '',
						option.dataset.urlSlug || ''
					].join( ' ' )
				)
			);
		} );

		this.list.appendChild( fragment );
	};

	/**
	 * Adds the search field and the empty-state row to a list long enough to need them.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.buildSearch = function () {
		var placeholder;

		if ( ! this.searchable ) {
			this.panel.appendChild( this.list );

			return;
		}

		// Labels come from the wrapper because this script is shared by every
		// admin screen and is enqueued without a translation handle.
		placeholder = this.wrapper.dataset.searchLabel || 'Search';

		this.search.type = 'search';
		this.search.className = 'shapetranslate-flag-select__search';
		this.search.id = this.toggle.id + '-search';
		this.search.autocomplete = 'off';
		this.search.placeholder = placeholder;
		this.search.setAttribute( 'aria-label', placeholder );
		this.search.setAttribute( 'role', 'combobox' );
		this.search.setAttribute( 'aria-expanded', 'true' );
		this.search.setAttribute( 'aria-autocomplete', 'list' );
		this.search.setAttribute( 'aria-controls', this.list.id );

		this.empty.className = 'shapetranslate-flag-select__empty';
		this.empty.setAttribute( 'role', 'presentation' );
		this.empty.textContent = this.wrapper.dataset.emptyText || 'No results found.';
		this.empty.hidden = true;

		this.panel.appendChild( this.search );
		this.list.appendChild( this.empty );
		this.panel.appendChild( this.list );
	};

	/**
	 * Attaches every listener the listbox needs.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.bindEvents = function () {
		var onKeydown = bound( this, 'onKeydown' );

		this.toggle.addEventListener( 'click', bound( this, 'onToggleClick' ) );
		this.toggle.addEventListener( 'keydown', bound( this, 'onToggleKeydown' ) );

		if ( this.search ) {
			this.search.addEventListener( 'input', bound( this, 'onSearchInput' ) );
			this.search.addEventListener( 'keydown', onKeydown );
		}

		this.list.addEventListener( 'keydown', onKeydown );
		this.list.addEventListener( 'click', bound( this, 'onListClick' ) );
		this.list.addEventListener( 'mousemove', bound( this, 'onListMousemove' ) );
		this.select.addEventListener( 'change', bound( this, 'onSelectChange' ) );
	};

	/**
	 * Hides the native select and puts the listbox in its place.
	 *
	 * Both new elements are inserted together so the wrapper is laid out once.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.insert = function () {
		var fragment = document.createDocumentFragment();

		this.select.hidden = true;
		this.wrapper.classList.add( 'is-enhanced' );

		fragment.appendChild( this.toggle );
		fragment.appendChild( this.panel );
		this.wrapper.appendChild( fragment );

		if ( this.label ) {
			this.label.htmlFor = this.toggle.id;
		}
	};

	/**
	 * Draws the selected option, with its flag, on the toggle.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.renderToggle = function () {
		var option = this.select.options[ this.select.selectedIndex ];
		var text = document.createElement( 'span' );
		var fragment = document.createDocumentFragment();

		text.className = 'shapetranslate-flag-select__label';
		text.textContent = option ? option.textContent.trim() : '';

		fragment.appendChild( buildFlag( option ? option.dataset.flag : '' ) );
		fragment.appendChild( text );

		this.toggle.textContent = '';
		this.toggle.appendChild( fragment );
	};

	/**
	 * Marks the item that matches the select's own value.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.syncSelected = function () {
		var selectedIndex = this.select.selectedIndex;

		this.items.forEach( function ( item, index ) {
			var selected = index === selectedIndex;

			item.classList.toggle( 'is-selected', selected );
			item.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
		} );
	};

	/**
	 * Moves the active highlight to one item, or clears it.
	 *
	 * @param {number} index Item index, or a value outside the list to clear.
	 * @return {void}
	 */
	FlagSelect.prototype.setActive = function ( index ) {
		var previous = this.activeIndex >= 0 ? this.items[ this.activeIndex ] : null;
		var item;

		if ( previous ) {
			previous.classList.remove( 'is-active' );
		}

		this.activeIndex = -1;
		this.focusTarget.removeAttribute( 'aria-activedescendant' );

		if ( index < 0 || index >= this.items.length ) {
			return;
		}

		item = this.items[ index ];

		if ( item.hidden ) {
			return;
		}

		this.activeIndex = index;
		item.classList.add( 'is-active' );
		this.focusTarget.setAttribute( 'aria-activedescendant', item.id );

		if ( ! this.panel.hidden ) {
			item.scrollIntoView( { block: 'nearest' } );
		}
	};

	/**
	 * Moves the active option through what the filter left behind.
	 *
	 * @param {number} delta Steps to move; a negative value moves up.
	 * @return {void}
	 */
	FlagSelect.prototype.moveActive = function ( delta ) {
		var matches = this.matches;
		var current;
		var next;

		if ( ! matches.length ) {
			return;
		}

		current = matches.indexOf( this.activeIndex );

		if ( current < 0 ) {
			next = 0 < delta ? 0 : matches.length - 1;
		} else {
			next = current + delta;
		}

		this.setActive( matches[ Math.min( Math.max( next, 0 ), matches.length - 1 ) ] );
	};

	/**
	 * Shows the options a query matches and hides the rest.
	 *
	 * An empty query restores the whole list and keeps the current value in
	 * view. Anything else moves to the first match, so Enter takes what the
	 * reader is already looking at.
	 *
	 * @param {string} query Raw query text.
	 * @return {void}
	 */
	FlagSelect.prototype.filter = function ( query ) {
		var self = this;
		var needle = fold( query.trim() );
		var leading = -1;
		var index;

		this.matches = [];

		this.items.forEach( function ( item, itemIndex ) {
			var hit = '' === needle || -1 !== self.haystacks[ itemIndex ].indexOf( needle );

			item.hidden = ! hit;

			if ( hit ) {
				self.matches.push( itemIndex );
			}
		} );

		if ( this.empty ) {
			this.empty.hidden = 0 !== this.matches.length;
		}

		if ( '' === needle && -1 !== this.matches.indexOf( this.select.selectedIndex ) ) {
			this.setActive( this.select.selectedIndex );

			return;
		}

		// Matching anywhere in the text is what makes a half-remembered name
		// findable, but a name that begins with the query is almost always the
		// one meant: `fr` leads on French rather than on Afrikaans.
		for ( index = 0; index < this.matches.length; index++ ) {
			if ( 0 === this.haystacks[ this.matches[ index ] ].indexOf( needle ) ) {
				leading = this.matches[ index ];
				break;
			}
		}

		if ( -1 !== leading ) {
			this.setActive( leading );

			return;
		}

		this.setActive( this.matches.length ? this.matches[ 0 ] : -1 );
	};

	/**
	 * Closes the list.
	 *
	 * @param {boolean} refocus Whether focus returns to the toggle.
	 * @return {void}
	 */
	FlagSelect.prototype.close = function ( refocus ) {
		if ( this.panel.hidden ) {
			return;
		}

		this.panel.hidden = true;
		this.toggle.setAttribute( 'aria-expanded', 'false' );
		this.setActive( -1 );

		if ( refocus ) {
			this.toggle.focus();
		}
	};

	/**
	 * Opens the list on the value it currently holds.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.open = function () {
		if ( ! this.panel.hidden ) {
			return;
		}

		this.panel.hidden = false;
		this.toggle.setAttribute( 'aria-expanded', 'true' );

		if ( this.search ) {
			// A fresh query every time: the narrowed list someone left behind is
			// rarely the one they open it for next.
			this.search.value = '';
		}

		this.filter( '' );
		this.focusTarget.focus();
	};

	/**
	 * Writes one option back to the select and closes the list.
	 *
	 * @param {number} index Item index.
	 * @return {void}
	 */
	FlagSelect.prototype.choose = function ( index ) {
		if ( index < 0 || index >= this.items.length ) {
			return;
		}

		this.select.selectedIndex = index;
		fireChange( this.select );
		this.close( true );
	};

	/**
	 * Mirrors the type-to-jump behaviour of a native select.
	 *
	 * A list that has a search field has no use for it, because those keys go to
	 * the field.
	 *
	 * @param {string} key Key that was pressed.
	 * @return {void}
	 */
	FlagSelect.prototype.typeahead = function ( key ) {
		var self = this;
		var current;
		var start;
		var offset;
		var index;

		if ( 1 !== key.length ) {
			return;
		}

		window.clearTimeout( this.typedTimer );
		this.typed += key.toLowerCase();
		this.typedTimer = window.setTimeout( function () {
			self.typed = '';
		}, TYPEAHEAD_TIMEOUT );

		current = Math.max( this.activeIndex, 0 );
		start = this.typed.length > 1 ? current : current + 1;

		for ( offset = 0; offset < this.items.length; offset++ ) {
			index = ( start + offset ) % this.items.length;

			if ( 0 === this.items[ index ].textContent.trim().toLowerCase().indexOf( this.typed ) ) {
				this.setActive( index );

				return;
			}
		}
	};

	/**
	 * Handles the keys that drive the list, from the field or from the list.
	 *
	 * Home, End and Space are left alone when there is a search field: inside
	 * a text field those keys belong to the caret and to typing.
	 *
	 * @param {KeyboardEvent} event Key event.
	 * @return {void}
	 */
	FlagSelect.prototype.onKeydown = function ( event ) {
		if ( event.ctrlKey || event.metaKey || event.altKey ) {
			return;
		}

		switch ( event.key ) {
			case 'ArrowDown':
				event.preventDefault();
				this.moveActive( 1 );
				break;
			case 'ArrowUp':
				event.preventDefault();
				this.moveActive( -1 );
				break;
			case 'Home':
				if ( this.search || ! this.matches.length ) {
					break;
				}

				event.preventDefault();
				this.setActive( this.matches[ 0 ] );
				break;
			case 'End':
				if ( this.search || ! this.matches.length ) {
					break;
				}

				event.preventDefault();
				this.setActive( this.matches[ this.matches.length - 1 ] );
				break;
			case 'Enter':
				// Also keeps the surrounding form from being submitted by a query
				// that matched nothing.
				event.preventDefault();
				this.choose( this.activeIndex );
				break;
			case ' ':
				if ( this.search ) {
					break;
				}

				event.preventDefault();
				this.choose( this.activeIndex );
				break;
			case 'Escape':
				event.preventDefault();
				this.close( true );
				break;
			case 'Tab':
				this.close( false );
				break;
			default:
				if ( ! this.search ) {
					this.typeahead( event.key );
				}

				break;
		}
	};

	/**
	 * Opens or closes the list from the toggle.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.onToggleClick = function () {
		if ( this.panel.hidden ) {
			this.open();
		} else {
			this.close( true );
		}
	};

	/**
	 * Opens the list from the toggle with an arrow key.
	 *
	 * @param {KeyboardEvent} event Key event.
	 * @return {void}
	 */
	FlagSelect.prototype.onToggleKeydown = function ( event ) {
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			event.preventDefault();
			this.open();
		}
	};

	/**
	 * Narrows the list to what the reader has typed.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.onSearchInput = function () {
		this.filter( this.search.value );
	};

	/**
	 * Chooses the option that was clicked.
	 *
	 * @param {MouseEvent} event Click event.
	 * @return {void}
	 */
	FlagSelect.prototype.onListClick = function ( event ) {
		var item = event.target.closest( '.shapetranslate-flag-select__option' );

		if ( item ) {
			this.choose( this.items.indexOf( item ) );
		}
	};

	/**
	 * Follows the pointer with the active highlight.
	 *
	 * @param {MouseEvent} event Pointer event.
	 * @return {void}
	 */
	FlagSelect.prototype.onListMousemove = function ( event ) {
		var item = event.target.closest( '.shapetranslate-flag-select__option' );

		if ( item ) {
			this.setActive( this.items.indexOf( item ) );
		}
	};

	/**
	 * Redraws the listbox after the select changed, from here or from elsewhere.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.onSelectChange = function () {
		this.syncSelected();
		this.renderToggle();
	};

	/**
	 * Rebuilds the list after options were added to or removed from the select.
	 *
	 * @return {void}
	 */
	FlagSelect.prototype.refreshOptions = function () {
		this.items.forEach( function ( item ) {
			item.remove();
		} );

		this.items = [];
		this.haystacks = [];
		this.buildOptions();
		this.filter( '' );
		this.syncSelected();
		this.renderToggle();
	};

	/**
	 * Reports whether one element is inside this select's wrapper.
	 *
	 * @param {EventTarget} target Element to test.
	 * @return {boolean} True when the element belongs to this select.
	 */
	FlagSelect.prototype.contains = function ( target ) {
		return this.wrapper.contains( target );
	};

	/**
	 * Asks for confirmation before following an element that requests it.
	 *
	 * @param {MouseEvent} event Click event.
	 * @return {void}
	 */
	/**
	 * Asks for confirmation in a modal styled like the rest of the screens.
	 *
	 * Built on the native dialog element, which keeps focus inside it, closes
	 * on Escape and returns focus afterwards. Where it is missing, the browser's
	 * own confirm box is used.
	 *
	 * @param {Object} options              Dialog text.
	 * @param {string} options.title        Heading.
	 * @param {string} options.message      Explanation.
	 * @param {string} options.confirmLabel Confirm button label.
	 * @param {string} options.cancelLabel  Cancel button label.
	 * @return {Promise<boolean>} Whether the action was confirmed.
	 */
	function confirmDialog( options ) {
		var dialog = document.createElement( 'dialog' );
		var heading = document.createElement( 'h2' );
		var text = document.createElement( 'p' );
		var actions = document.createElement( 'div' );
		var cancel = document.createElement( 'button' );
		var confirm = document.createElement( 'button' );
		var uid = 'shapetranslate-confirm-' + Date.now();

		if ( 'function' !== typeof dialog.showModal ) {
			return Promise.resolve( window.confirm( options.message ) );
		}

		dialog.className = 'shapetranslate-confirm-dialog';
		dialog.setAttribute( 'aria-labelledby', uid + '-title' );
		dialog.setAttribute( 'aria-describedby', uid + '-text' );

		heading.id = uid + '-title';
		heading.className = 'shapetranslate-confirm-dialog__title';
		heading.textContent = options.title || '';

		text.id = uid + '-text';
		text.className = 'shapetranslate-confirm-dialog__text';
		text.textContent = options.message || '';

		actions.className = 'shapetranslate-confirm-dialog__actions';

		cancel.type = 'button';
		cancel.className = 'button';
		cancel.textContent = options.cancelLabel || 'Cancel';

		confirm.type = 'button';
		confirm.className = 'button button-primary shapetranslate-confirm-dialog__danger';
		confirm.textContent = options.confirmLabel || 'OK';

		actions.appendChild( cancel );
		actions.appendChild( confirm );

		// The padding lives on an inner box, so only the backdrop is the dialog itself.
		var inner = document.createElement( 'div' );

		inner.className = 'shapetranslate-confirm-dialog__inner';

		if ( options.title ) {
			inner.appendChild( heading );
		}

		inner.appendChild( text );
		inner.appendChild( actions );
		dialog.appendChild( inner );
		document.body.appendChild( dialog );

		return new Promise( function ( resolve ) {
			dialog.addEventListener( 'close', function () {
				resolve( 'confirm' === dialog.returnValue );
				dialog.remove();
			} );

			cancel.addEventListener( 'click', function () {
				dialog.close( 'cancel' );
			} );

			confirm.addEventListener( 'click', function () {
				dialog.close( 'confirm' );
			} );

			// A click on the dimmed backdrop counts as Cancel.
			dialog.addEventListener( 'click', function ( event ) {
				if ( event.target === dialog ) {
					dialog.close( 'cancel' );
				}
			} );

			dialog.showModal();

			// Cancel is the safe default for Enter.
			cancel.focus();
		} );
	}

	function onConfirmClick( event ) {
		var target = event.target.closest( '[data-shapetranslate-confirm]' );

		if ( target && ! window.confirm( target.dataset.shapetranslateConfirm ) ) {
			event.preventDefault();
		}
	}

	/**
	 * Closes every enhanced select the click landed outside of.
	 *
	 * @param {MouseEvent} event Click event.
	 * @return {void}
	 */
	function onDocumentClick( event ) {
		flagSelects.forEach( function ( instance ) {
			if ( ! instance.contains( event.target ) ) {
				instance.close( false );
			}
		} );
	}

	/**
	 * Enhances every flag select on the screen.
	 *
	 * @return {void}
	 */
	function initFlagSelects() {
		Array.prototype.forEach.call(
			document.querySelectorAll( '[data-shapetranslate-flag-select]' ),
			function ( wrapper ) {
				var select = wrapper.querySelector( 'select' );
				var instance;

				if ( ! select || ! select.options.length || wrapper.classList.contains( 'is-enhanced' ) ) {
					return;
				}

				instance = new FlagSelect( wrapper, select );
				instance.mount();
				wrapper.shapetranslateFlagSelect = instance;
				flagSelects.push( instance );
			}
		);
	}

	/**
	 * Lets the language list be reordered by dragging, without reloading.
	 *
	 * A row is dragged by its handle, or with a mouse anywhere on the row, and
	 * moves live; letting go saves the whole order in one request. With the
	 * handle focused, the up and down arrow keys move the row too. If saving
	 * fails the rows go back to the last order that was saved. Without
	 * scripting the handles stay hidden and the arrow buttons work as before.
	 *
	 * @return void
	 */
	function initSortableLanguages() {
		var tbody = document.querySelector( '[data-shapetranslate-sortable-languages]' );
		var table = tbody ? tbody.closest( 'table' ) : null;
		var status;
		var saved;
		var dragging = null;
		var keyTimer = 0;
		var EDGE = 48;
		var THRESHOLD = 4;

		if ( ! tbody || ! table || ! window.fetch || ! window.ajaxurl || 2 > rows().length ) {
			return;
		}

		function rows() {
			return Array.prototype.filter.call( tbody.children, function ( row ) {
				return !! row.dataset.languageId;
			} );
		}

		function order() {
			return rows().map( function ( row ) {
				return row.dataset.languageId;
			} );
		}

		function announce( text, isError ) {
			status.textContent = text;
			status.classList.toggle( 'is-error', !! isError );
		}

		function restore( ids ) {
			ids.forEach( function ( id ) {
				var row = tbody.querySelector( 'tr[data-language-id="' + id + '"]' );

				if ( row ) {
					tbody.appendChild( row );
				}
			} );

			refreshArrows();
		}

		// The first row cannot move up and the last cannot move down.
		function refreshArrows() {
			var list = rows();

			list.forEach( function ( row, index ) {
				var up = row.querySelector( '.shapetranslate-order-buttons input[name="direction"][value="up"]' );
				var down = row.querySelector( '.shapetranslate-order-buttons input[name="direction"][value="down"]' );

				if ( up && up.form ) {
					up.form.querySelector( 'button' ).disabled = 0 === index;
				}

				if ( down && down.form ) {
					down.form.querySelector( 'button' ).disabled = index === list.length - 1;
				}
			} );
		}

		function save() {
			var ids = order();
			var body;

			refreshArrows();

			if ( ids.join( '\n' ) === saved.join( '\n' ) ) {
				return;
			}

			body = new window.FormData();
			body.append( 'action', 'shapetranslate_reorder_languages' );
			body.append( '_ajax_nonce', tbody.dataset.nonce || '' );
			ids.forEach( function ( id ) {
				body.append( 'order[]', id );
			} );

			table.classList.add( 'is-saving' );
			announce( tbody.dataset.savingText || '', false );

			window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					if ( ! result || ! result.success ) {
						throw new Error( result && result.data && result.data.message ? result.data.message : '' );
					}

					saved = ids;
					announce( tbody.dataset.savedText || '', false );
				} )
				.catch( function ( error ) {
					restore( saved );
					announce( ( error && error.message ) || tbody.dataset.errorText || '', true );
				} )
				.then( function () {
					table.classList.remove( 'is-saving' );
				} );
		}

		function onPointerMove( event ) {
			var row;
			var sibling;
			var rect;

			if ( ! dragging || event.pointerId !== dragging.pointer ) {
				return;
			}

			event.preventDefault();
			row = dragging.row;

			// A press on the row itself becomes a drag only once it moves.
			if ( ! dragging.started ) {
				if ( Math.abs( event.clientX - dragging.x ) < THRESHOLD && Math.abs( event.clientY - dragging.y ) < THRESHOLD ) {
					return;
				}

				begin();
			}

			/*
			 * Move past every neighbour whose middle the pointer has crossed.
			 * The neighbours are what moves, never the dragged row: taking the
			 * row out of the document, even to put it straight back, releases
			 * the pointer it holds, and the drop would never arrive.
			 */
			sibling = row.previousElementSibling;

			while ( sibling && sibling.dataset.languageId ) {
				rect = sibling.getBoundingClientRect();

				if ( event.clientY >= rect.top + rect.height / 2 ) {
					break;
				}

				tbody.insertBefore( sibling, row.nextElementSibling );
				sibling = row.previousElementSibling;
			}

			sibling = row.nextElementSibling;

			while ( sibling && sibling.dataset.languageId ) {
				rect = sibling.getBoundingClientRect();

				if ( event.clientY <= rect.top + rect.height / 2 ) {
					break;
				}

				tbody.insertBefore( sibling, row );
				sibling = row.nextElementSibling;
			}

			// A long list keeps scrolling while the row is held near an edge.
			if ( event.clientY < EDGE ) {
				window.scrollBy( 0, -12 );
			} else if ( event.clientY > window.innerHeight - EDGE ) {
				window.scrollBy( 0, 12 );
			}
		}

		function onPointerEnd( event ) {
			var started;

			if ( ! dragging || event.pointerId !== dragging.pointer ) {
				return;
			}

			started = dragging.started;
			dragging.row.classList.remove( 'is-dragging' );
			document.body.classList.remove( 'shapetranslate-is-dragging' );
			document.removeEventListener( 'pointermove', onPointerMove );
			document.removeEventListener( 'pointerup', onPointerEnd );
			document.removeEventListener( 'pointercancel', onPointerEnd );
			dragging = null;

			if ( started ) {
				save();
			}
		}

		function begin() {
			var target = dragging.capture;

			dragging.started = true;

			if ( target.setPointerCapture ) {
				try {
					target.setPointerCapture( dragging.pointer );
				} catch ( error ) {
					// The pointer is already gone; the drop handler tidies up.
				}
			}

			dragging.row.classList.add( 'is-dragging' );
			document.body.classList.add( 'shapetranslate-is-dragging' );
		}

		status = document.createElement( 'p' );
		status.className = 'shapetranslate-sort-status';
		status.setAttribute( 'role', 'status' );
		status.setAttribute( 'aria-live', 'polite' );
		table.parentNode.insertBefore( status, table.nextSibling );

		saved = order();
		table.classList.add( 'is-sortable' );

		rows().forEach( function ( row ) {
			var handle = row.querySelector( '.shapetranslate-drag-handle' );

			if ( ! handle ) {
				return;
			}

			handle.hidden = false;
			row.classList.add( 'is-draggable' );

			/*
			 * The arrow buttons move the row in place and save it the same way a
			 * drag does, instead of reloading the page.
			 */
			row.querySelectorAll( '.shapetranslate-order-buttons form' ).forEach( function ( form ) {
				form.addEventListener( 'submit', function ( event ) {
					var direction = form.querySelector( 'input[name="direction"]' );
					var up = direction && 'up' === direction.value;
					var target = up ? row.previousElementSibling : row.nextElementSibling;
					var button = form.querySelector( 'button' );

					event.preventDefault();

					if ( dragging || table.classList.contains( 'is-saving' ) || ! target || ! target.dataset.languageId ) {
						return;
					}

					tbody.insertBefore( row, up ? target : target.nextElementSibling );
					save();

					// Keep focus on an arrow so repeated clicks or Enter keep moving the row.
					if ( button && ! button.disabled ) {
						button.focus();
					} else {
						handle.focus();
					}
				} );
			} );

			/*
			 * The whole row can be grabbed, not only the handle. Links, buttons
			 * and fields in the row keep working, and a press on the row only
			 * turns into a drag once the pointer moves a few pixels. On touch
			 * the row still scrolls the page; the handle is what drags there.
			 */
			row.addEventListener( 'pointerdown', function ( event ) {
				var onHandle = !! event.target.closest( '.shapetranslate-drag-handle' );

				if ( dragging || 0 !== event.button || table.classList.contains( 'is-saving' ) ) {
					return;
				}

				if ( ! onHandle && ( 'touch' === event.pointerType || event.target.closest( 'a, button, input, select, textarea, label, .row-actions' ) ) ) {
					return;
				}

				event.preventDefault();

				if ( onHandle ) {
					handle.focus();
				}

				dragging = {
					row: row,
					pointer: event.pointerId,
					capture: onHandle ? handle : row,
					x: event.clientX,
					y: event.clientY,
					started: false,
				};

				if ( onHandle ) {
					begin();
				}

				// On the document, so the drop is seen wherever the pointer is let go.
				document.addEventListener( 'pointermove', onPointerMove );
				document.addEventListener( 'pointerup', onPointerEnd );
				document.addEventListener( 'pointercancel', onPointerEnd );
			} );

			handle.addEventListener( 'keydown', function ( event ) {
				var target;

				if ( 'ArrowUp' !== event.key && 'ArrowDown' !== event.key ) {
					return;
				}

				event.preventDefault();
				target = 'ArrowUp' === event.key ? row.previousElementSibling : row.nextElementSibling;

				if ( ! target || ! target.dataset.languageId ) {
					return;
				}

				tbody.insertBefore( row, 'ArrowUp' === event.key ? target : target.nextElementSibling );
				refreshArrows();
				handle.focus();

				// Several key presses in a row are saved once, after the last.
				window.clearTimeout( keyTimer );
				keyTimer = window.setTimeout( save, 500 );
			} );
		} );
	}

	/**
	 * Adds a language in the setup wizard without reloading the page.
	 *
	 * The new row comes back from the server rendered exactly as the page renders
	 * its rows, and the language leaves the list it was picked from. A failure is
	 * reported beside the button. Without scripting the button submits the form
	 * as before.
	 *
	 * @return {void}
	 */
	function initWizardAddLanguage() {
		var box = document.querySelector( '[data-shapetranslate-wizard-add]' );
		var form = box ? box.closest( 'form' ) : null;
		var button = box ? box.querySelector( 'button[name="wizard_action"][value="add"]' ) : null;
		var select = box ? box.querySelector( 'select[name="add_locale"]' ) : null;
		var table = form ? form.querySelector( '.shapetranslate-wizard-languages tbody' ) : null;
		var nonce = form ? form.querySelector( 'input[name="_wpnonce"]' ) : null;
		var message;

		if ( ! box || ! form || ! button || ! select || ! table || ! nonce || ! window.fetch || ! window.ajaxurl ) {
			return;
		}

		message = document.createElement( 'p' );
		message.className = 'shapetranslate-wizard-add__message';
		message.setAttribute( 'role', 'alert' );
		message.hidden = true;
		box.appendChild( message );

		function showMessage( text ) {
			message.textContent = text;
			message.hidden = '' === text;
		}

		/*
		 * Requests run one after another: each one rewrites the stored language
		 * list, so two at once could drop one of the additions.
		 */
		var queue = Promise.resolve();
		var pending = 0;

		function refreshSelect() {
			var wrapper = select.closest( '[data-shapetranslate-flag-select]' );

			if ( wrapper && wrapper.shapetranslateFlagSelect ) {
				wrapper.shapetranslateFlagSelect.refreshOptions();
			}
		}

		/**
		 * Draws the row the server is about to confirm, from the catalog entry.
		 *
		 * @param {HTMLOptionElement} option Picked catalog option.
		 * @return {HTMLTableRowElement} Row.
		 */
		function draftRow( option ) {
			var row = document.createElement( 'tr' );
			var cells = [ 0, 1, 2, 3, 4 ].map( function () {
				return row.appendChild( document.createElement( 'td' ) );
			} );
			var name = document.createElement( 'span' );
			var flag;
			var code;
			var radio = document.createElement( 'input' );
			var spinner = document.createElement( 'span' );

			row.className = 'is-pending';
			name.className = 'shapetranslate-language-code';

			if ( option.dataset.flag ) {
				flag = document.createElement( 'img' );
				flag.className = 'shapetranslate-flag';
				flag.src = option.dataset.flag;
				flag.alt = '';
				name.appendChild( flag );
				name.appendChild( document.createTextNode( ' ' ) );
			}

			name.appendChild( document.createTextNode( option.dataset.nativeName || option.textContent ) );
			cells[ 0 ].appendChild( name );

			code = document.createElement( 'code' );
			code.textContent = option.value;
			cells[ 1 ].appendChild( code );

			code = document.createElement( 'code' );
			code.textContent = option.dataset.urlSlug || '';
			cells[ 2 ].appendChild( code );

			radio.type = 'radio';
			radio.disabled = true;
			cells[ 3 ].appendChild( radio );

			spinner.className = 'spinner is-active';
			cells[ 4 ].appendChild( spinner );

			return row;
		}

		function send( locale ) {
			var body = new window.FormData();

			body.append( 'action', 'shapetranslate_setup_add_language' );
			body.append( '_wpnonce', nonce.value );
			body.append( 'add_locale', locale );

			return window.fetch( window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					if ( ! result || ! result.success || ! result.data || ! result.data.row ) {
						throw new Error( result && result.data && result.data.message ? result.data.message : '' );
					}

					return result.data.row;
				} );
		}

		button.addEventListener( 'click', function ( event ) {
			var locale = select.value;
			var option = select.options[ select.selectedIndex ];
			var index = select.selectedIndex;
			var row;

			event.preventDefault();

			if ( '' === locale || ! option ) {
				showMessage( box.dataset.chooseText || '' );

				return;
			}

			showMessage( '' );

			// The row appears and the language leaves the list straight away.
			row = draftRow( option );
			table.appendChild( row );
			option.remove();
			select.value = '';
			refreshSelect();

			pending++;
			form.classList.add( 'is-adding' );

			queue = queue
				.then( function () {
					return send( locale );
				} )
				.then( function ( html ) {
					var holder = document.createElement( 'tbody' );

					holder.innerHTML = html.trim();

					while ( holder.firstElementChild ) {
						table.insertBefore( holder.firstElementChild, row );
					}

					row.remove();
				} )
				.catch( function ( error ) {
					// Put things back as they were and say why.
					row.remove();
					select.add( option, select.options[ index ] || null );
					refreshSelect();
					showMessage( ( error && error.message ) || box.dataset.errorText || '' );
				} )
				.then( function () {
					pending--;

					if ( 0 === pending ) {
						form.classList.remove( 'is-adding' );
					}
				} );
		} );

		/**
		 * Puts a removed language back into the add list, where the server
		 * lists it, using the option from the page the removal answered with.
		 *
		 * @param {Document} doc    Page returned after the removal.
		 * @param {string}   locale Removed locale.
		 * @return {void}
		 */
		function restoreOption( doc, locale ) {
			var fresh = doc.getElementById( select.id );
			var options = fresh ? Array.prototype.slice.call( fresh.options ) : [];
			var position = options.findIndex( function ( candidate ) {
				return candidate.value === locale;
			} );
			var before = null;
			var i;

			if ( -1 === position || select.querySelector( 'option[value="' + window.CSS.escape( locale ) + '"]' ) ) {
				return;
			}

			// Before the next option that is still in this list.
			for ( i = position + 1; i < options.length && ! before; i++ ) {
				before = select.querySelector( 'option[value="' + window.CSS.escape( options[ i ].value ) + '"]' );
			}

			select.insertBefore( document.importNode( options[ position ], true ), before );
			refreshSelect();
		}

		/*
		 * Removing hides the row at once and deletes in the background, in the
		 * same queue as adding. If the delete fails the row comes back.
		 */
		table.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '.shapetranslate-wizard-remove' );
			var row = link ? link.closest( 'tr' ) : null;
			var code = row ? row.querySelector( 'td:nth-child(2) code' ) : null;
			var locale = code ? code.textContent.trim() : '';

			if ( ! link || ! row || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey ) {
				return;
			}

			// The confirmation is asked here, so the page-wide handler is skipped.
			event.preventDefault();
			event.stopPropagation();

			confirmDialog( {
				title: box.dataset.removeTitle,
				message: link.dataset.shapetranslateConfirm,
				confirmLabel: box.dataset.removeConfirm,
				cancelLabel: box.dataset.removeCancel
			} ).then( function ( confirmed ) {
				if ( confirmed && row.isConnected ) {
					removeRow( row, link, locale );
				}
			} );
		} );

		/**
		 * Hides a confirmed row at once and deletes the language behind it.
		 *
		 * @param {HTMLTableRowElement} row    Language row.
		 * @param {HTMLAnchorElement}   link   Its Remove link.
		 * @param {string}              locale Its locale.
		 * @return {void}
		 */
		function removeRow( row, link, locale ) {
			var next;

			showMessage( '' );
			next = row.nextElementSibling;
			row.remove();

			pending++;
			form.classList.add( 'is-adding' );

			queue = queue
				.then( function () {
					return window.fetch( link.href, { credentials: 'same-origin' } );
				} )
				.then( function ( response ) {
					return response.text().then( function ( html ) {
						var doc = new window.DOMParser().parseFromString( html, 'text/html' );
						var notice;

						if ( ! response.ok || /[?&]shapetranslate_notice=setup_error/.test( response.url ) ) {
							notice = doc.querySelector( '.shapetranslate-setup-wizard .notice-error p' );
							throw new Error( notice ? notice.textContent.trim() : '' );
						}

						restoreOption( doc, locale );
					} );
				} )
				.catch( function ( error ) {
					table.insertBefore( row, next && next.parentNode === table ? next : null );
					showMessage( ( error && error.message ) || box.dataset.removeErrorText || '' );
				} )
				.then( function () {
					pending--;

					if ( 0 === pending ) {
						form.classList.remove( 'is-adding' );
					}
				} );
		}

		/*
		 * Moving on while a language is still being saved waits for it, so the
		 * next step never misses a language that is already on screen.
		 */
		form.addEventListener( 'submit', function ( event ) {
			var submitter = event.submitter;

			if ( 0 === pending ) {
				return;
			}

			event.preventDefault();
			event.stopImmediatePropagation();

			queue.then( function () {
				if ( ! form.isConnected ) {
					return;
				}

				if ( form.requestSubmit ) {
					form.requestSubmit( submitter && submitter.form === form ? submitter : undefined );
				} else {
					HTMLFormElement.prototype.submit.call( form );
				}
			} );
		}, true );
	}

	/**
	 * Shows only the wizard fields the selected URL format uses.
	 *
	 * The wizard shows a domain field per language, but only the separate-domain
	 * format uses one. Without scripting every field stays visible and still saves.
	 *
	 * @return {void}
	 */
	function initUrlModes() {
		var urlModes = document.querySelector( '[data-shapetranslate-url-mode]' );
		var panels;

		/**
		 * Matches the visible panel to the selected format.
		 *
		 * @return {void}
		 */
		function syncModePanels() {
			var checked = urlModes.querySelector( 'input[type="radio"]:checked' );
			var mode = checked ? checked.value : '';

			Array.prototype.forEach.call( panels, function ( panel ) {
				panel.hidden = panel.dataset.shapetranslateModePanel !== mode;
			} );
		}

		if ( ! urlModes ) {
			return;
		}

		panels = document.querySelectorAll( '[data-shapetranslate-mode-panel]' );

		urlModes.addEventListener( 'change', syncModePanels );
		syncModePanels();
	}

	/**
	 * Keeps the printed shortcode in step with the switcher controls.
	 *
	 * Settings > Switcher prints the shortcode that reproduces whatever the
	 * controls are set to. Rebuilding it as the controls move is what shows a
	 * reader that the screen and the shortcode are the same set of options under
	 * two spellings.
	 *
	 * @return {void}
	 */
	function initSwitcherUsage() {
		var usage = document.querySelector( '[data-shapetranslate-switcher-usage]' );
		var options;
		var shortcodeOutput;
		var copyTimer = 0;

		/**
		 * Reads one control as the value the shortcode would carry.
		 *
		 * @param {HTMLElement} field Select or checkbox.
		 * @return {string} Option value.
		 */
		function readValue( field ) {
			if ( 'checkbox' === field.type ) {
				return field.checked ? 'true' : 'false';
			}

			return field.value;
		}

		/**
		 * Prints the shortcode the controls currently describe.
		 *
		 * @return {void}
		 */
		function render() {
			var shortcode = '[shapetranslate_switcher';

			if ( ! shortcodeOutput ) {
				return;
			}

			options.forEach( function ( option ) {
				shortcode += ' ' + option[ 0 ] + '="' + readValue( option[ 1 ] ) + '"';
			} );

			shortcodeOutput.textContent = shortcode + ']';
		}

		/**
		 * Copies the snippet a copy button names, and reports that it did.
		 *
		 * @param {MouseEvent} event Click event.
		 * @return {void}
		 */
		function onCopyClick( event ) {
			var button = event.target.closest( '[data-shapetranslate-copy]' );
			var target;

			if ( ! button ) {
				return;
			}

			target = usage.querySelector(
				'[data-shapetranslate-usage="' + button.dataset.shapetranslateCopy + '"]'
			);

			if ( ! target ) {
				return;
			}

			navigator.clipboard.writeText( target.textContent ).then( function () {
				var original = button.dataset.label || button.textContent;

				button.dataset.label = original;
				button.textContent = button.dataset.copied || original;

				window.clearTimeout( copyTimer );
				copyTimer = window.setTimeout( function () {
					button.textContent = original;
				}, COPIED_TIMEOUT );
			} );
		}

		if ( ! usage ) {
			return;
		}

		// The order the options read in, fixed here rather than left to whichever
		// order the fields happen to be found in.
		options = [
			[ 'display', document.getElementById( 'shapetranslate-switcher-display' ) ],
			[ 'layout', document.getElementById( 'shapetranslate-switcher-layout' ) ],
			[ 'unavailable_behavior', document.getElementById( 'shapetranslate-unavailable-behavior' ) ],
			[ 'show_flags', document.querySelector( 'input[name="switcher[show_flags]"]' ) ],
			[ 'hide_current', document.querySelector( 'input[name="switcher[hide_current]"]' ) ],
			[ 'hide_missing', document.querySelector( 'input[name="switcher[hide_missing]"]' ) ],
			[ 'show_disabled', document.querySelector( 'input[name="switcher[show_disabled]"]' ) ]
		].filter( function ( option ) {
			return !! option[ 1 ];
		} );

		shortcodeOutput = usage.querySelector( '[data-shapetranslate-usage="shortcode"]' );

		options.forEach( function ( option ) {
			option[ 1 ].addEventListener( 'change', render );
		} );

		// Clipboard access needs a secure context. Where there is none the snippet
		// is still there to select by hand, so the button goes rather than sitting
		// on the screen doing nothing.
		if ( navigator.clipboard ) {
			usage.addEventListener( 'click', onCopyClick );
		} else {
			Array.prototype.forEach.call(
				usage.querySelectorAll( '[data-shapetranslate-copy]' ),
				function ( button ) {
					button.hidden = true;
				}
			);
		}

		render();
	}

	/**
	 * Fills the language form from the catalog entry that was picked.
	 *
	 * @return {void}
	 */
	function initLanguagePreset() {
		var preset = document.getElementById( 'shapetranslate-language-preset' );
		var fields;
		var missingField;

		/**
		 * Copies the selected catalog entry into the form.
		 *
		 * @return {void}
		 */
		function applyPreset() {
			var option = preset.options[ preset.selectedIndex ];

			if ( ! option || ! option.value ) {
				return;
			}

			fields.name.value = option.dataset.name || '';
			fields.nativeName.value = option.dataset.nativeName || '';
			fields.locale.value = option.value;
			fields.languageCode.value = option.dataset.languageCode || '';
			fields.urlSlug.value = option.dataset.urlSlug || '';
			fields.isRtl.checked = '1' === option.dataset.isRtl;
		}

		if ( ! preset ) {
			return;
		}

		fields = {
			name: document.getElementById( 'shapetranslate-name' ),
			nativeName: document.getElementById( 'shapetranslate-native_name' ),
			locale: document.getElementById( 'shapetranslate-locale' ),
			languageCode: document.getElementById( 'shapetranslate-language_code' ),
			urlSlug: document.getElementById( 'shapetranslate-url_slug' ),
			isRtl: document.getElementById( 'shapetranslate-is-rtl' )
		};

		missingField = Object.keys( fields ).some( function ( key ) {
			return ! fields[ key ];
		} );

		if ( missingField ) {
			return;
		}

		preset.addEventListener( 'change', applyPreset );

		if ( preset.value && ! fields.name.value ) {
			applyPreset();
		}
	}

	/**
	 * Moves between the screens of one admin page without reloading it.
	 *
	 * Links and the page's own form load the next screen in the background and
	 * swap only the page's wrapper in place, and the address bar follows so the
	 * browser's back and forward buttons keep working. The server renders every
	 * screen exactly as before, so a failed request falls back to a normal page
	 * load, and without scripting nothing changes at all.
	 *
	 * @param {Object}   config              Page description.
	 * @param {string}   config.wrap         Selector of the wrapper that is swapped.
	 * @param {string}   config.page         The admin page slug.
	 * @param {string}   config.param        Query argument the in-page links carry; empty for any link to the page.
	 * @param {string|string[]} config.formAction Admin-post action(s) of the forms sent in place.
	 * @param {string}   config.dirtyFields  Selector of the fields whose edits are guarded; empty for all.
	 * @param {boolean}  config.getForms     Whether the page's GET forms (filters, search) load in place.
	 * @param {string}   config.focus        Selector focused after a swap.
	 * @param {boolean}  config.prefetch     Whether to load the other screens ahead.
	 * @param {boolean}  config.guardChanges Whether unsaved edits are confirmed away.
	 * @return {void}
	 */
	function initPageSwap( config ) {
		var busy = false;
		var dirty = false;
		var cache = {};
		var stateKey = 'shapetranslatePage:' + config.page;

		if ( ! document.querySelector( config.wrap ) || ! window.fetch || ! window.DOMParser || ! window.history.pushState ) {
			return;
		}

		function parse( url ) {
			try {
				return new URL( url, window.location.href );
			} catch ( error ) {
				return null;
			}
		}

		function isPageUrl( url ) {
			var parsed = parse( url );

			return !! parsed &&
				parsed.origin === window.location.origin &&
				/\/admin\.php$/.test( parsed.pathname ) &&
				config.page === parsed.searchParams.get( 'page' );
		}

		function wrapper() {
			return document.querySelector( config.wrap );
		}

		function setState( url, push ) {
			var state = {};

			state[ stateKey ] = true;
			window.history[ push ? 'pushState' : 'replaceState' ]( state, '', url );
		}

		/**
		 * Puts the wrapper from a fetched page in place of the current one.
		 *
		 * @param {string}  html Full page HTML.
		 * @param {string}  url  Address the page came from.
		 * @param {boolean} push Whether to add a history entry.
		 * @return {boolean} Whether the swap happened.
		 */
		function swap( html, url, push ) {
			var doc = new window.DOMParser().parseFromString( html, 'text/html' );
			var next = doc.querySelector( config.wrap );
			var current = wrapper();
			var target;

			if ( ! next || ! current ) {
				return false;
			}

			current.parentNode.replaceChild( document.importNode( next, true ), current );

			if ( doc.title ) {
				document.title = doc.title;
			}

			setState( url, push );
			dirty = false;

			// The new screen's controls need their behaviour again.
			flagSelects.length = 0;
			initFlagSelects();
			initWizardAddLanguage();
			initUrlModes();
			initSwitcherUsage();
			initLanguagePreset();

			// WordPress adds the close button to dismissible notices on this event.
			if ( window.jQuery ) {
				window.jQuery( document ).trigger( 'wp-updates-notice-added' );
			}

			target = config.focus ? document.querySelector( config.focus ) : null;

			if ( target ) {
				if ( ! target.matches( 'a, button, input, select, textarea' ) ) {
					target.setAttribute( 'tabindex', '-1' );
				}

				target.focus( { preventScroll: true } );
			}

			window.scrollTo( 0, 0 );

			return true;
		}

		/**
		 * Fetches one screen, keeping read-only loads for an instant revisit.
		 *
		 * @param {string} url     Address to load, or post to.
		 * @param {Object} options Fetch options.
		 * @return {Promise<Object>} Page HTML and the address it ended on.
		 */
		function fetchPage( url, options ) {
			// Only pages loaded ahead are kept; the others always ask afresh.
			var isGet = config.prefetch && ( ! options.method || 'GET' === options.method );
			var request;

			if ( isGet && cache[ url ] ) {
				return cache[ url ];
			}

			request = window.fetch( url, Object.assign( { credentials: 'same-origin' }, options ) )
				.then( function ( response ) {
					return response.text().then( function ( html ) {
						return { ok: response.ok, url: response.url, html: html };
					} );
				} );

			if ( isGet ) {
				cache[ url ] = request;

				// A failed load is not kept, so the next try asks again.
				request.then( function ( page ) {
					if ( ! page.ok || ! isPageUrl( page.url ) ) {
						delete cache[ url ];
					}
				}, function () {
					delete cache[ url ];
				} );
			}

			return request;
		}

		/**
		 * Loads one screen and swaps it in.
		 *
		 * @param {string}   url      Address to load, or post to.
		 * @param {Object}   options  Fetch options.
		 * @param {boolean}  push     Whether to add a history entry.
		 * @param {Function} fallback Run when the screen cannot be swapped in.
		 * @return {void}
		 */
		function load( url, options, push, fallback ) {
			var wrap = wrapper();
			var isPost = 'POST' === options.method;

			busy = true;

			// A screen already loaded swaps in without a loading state at all.
			if ( ! cache[ url ] || isPost ) {
				wrap.classList.add( 'is-loading' );
				wrap.setAttribute( 'aria-busy', 'true' );
			}

			fetchPage( url, options )
				.then( function ( page ) {
					// Leaving the page, such as finishing the wizard, is a normal load.
					if ( ! isPageUrl( page.url ) ) {
						window.location.href = page.url;

						return;
					}

					if ( ! page.ok || ! swap( page.html, page.url, push ) ) {
						throw new Error( 'swap' );
					}

					// Saving changes what the other screens show.
					if ( isPost ) {
						cache = {};
						prefetchAll();
					}
				} )
				.catch( fallback )
				.then( function () {
					var current = wrapper();

					busy = false;

					if ( current ) {
						current.classList.remove( 'is-loading' );
						current.removeAttribute( 'aria-busy' );
					}
				} );
		}

		function linkFor( event ) {
			var link = event.target.closest( config.wrap + ' a[href]' );
			var parsed = link ? parse( link.href ) : null;

			if ( ! link || event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target ) {
				return null;
			}

			return parsed && isPageUrl( link.href ) && ( ! config.param || parsed.searchParams.get( config.param ) ) ? link : null;
		}

		/**
		 * Loads the other screens one at a time once the page is idle.
		 *
		 * @return {void}
		 */
		function prefetchAll() {
			var urls;

			if ( ! config.prefetch ) {
				return;
			}

			urls = Array.prototype.map.call(
				document.querySelectorAll( config.wrap + ' a[href]' ),
				function ( link ) {
					return link.href;
				}
			).filter( function ( url, index, list ) {
				var parsed = parse( url );

				// The screen on show is included: coming back to it is instant too.
				return list.indexOf( url ) === index &&
					isPageUrl( url ) &&
					( ! config.param || parsed.searchParams.get( config.param ) );
			} );

			( window.requestIdleCallback || window.setTimeout )( function () {
				urls.reduce( function ( chain, url ) {
					return chain.then( function () {
						return fetchPage( url, {} ).catch( function () {} );
					} );
				}, Promise.resolve() );
			} );
		}

		function go( link ) {
			var tab = link.closest( '.nav-tab-wrapper' ) ? link : null;

			// The tab lights up at once, before its screen arrives.
			if ( tab ) {
				Array.prototype.forEach.call( tab.parentNode.querySelectorAll( '.nav-tab' ), function ( item ) {
					item.classList.toggle( 'nav-tab-active', item === tab );
				} );
			}

			load( link.href, {}, true, function () {
				window.location.href = link.href;
			} );
		}

		document.addEventListener( 'click', function ( event ) {
			var link = linkFor( event );
			var wrap = wrapper();

			if ( ! link ) {
				return;
			}

			event.preventDefault();

			if ( busy || link.href === window.location.href ) {
				return;
			}

			if ( ! config.guardChanges || ! dirty ) {
				go( link );

				return;
			}

			confirmDialog( {
				title: wrap.dataset.unsavedTitle,
				message: wrap.dataset.unsavedText,
				confirmLabel: wrap.dataset.unsavedLeave,
				cancelLabel: wrap.dataset.unsavedStay
			} ).then( function ( leave ) {
				if ( leave ) {
					go( link );
				}
			} );
		} );

		// Hovering or focusing a link starts loading its screen early.
		[ 'mouseover', 'focusin' ].forEach( function ( type ) {
			document.addEventListener( type, function ( event ) {
				var link = event.target.closest ? event.target.closest( config.wrap + ' a[href]' ) : null;
				var parsed = link ? parse( link.href ) : null;

				if ( config.prefetch && link && isPageUrl( link.href ) && ( ! config.param || parsed.searchParams.get( config.param ) ) && link.href !== window.location.href ) {
					fetchPage( link.href, {} ).catch( function () {} );
				}
			} );
		} );

		function isPageForm( form ) {
			var action = form.querySelector( 'input[name="action"]' );
			var actions = [].concat( config.formAction || [] );

			return !! form.closest( config.wrap ) && !! action && -1 !== actions.indexOf( action.value );
		}

		[ 'input', 'change' ].forEach( function ( type ) {
			document.addEventListener( type, function ( event ) {
				// Only the fields that hold work count, where the page names them.
				if ( event.target.form && isPageForm( event.target.form ) && ( ! config.dirtyFields || event.target.matches( config.dirtyFields ) ) ) {
					dirty = true;
				}
			} );
		} );

		/*
		 * A GET form inside the page, such as the filters or the search box,
		 * becomes the address it would have opened, loaded in place.
		 */
		document.addEventListener( 'submit', function ( event ) {
			var form = event.target;
			var submitter = event.submitter;
			var url;

			if ( ! config.getForms || event.defaultPrevented || ! form.closest( config.wrap ) || 'get' !== ( form.getAttribute( 'method' ) || 'get' ).toLowerCase() ) {
				return;
			}

			url = new URL( form.getAttribute( 'action' ) || window.location.pathname, window.location.href );
			url.search = '';

			new window.FormData( form ).forEach( function ( value, name ) {
				// The list table's bulk-action nonce has no use in an address.
				if ( '_wpnonce' !== name && '_wp_http_referer' !== name && 'string' === typeof value ) {
					url.searchParams.append( name, value );
				}
			} );

			if ( submitter && submitter.name ) {
				url.searchParams.append( submitter.name, submitter.value );
			}

			if ( ! isPageUrl( url.href ) ) {
				return;
			}

			event.preventDefault();

			if ( ! busy ) {
				load( url.href, {}, true, function () {
					window.location.href = url.href;
				} );
			}
		} );

		document.addEventListener( 'submit', function ( event ) {
			var form = event.target;
			var submitter = event.submitter;
			var body;

			if ( event.defaultPrevented || ! isPageForm( form ) ) {
				return;
			}

			event.preventDefault();

			if ( busy ) {
				return;
			}

			body = new window.FormData( form );

			// The button that was pressed decides what the form does.
			if ( submitter && submitter.name ) {
				body.append( submitter.name, submitter.value );
			}

			/*
			 * The form carries an input named "action", which shadows the form's
			 * own action property, so the address is read from the attribute.
			 */
			load( new URL( form.getAttribute( 'action' ) || '', window.location.href ).href, { method: 'POST', body: body }, true, function () {
				var hidden;

				if ( submitter && submitter.name ) {
					hidden = document.createElement( 'input' );
					hidden.type = 'hidden';
					hidden.name = submitter.name;
					hidden.value = submitter.value;
					form.appendChild( hidden );
				}

				if ( form.isConnected ) {
					HTMLFormElement.prototype.submit.call( form );
				} else {
					window.location.reload();
				}
			} );
		} );

		setState( window.location.href, false );

		window.addEventListener( 'popstate', function ( event ) {
			if ( ! event.state || ! event.state[ stateKey ] || ! isPageUrl( window.location.href ) ) {
				return;
			}

			load( window.location.href, {}, false, function () {
				window.location.reload();
			} );
		} );

		prefetchAll();
	}

	/**
	 * Filters, searches, sorts and pages the translation dashboard in place.
	 *
	 * @return {void}
	 */
	function initDashboardNavigation() {
		initPageSwap( {
			wrap: '.shapetranslate-translation-dashboard',
			page: 'shapetranslate-translations',
			param: '',
			formAction: '',
			getForms: true,
			focus: '',
			prefetch: false,
			guardChanges: false
		} );
	}

	/**
	 * Filters, pages, searches, scans and saves string translations in place.
	 *
	 * Moving away with translations typed but not saved asks first.
	 *
	 * @return {void}
	 */
	function initStringTranslationNavigation() {
		initPageSwap( {
			wrap: '.shapetranslate-string-translation-page',
			page: 'shapetranslate-string-translations',
			param: '',
			formAction: [ 'shapetranslate_save_string_translations', 'shapetranslate_scan_gettext' ],
			dirtyFields: 'textarea, input[name^="translations"]',
			getForms: true,
			focus: '',
			prefetch: false,
			guardChanges: true
		} );
	}

	/**
	 * Creates a translated draft from the dashboard's add button in place.
	 *
	 * The cell turns into a working state the moment it is clicked, the draft
	 * is created in the background, and the cell becomes exactly what the table
	 * shows for a draft. Requests run one after another so two languages of
	 * one post never join its translation group at the same moment. A click
	 * with a modifier key still opens the editor the old way.
	 *
	 * @return {void}
	 */
	function initDashboardCreate() {
		var queue = Promise.resolve();

		if ( ! document.querySelector( '.shapetranslate-translation-dashboard' ) || ! window.fetch || ! window.ajaxurl ) {
			return;
		}

		function showError( wrap, text ) {
			var notice = wrap.querySelector( '.shapetranslate-dashboard-error' );
			var heading = wrap.querySelector( 'h1' );

			if ( ! notice ) {
				notice = document.createElement( 'div' );
				notice.className = 'shapetranslate-dashboard-error notice notice-error inline';
				notice.setAttribute( 'role', 'alert' );
				notice.appendChild( document.createElement( 'p' ) );
				heading.parentNode.insertBefore( notice, heading.nextSibling );
			}

			notice.firstChild.textContent = text;
		}

		document.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( '.shapetranslate-translation-dashboard a.shapetranslate-dashboard-state.is-missing, .shapetranslate-translation-dashboard a.shapetranslate-dashboard-state.is-working' );
			var wrap = link ? link.closest( '.shapetranslate-translation-dashboard' ) : null;
			var cell;
			var params;
			var original;
			var body;

			if ( ! link || event.defaultPrevented || 0 !== event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}

			event.preventDefault();

			if ( link.classList.contains( 'is-working' ) ) {
				return;
			}

			cell = link.parentNode;
			params = new URL( link.href, window.location.href ).searchParams;
			original = cell.innerHTML;

			// The draft shows at once; the server catches up behind it.
			link.classList.remove( 'is-missing' );
			link.classList.add( 'is-draft', 'is-working' );
			link.setAttribute( 'aria-busy', 'true' );
			link.innerHTML = '<span class="dashicons dashicons-edit" aria-hidden="true"></span>';

			body = new window.FormData();
			body.append( 'action', 'shapetranslate_dashboard_create_translation' );
			body.append( '_ajax_nonce', wrap.dataset.createNonce || '' );
			body.append( 'source_post_id', params.get( 'source_post_id' ) || '' );
			body.append( 'language_id', params.get( 'language_id' ) || '' );

			queue = queue.then( function () {
				return window.fetch( window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( response ) {
						return response.json();
					} )
					.then( function ( result ) {
						if ( ! result || ! result.success || ! result.data || 'string' !== typeof result.data.cell ) {
							throw new Error( result && result.data && result.data.message ? result.data.message : '' );
						}

						cell.innerHTML = result.data.cell;
						cell.classList.add( 'is-just-created' );
					} )
					.catch( function ( error ) {
						cell.innerHTML = original;
						showError( wrap, ( error && error.message ) || wrap.dataset.createError || '' );
					} );
			} );
		} );
	}

	/**
	 * Moves through the setup wizard without reloading the page.
	 *
	 * Steps are not loaded ahead: each one shows what the steps before it saved.
	 *
	 * @return {void}
	 */
	function initWizardNavigation() {
		initPageSwap( {
			wrap: '.shapetranslate-setup-wizard',
			page: 'shapetranslate-setup',
			param: 'step',
			formAction: 'shapetranslate_setup_step',
			focus: '.shapetranslate-wizard-content h2',
			prefetch: false,
			guardChanges: false
		} );
	}

	/**
	 * Switches settings tabs and saves them without reloading the page.
	 *
	 * The other tabs are loaded ahead, so a click shows them at once.
	 *
	 * @return {void}
	 */
	function initSettingsNavigation() {
		initPageSwap( {
			wrap: '.shapetranslate-settings',
			page: 'shapetranslate-settings',
			param: 'tab',
			formAction: 'shapetranslate_save_settings',
			focus: '.shapetranslate-settings-tabs .nav-tab-active',
			prefetch: true,
			guardChanges: true
		} );
	}

	document.removeEventListener( 'click', onConfirmClick );
	document.addEventListener( 'click', onConfirmClick );

	document.removeEventListener( 'click', onDocumentClick );
	document.addEventListener( 'click', onDocumentClick );

	initFlagSelects();
	initWizardAddLanguage();
	initSortableLanguages();
	initUrlModes();
	initSwitcherUsage();
	initLanguagePreset();
	initWizardNavigation();
	initSettingsNavigation();
	initDashboardNavigation();
	initDashboardCreate();
	initStringTranslationNavigation();
}() );
