/**
 * First script of the page: reads the choice already made, and holds back what other scripts add.
 */
( ( settings ) => {
	const guard = { choices: {}, services: [], held: new Map(), shown: new WeakSet(), changed: () => {} };
	window.openplugConsentGuard = guard;
	try {
		const found = document.cookie.match( new RegExp( `(?:^|; )${ settings.name }=([^;]+)` ) );
		const saved = found && JSON.parse( decodeURIComponent( found[ 1 ] ) );
		if ( saved && saved.version >= settings.version ) {
			settings.categories.forEach( ( category ) => ( guard.choices[ category ] = saved.choices[ category ] === true ) );
			guard.services = Array.isArray( saved.services ) ? saved.services : [];
		}
	} catch ( error ) {
		// Not readable: as if there were no choice.
	}
	// "names": the services, in the order of what they need. A yes to one of them alone is enough for it.
	guard.allowed = ( needs, names = '' ) => needs.split( ' + ' ).every( ( group, place ) => group.split( ' ' ).some( ( category ) => guard.choices[ category ] ) || guard.services.includes( names.split( ' + ' )[ place ] ) );
	// What Google is told about a purpose.
	guard.says = ( category ) => guard.choices[ category ] || ( settings.google[ category ] || [] ).some( ( name ) => guard.services.includes( name ) );

	// Whether a piece is in an address. Google has one for each country: the same is in includes/services.php.
	const lookIn = ( value ) => {
		const address = String( value ).toLowerCase();
		const plain = address.replace( /(^|[^a-z\d-])google\.(?:(?:com?\.)?[a-z]{2}|cat)(?![a-z\d.-])/g, '$1google.com' );
		return ( piece ) => address.includes( piece ) || plain.includes( piece );
	};
	const find = ( has ) => settings.services.find( ( [ pieces ] ) => pieces.some( has ) );

	// An element without address does nothing. When it gets one, it loads and tells its listeners, as if it had just been added.
	const mark = ( element, value ) => {
		if ( guard.shown.has( element ) || /^\s*(?:data|blob):/i.test( String( value ).slice( 0, 9 ) ) ) {
			return false;
		}
		const has = lookIn( value );
		const service = ! settings.never.some( has ) && find( has );
		// Of pictures, only those that count visits.
		if ( ! service || ( element.tagName === 'IMG' && ! service[ 3 ] ) || guard.allowed( service[ 1 ], service[ 2 ] ) ) {
			return false;
		}
		[ , element.dataset.openplugConsent, element.dataset.openplugService ] = service;
		element.dataset.openplugSrc = value;
		return true;
	};
	const hold = ( element, value ) => {
		if ( ! mark( element, value ) ) {
			guard.held.delete( element );
			delete element.dataset.openplugSrc;
			return false;
		}
		guard.held.set( element, value );
		if ( element.isConnected ) {
			Promise.resolve().then( () => guard.changed() );
		}
		return true;
	};
	const where = ( element ) => ( element.tagName === 'OBJECT' ? 'data' : 'src' );
	guard.load = ( element, value ) => {
		element[ where( element ) ] = value;
		const media = element.tagName === 'SOURCE' && element.closest( 'video, audio' );
		if ( media ) {
			media.load(); // It has looked for an address already, and found none.
		}
	};
	guard.release = () => guard.held.forEach( ( value, element ) => {
		if ( guard.allowed( element.dataset.openplugConsent, element.dataset.openplugService ) ) {
			guard.load( element, value );
		}
	} );

	const { setAttribute } = Element.prototype;
	for ( const { prototype } of [ HTMLScriptElement, HTMLIFrameElement, HTMLImageElement, HTMLEmbedElement, HTMLObjectElement, HTMLMediaElement, HTMLSourceElement ] ) {
		const name = prototype === HTMLObjectElement.prototype ? 'data' : 'src';
		const own = Object.getOwnPropertyDescriptor( prototype, name );
		Object.defineProperty( prototype, name, {
			configurable: true,
			enumerable: true,
			get() {
				return this.dataset.openplugSrc || own.get.call( this );
			},
			set( value ) {
				if ( ! hold( this, value ) ) {
					own.set.call( this, value );
				}
			},
		} );
		prototype.setAttribute = function ( key, value ) {
			if ( String( key ).toLowerCase() !== name || ! hold( this, value ) ) {
				setAttribute.call( this, key, value );
			}
		};
	}

	// What a script writes as HTML: once in the page it is too late, so the HTML is read before. Only the tags that
	// must wait are changed: what is written can be a piece of a page, with tags that another piece closes.
	const html = Object.getOwnPropertyDescriptor( Element.prototype, 'innerHTML' );
	const outer = Object.getOwnPropertyDescriptor( Element.prototype, 'outerHTML' );
	const tags = /<!-{2}[^]*?(?:-{2}>|$)|<(script|style|textarea|title|iframe|embed|object|video|audio|source|img)(?=[\s/>])(?=((?:=\s*(?:"[^"]*"|'[^']*'|[^\s>"'][^\s>]*)?|[^>=])*))\2>/gi;
	const holdTag = ( tag, name ) => {
		if ( ! tag.includes( '&#' ) && ! find( lookIn( tag ) ) ) {
			return ''; // Most are not of a service: reading them as a browser does would take time.
		}
		const template = document.createElement( 'template' );
		html.set.call( template, tag );
		const element = template.content.firstElementChild;
		const address = element && element.getAttribute( where( element ) );
		if ( ! address || ! mark( element, address ) ) {
			return '';
		}
		if ( name === 'script' ) {
			// As those of the page: consent.js runs them, in order.
			const type = element.getAttribute( 'type' );
			if ( type && ! /^(?:module|(?:text|application)\/(?:x-)?(?:java|ecma|live|j)script)/i.test( type ) ) {
				return '';
			}
			if ( type ) {
				element.dataset.openplugType = type;
			}
			element.type = 'text/plain';
			delete element.dataset.openplugSrc;
		} else {
			element.removeAttribute( where( element ) );
			if ( element.hasAttribute( 'srcdoc' ) ) {
				element.dataset.openplugSrcdoc = element.getAttribute( 'srcdoc' );
				element.removeAttribute( 'srcdoc' );
			}
		}
		return outer.get.call( element ).replace( /<\/\w+>$/, '' );
	};
	// "runs": whether the scripts in it run. In most ways to write HTML they do not.
	const clean = ( value, runs ) => {
		const text = String( value );
		if ( ! /<(?:iframe|embed|object|video|audio|source|img|script)/i.test( text ) ) {
			return value;
		}
		const low = text.toLowerCase();
		let result = '';
		let done = 0;
		let match;
		tags.lastIndex = 0;
		while ( ( match = tags.exec( text ) ) ) {
			const end = tags.lastIndex;
			const name = ( match[ 1 ] || '' ).toLowerCase();
			const held = ! name || [ 'style', 'textarea', 'title' ].includes( name ) || ( name === 'script' && ! runs ) ? '' : holdTag( match[ 0 ], name );
			if ( held ) {
				result += text.slice( done, match.index ) + held;
				done = end;
			}
			if ( [ 'script', 'style', 'textarea', 'title', 'iframe' ].includes( name ) ) {
				const close = low.indexOf( `</${ name }`, end ); // What is inside is only text.
				tags.lastIndex = close < 0 ? text.length : close;
			}
		}
		return done ? result + text.slice( done ) : value;
	};
	Object.defineProperty( Element.prototype, 'innerHTML', {
		...html,
		set( value ) {
			html.set.call( this, clean( value ) );
		},
	} );
	Object.defineProperty( Element.prototype, 'outerHTML', {
		...outer,
		set( value ) {
			outer.set.call( this, clean( value ) );
		},
	} );
	const { insertAdjacentHTML } = Element.prototype;
	Element.prototype.insertAdjacentHTML = function ( position, value ) {
		insertAdjacentHTML.call( this, position, clean( value ) );
	};
	const { createContextualFragment } = Range.prototype;
	Range.prototype.createContextualFragment = function ( value ) {
		return createContextualFragment.call( this, clean( value, true ) );
	};
	const { parseFromString } = DOMParser.prototype;
	DOMParser.prototype.parseFromString = function ( value, type ) {
		return parseFromString.call( this, type === 'text/html' ? clean( value ) : value, type );
	};
	for ( const name of [ 'write', 'writeln' ] ) {
		const own = Document.prototype[ name ];
		Document.prototype[ name ] = function ( ...pieces ) {
			const text = pieces.join( '' );
			const held = clean( text, true );
			own.apply( this, held === text ? pieces : [ held ] );
		};
	}

	// Tells when there are new frames to explain.
	const seen = new WeakSet();
	new MutationObserver( () => {
		const added = [ ...document.querySelectorAll( '[data-openplug-src]' ) ].filter( ( frame ) => ! seen.has( frame ) );
		added.forEach( ( frame ) => seen.add( frame ) );
		if ( added.length ) {
			guard.changed();
		}
	} ).observe( document.documentElement, { childList: true, subtree: true } );
} )
