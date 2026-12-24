/**
 * Asks, remembers and applies the choice.
 */
( function () {
	const settings = window.openplugConsent;
	const dialog = document.getElementById( 'openplug-consent' );
	if ( ! settings || ! dialog ) {
		return;
	}
	const NAME = settings.name || 'openplug_consent';
	// Missing in pages kept by a cache since before an update.
	const guard = window.openplugConsentGuard || { choices: {}, shown: new WeakSet(), release: () => {} };
	const reopen = document.querySelector( '.openplug-consent-reopen' );
	const boxes = [ ...dialog.querySelectorAll( 'input[name]' ) ];
	const each = [ ...dialog.querySelectorAll( '[data-openplug-each]' ) ];
	const services = settings.each || {}; // Name => its purposes, its cookies.
	const part = ( name ) => dialog.querySelector( `[data-openplug-do="${ name }"]` );

	const read = () => {
		if ( settings.trial ) {
			return null; // Somebody new, shown to who owns the site.
		}
		try {
			const found = document.cookie.match( new RegExp( `(?:^|; )${ NAME }=([^;]+)` ) );
			const saved = found && JSON.parse( decodeURIComponent( found[ 1 ] ) );
			if ( ! saved || ! saved.choices || ! ( saved.version >= settings.version ) ) {
				return null;
			}
			// A purpose turned off in the settings stays off, whatever was chosen before.
			return { ...saved, services: ( Array.isArray( saved.services ) ? saved.services : [] ).filter( ( name ) => services[ name ] ), choices: Object.fromEntries( settings.categories.map( ( category ) => [ category, saved.choices[ category ] === true ] ) ) };
		} catch ( error ) {
			return null;
		}
	};
	let current = read();

	// Who asked to always see one service, and has not answered the banner yet, is still asked.
	const answered = () => Boolean( current && ! current.partial );

	const allowed = ( { openplugConsent, openplugService = '' } ) => Boolean( current ) && openplugConsent.split( ' + ' ).every( ( group, place ) => group.split( ' ' ).some( ( category ) => current.choices[ category ] ) || current.services.includes( openplugService.split( ' + ' )[ place ] ) );

	// Scripts run in the order of the page: the next one waits until the one before has loaded.
	let running = Promise.resolve();
	const runScripts = () => ( running = running.then( runNow ) );
	const runNow = async () => {
		for ( const old of document.querySelectorAll( 'script[type="text/plain"][data-openplug-consent]' ) ) {
			if ( ! allowed( old.dataset ) ) {
				continue;
			}
			const script = document.createElement( 'script' );
			guard.shown.add( script );
			for ( const { name, value } of old.attributes ) {
				if ( name !== 'type' && ! name.startsWith( 'data-openplug-' ) ) {
					script.setAttribute( name, value );
				}
			}
			if ( old.dataset.openplugType ) {
				script.type = old.dataset.openplugType;
			}
			script.nonce = old.nonce;
			script.text = old.text;
			const wait = script.src && ! old.hasAttribute( 'async' );
			script.async = ! wait;
			const loaded = wait ? new Promise( ( done ) => {
				script.onload = script.onerror = done;
			} ) : null;
			old.replaceWith( script );
			await loaded;
		}
	};

	const load = guard.load || ( ( frame, value ) => ( frame.src = value ) );
	// The address of a video can be in an element inside it.
	const partsOf = ( box ) => [ box, ...box.querySelectorAll( 'source' ) ].filter( ( part ) => part.dataset.openplugSrc );
	const reveal = ( box, parts ) => {
		const note = noteOf( box );
		box.hidden = false;
		for ( const part of parts ) {
			const { openplugSrc, openplugSrcdoc } = part.dataset;
			guard.shown.add( part );
			delete part.dataset.openplugSrc;
			delete part.dataset.openplugSrcdoc;
			if ( openplugSrcdoc ) {
				part.srcdoc = openplugSrcdoc; // Before the address: with a page of its own inside, a frame does not ask for it.
			}
			load( part, openplugSrc );
		}
		if ( note ) {
			note.remove();
		}
	};
	// Where to look for the room it takes: these have none of their own while they are empty.
	const roomOf = ( box ) => ( box.matches( 'embed, object' ) && box.parentElement ) || box;
	const heightOf = ( box ) => ( box.matches( 'embed, object' ) && /^\d+$/.test( box.getAttribute( 'height' ) ) ? Number( box.getAttribute( 'height' ) ) : box.offsetHeight );
	const noteOf = ( frame ) => ( frame.previousElementSibling && frame.previousElementSibling.matches( '.openplug-consent-blocked' ) ? frame.previousElementSibling : null );
	const KINDS = {
		video: [ 'M8 5v14l11-7z', 'YouTube', 'Vimeo', 'Dailymotion', 'Twitch', 'Wistia', 'Loom', 'TikTok' ],
		map: [ 'M12 2a7 7 0 0 0-7 7c0 5 7 13 7 13s7-8 7-13a7 7 0 0 0-7-7zm0 9.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5z', 'Google Maps', 'OpenStreetMap', 'Bing Maps' ],
		sound: [ 'M12 3v10.6A4 4 0 1 0 14 17V7h4V3z', 'Spotify', 'SoundCloud', 'Deezer', 'Mixcloud', 'Spreaker' ],
	};
	const kindOf = ( name ) => Object.keys( KINDS ).find( ( kind ) => KINDS[ kind ].slice( 1 ).includes( name ) ) || '';
	const iconOf = ( kind ) => {
		const icon = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		const path = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		icon.setAttribute( 'viewBox', '0 0 24 24' );
		icon.setAttribute( 'aria-hidden', 'true' );
		path.setAttribute( 'd', KINDS[ kind ][ 0 ] );
		icon.append( path );
		return icon;
	};
	// What it shows, if the page or its address says it: the title of a video, the place on a map.
	const titleOf = ( frame, address, kind ) => {
		const title = ( frame.getAttribute( 'title' ) || '' ).trim();
		if ( title && ! /^(?:youtube video player|vimeo-player|(?:embedded )?google maps?|map|dailymotion video player|iframe|video)$/i.test( title ) ) {
			return title;
		}
		if ( kind !== 'map' ) {
			return '';
		}
		try {
			const asked = new URL( address, location.href ).searchParams;
			const place = asked.get( 'q' ) || asked.get( 'query' ) || ( ( asked.get( 'pb' ) || '' ).match( /!1s0x[^!]*!2s([^!]+)/ ) || [] )[ 1 ] || '';
			return /^[\s\d.,+-]*$/.test( place ) ? '' : place.slice( 0, 120 );
		} catch ( error ) {
			return '';
		}
	};
	const buttonOf = ( text, look, act ) => {
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = look;
		button.textContent = text;
		button.addEventListener( 'click', act );
		return button;
	};

	// Closed tabs and menus: the notice is added when there is room for it.
	const grown = new ResizeObserver( () => showFrames() );

	function showFrames() {
		document.querySelectorAll( '[data-openplug-src]:not( script )' ).forEach( ( part ) => {
			const frame = ( part.tagName === 'SOURCE' && part.closest( 'video, audio' ) ) || part;
			if ( allowed( part.dataset ) ) {
				reveal( frame, [ part ] );
				return;
			}
			if ( frame.tagName === 'IMG' || noteOf( frame ) ) {
				return;
			}
			const room = roomOf( frame );
			if ( room.offsetWidth < 50 ) {
				grown.observe( room );
				return;
			}
			grown.unobserve( room );
			const height = heightOf( frame );
			const box = document.createElement( 'div' );
			const text = document.createElement( 'p' );
			const name = part.dataset.openplugService;
			const kind = kindOf( name );
			const cover = part.dataset.openplugCover;
			const title = titleOf( frame, part.dataset.openplugSrc, kind );
			const isSmall = room.offsetWidth < 300 || ( height && height < 230 );
			box.className = `openplug-consent-blocked${ kind ? ` is-${ kind }` : '' }${ cover ? ' has-cover' : '' }${ isSmall ? ' is-small' : '' }`;
			if ( cover ) {
				const picture = document.createElement( 'img' );
				picture.alt = '';
				picture.decoding = 'async';
				picture.className = 'openplug-consent-blocked__cover';
				picture.addEventListener( 'error', () => {
					picture.remove();
					box.classList.remove( 'has-cover' );
				} );
				picture.src = cover;
				box.append( picture );
			}
			if ( kind ) {
				box.append( iconOf( kind ) );
			}
			if ( title ) {
				const line = document.createElement( 'p' );
				line.className = 'openplug-consent-blocked__title';
				line.textContent = title;
				box.append( line );
			}
			if ( height ) {
				box.style.minHeight = `${ height }px`;
			}
			text.textContent = settings.blocked.replace( '%s', () => name );
			const goTo = () => {
				frame.tabIndex = -1;
				frame.focus();
			};
			const buttons = document.createElement( 'div' );
			buttons.className = 'openplug-consent-blocked__buttons';
			buttons.append( buttonOf( settings.show, 'wp-element-button', () => {
				// Only this content: who wants to see a video has not agreed to the rest.
				reveal( frame, partsOf( frame ) );
				goTo();
			} ) );
			if ( services[ name ] && settings.always && ! settings.trial ) {
				buttons.append( buttonOf( settings.always.replace( '%s', () => name ), 'openplug-consent-blocked__always', () => {
					save( current ? current.choices : all( false ), { chosen: [ ...( current ? current.services : [] ), name ], how: 'always', partial: ! answered() } );
					goTo();
				} ) );
			}
			box.append( text );
			// A purpose turned off in the settings cannot be accepted.
			if ( part.dataset.openplugConsent.split( ' ' ).some( ( c ) => settings.categories.includes( c ) ) ) {
				box.append( buttons );
			}
			frame.before( box );
			frame.hidden = true;
		} );
	}

	// WP Consent API, for the plugins that follow it. Without an answer, it is no.
	const tellApi = ( choices ) => {
		if ( settings.trial || typeof window.wp_set_consent !== 'function' ) {
			return;
		}
		window.wp_consent_type = 'optin';
		window.wp_set_consent( 'functional', 'allow' );
		[ 'preferences', 'statistics', 'marketing' ].forEach( ( c ) => window.wp_set_consent( c, choices[ c ] ? 'allow' : 'deny' ) );
		window.wp_set_consent( 'statistics-anonymous', choices.statistics ? 'allow' : 'deny' );
	};

	const tellOthers = ( updated ) => {
		const { choices } = current;
		const state = ( category ) => ( choices[ category ] || ( ( settings.google || {} )[ category ] || [] ).some( ( name ) => current.services.includes( name ) ) ? 'granted' : 'denied' );
		if ( updated && typeof window.gtag === 'function' ) {
			window.gtag( 'consent', 'update', { ad_storage: state( 'marketing' ), ad_user_data: state( 'marketing' ), ad_personalization: state( 'marketing' ), analytics_storage: state( 'statistics' ), functionality_storage: state( 'preferences' ), personalization_storage: state( 'preferences' ) } );
		}
		tellApi( choices );
		document.dispatchEvent( new CustomEvent( 'openplug-consent', { detail: { choices, services: current.services, updated } } ) );
	};

	const deleteCookies = ( categories ) => {
		const starts = categories.flatMap( ( category ) => settings.cookies[ category ] || [] );
		const names = categories.flatMap( ( category ) => ( settings.exact && settings.exact[ category ] ) || [] );
		// Two services can share a cookie: it stays for the one chosen alone.
		const kept = current.services.flatMap( ( name ) => ( services[ name ] || [ [], [] ] )[ 1 ] );
		const parts = location.hostname.split( '.' );
		const domains = [ '', ...parts.map( ( _, i ) => `; domain=.${ parts.slice( i ).join( '.' ) }` ) ];
		document.cookie.split( '; ' ).map( ( cookie ) => cookie.split( '=' )[ 0 ] ).filter( ( name ) => names.includes( name ) || ( starts.some( ( start ) => name.startsWith( start ) ) && ! kept.some( ( start ) => name.startsWith( start ) ) ) ).forEach( ( name ) => {
			domains.forEach( ( domain ) => ( document.cookie = `${ name }=; max-age=0; path=/${ domain }` ) );
		} );
	};

	// "chosen": the services chosen alone, when their purpose is a no. "how": what was pressed, for the proof.
	function save( choices, { chosen = [], how = '', partial = false } = {} ) {
		if ( settings.trial ) {
			close(); // Only to see how it works: nothing runs and nothing is written.
			return;
		}
		const before = current;
		const visitor = ( before && before.visitor ) || ( window.crypto.randomUUID ? window.crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace( /[018]/g, ( c ) => ( c ^ ( window.crypto.getRandomValues( new Uint8Array( 1 ) )[ 0 ] & ( 15 >> ( c / 4 ) ) ) ).toString( 16 ) ) );
		const alone = [ ...new Set( chosen ) ].filter( ( name ) => services[ name ] && ! services[ name ][ 0 ].some( ( c ) => choices[ c ] ) );
		current = { version: settings.version, visitor, choices, services: alone, ...( partial ? { partial } : {} ) };
		guard.choices = choices;
		guard.services = alone;
		document.cookie = `${ NAME }=${ encodeURIComponent( JSON.stringify( current ) ) }; max-age=${ settings.days * 86400 }; path=${ settings.path }; samesite=lax${ location.protocol === 'https:' ? '; secure' : '' }`;
		if ( settings.record ) {
			fetch( settings.record, { method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { visitor, choices, version: settings.version, services: alone, partial, ...( how ? { how } : {} ), ...( dialog.dataset.shown ? { shown: dialog.dataset.shown } : {} ) } ) } ).catch( () => {} );
		}
		if ( ! partial ) {
			close();
		}
		tellOthers( true );
		showNumber();

		// Those from before the banner was here, or from an answer that has expired.
		const refused = Object.keys( { ...settings.cookies, ...settings.exact } ).filter( ( c ) => ! choices[ c ] );
		deleteCookies( refused );
		const revoked = before ? Object.keys( before.choices ).filter( ( c ) => before.choices[ c ] && ! choices[ c ] ) : [];
		const lost = before ? before.services.filter( ( name ) => ! alone.includes( name ) && ! ( services[ name ] || [ [] ] )[ 0 ].some( ( c ) => choices[ c ] ) ) : [];
		if ( revoked.length || lost.length ) {
			// A script that has run cannot be stopped: clean up and load the page again without it.
			window.addEventListener( 'pagehide', () => deleteCookies( refused ) );
			setTimeout( () => location.reload(), 300 );
			return;
		}
		runScripts();
		showFrames();
		guard.release();
	}

	const showChoices = ( visible ) => {
		dialog.querySelector( '.openplug-consent__choices' ).hidden = ! visible;
		const purposes = dialog.querySelector( '.openplug-consent__purposes' ); // Missing in pages kept since before an update.
		if ( purposes ) {
			purposes.hidden = visible; // Each has its own line now.
		}
		part( 'save' ).hidden = ! visible;
		part( 'choose' ).hidden = visible;
		part( 'choose' ).setAttribute( 'aria-expanded', String( visible ) );
	};

	// What is on while somebody chooses. A yes to a purpose is a yes to all its services, also those to come: so choosing
	// all of them one by one does not turn it on.
	const on = { purposes: new Set(), services: new Set() };
	const isOn = ( name ) => on.services.has( name ) || services[ name ][ 0 ].some( ( purpose ) => on.purposes.has( purpose ) );
	const draw = () => {
		each.forEach( ( box ) => ( box.checked = Boolean( services[ box.dataset.openplugEach ] ) && isOn( box.dataset.openplugEach ) ) );
		boxes.forEach( ( box ) => {
			box.checked = on.purposes.has( box.name );
			box.indeterminate = ! box.checked && each.some( ( one ) => one.checked && one.dataset.openplugOf === box.name );
		} );
	};
	const inside = ( purpose ) => Object.keys( services ).filter( ( name ) => services[ name ][ 0 ].includes( purpose ) );
	boxes.forEach( ( box ) => box.addEventListener( 'change', () => {
		if ( box.checked ) {
			on.purposes.add( box.name );
		} else {
			on.purposes.delete( box.name );
			inside( box.name ).forEach( ( name ) => on.services.delete( name ) );
		}
		draw();
	} ) );
	each.forEach( ( box ) => box.addEventListener( 'change', () => {
		const name = box.dataset.openplugEach;
		if ( box.checked ) {
			on.services.add( name );
		} else {
			// Its purpose is not a yes to all any more: the others stay on by themselves.
			services[ name ][ 0 ].filter( ( purpose ) => on.purposes.has( purpose ) ).forEach( ( purpose ) => {
				on.purposes.delete( purpose );
				inside( purpose ).forEach( ( other ) => on.services.add( other ) );
			} );
			on.services.delete( name );
		}
		draw();
	} ) );

	// In the cookie page: the number to give to who asks for the proof.
	const showNumber = () => document.querySelectorAll( '[data-openplug-consent-number]' ).forEach( ( line ) => {
		line.hidden = ! current || Boolean( settings.trial );
		if ( current ) {
			line.querySelector( 'code' ).textContent = current.visitor;
		}
	} );

	function open( choosing ) {
		on.purposes = new Set( current ? boxes.map( ( box ) => box.name ).filter( ( name ) => current.choices[ name ] ) : [] );
		on.services = new Set( current ? current.services : [] );
		draw();
		showChoices( choosing );
		if ( answered() && part( 'close' ) ) {
			part( 'close' ).title = part( 'close' ).dataset.again;
			part( 'close' ).setAttribute( 'aria-label', part( 'close' ).dataset.again );
		}
		if ( settings.trial ) {
			dialog.setAttribute( 'open', '' ); // Without taking the focus from the page around.
		} else if ( ! dialog.open ) {
			if ( settings.modal ) {
				dialog.showModal();
			} else {
				const focused = document.activeElement;
				if ( ! choosing ) {
					document.body.prepend( dialog ); // The first thing found with the keyboard or a screen reader.
				}
				dialog.show();
				if ( ! choosing && focused ) {
					// A bar that opens by itself must not take the focus away.
					document.activeElement.blur();
					focused.focus( { preventScroll: true } );
				}
			}
		}
		if ( reopen ) {
			reopen.hidden = true;
		}
	}

	function close() {
		// First the button: the focus goes back to it.
		if ( reopen ) {
			reopen.hidden = false;
		}
		if ( dialog.open ) {
			dialog.close();
		}
	}

	const all = ( value ) => Object.fromEntries( settings.categories.map( ( category ) => [ category, value ] ) );
	dialog.addEventListener( 'cancel', ( event ) => {
		event.preventDefault();
		if ( answered() ) {
			close();
		}
	} );
	dialog.addEventListener( 'keydown', ( event ) => event.key === 'Escape' && answered() && close() );
	dialog.addEventListener( 'close', () => reopen && ( reopen.hidden = false ) );
	part( 'accept' ).addEventListener( 'click', () => save( all( true ), { how: 'accept' } ) );
	part( 'reject' ).addEventListener( 'click', () => save( all( false ), { how: 'reject' } ) );
	const cross = part( 'close' ); // Missing in pages kept by a cache since before an update.
	if ( cross ) {
		cross.addEventListener( 'click', () => ( answered() ? close() : save( all( false ), { how: 'close' } ) ) );
	}
	part( 'save' ).addEventListener( 'click', () => save( Object.fromEntries( boxes.map( ( box ) => [ box.name, on.purposes.has( box.name ) ] ) ), { chosen: [ ...on.services ], how: 'choose' } ) );
	part( 'choose' ).addEventListener( 'click', () => {
		showChoices( true );
		if ( boxes[ 0 ] ) {
			boxes[ 0 ].focus();
		}
	} );
	document.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( '[data-openplug-consent-open], a[href="#cookies"]' ) ) {
			event.preventDefault();
			open( true );
		}
	} );

	guard.changed = showFrames;
	// A page taken back from the history may be older than the last answer.
	window.addEventListener( 'pageshow', ( event ) => event.persisted && JSON.stringify( read() ) !== JSON.stringify( current ) && location.reload() );
	if ( current ) {
		tellOthers( false );
		runScripts();
		if ( current.partial ) {
			open( false );
		} else {
			close();
		}
	} else if ( settings.gpc && ! settings.trial && navigator.globalPrivacyControl ) {
		save( all( false ), { how: 'signal' } );
	} else {
		tellApi( {} );
		open( false );
	}
	if ( typeof window.wp_has_consent === 'function' ) {
		document.dispatchEvent( new CustomEvent( 'wp_consent_type_defined' ) );
	}
	showNumber();
	showFrames();
} )();
