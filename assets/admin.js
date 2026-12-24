/**
 * The page of the plugin: the preview, the things to decide, and the look at the site as a new visitor.
 */
( () => {
	const send = async ( url, fields ) => ( await fetch( url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( fields ) } ) ).json();

	// The real banner, over the home page.
	document.querySelectorAll( '[data-openplug-preview]' ).forEach( ( box ) => {
		const { looks, words, saved } = JSON.parse( box.dataset.openplugPreview );
		const frame = box.querySelector( 'iframe' );
		const screen = box.querySelector( '.openplug-consent-screen' );
		const form = document.querySelector( 'form.openplug-settings, form.openplug-step' );
		let size = 'wide';
		let last = null;

		const fit = () => {
			const width = size === 'phone' ? 390 : 1280;
			const scale = size === 'phone' ? Math.min( 1, screen.clientWidth / width, screen.clientHeight / 600 ) : screen.clientWidth / width;
			frame.style.width = `${ width }px`;
			frame.style.height = `${ screen.clientHeight / scale }px`;
			frame.style.transform = `scale(${ scale }) translateX(-50%)`;
		};
		new ResizeObserver( fit ).observe( screen );
		box.querySelectorAll( '[data-openplug-size]' ).forEach( ( button ) => button.addEventListener( 'click', () => {
			size = button.dataset.openplugSize;
			box.querySelectorAll( '[data-openplug-size]' ).forEach( ( other ) => other.setAttribute( 'aria-pressed', String( other === button ) ) );
			fit();
		} ) );
		if ( screen.clientWidth < 500 ) {
			box.querySelector( '[data-openplug-size="phone"]' ).click();
		}

		const tell = () => {
			if ( ! last ) {
				return;
			}
			const has = ( key ) => [ ...form.elements ].some( ( field ) => field.name.endsWith( `[${ key }]` ) && ! field.name.includes( '[_lang]' ) );
			const value = ( key ) => ( has( key ) ? last( key )[ 0 ] : String( saved[ key ] ?? '' ) );
			const long = ( color ) => ( /^#[\da-f]{3}$/i.test( color ) ? color.replace( /[\da-f]/gi, '$&$&' ) : color );
			const color = ( key, usual ) => {
				const chosen = value( key );
				return /^#(?:[\da-f]{3}|[\da-f]{6})$/i.test( chosen ) ? long( chosen ) : usual;
			};
			const look = looks[ value( 'look' ) ] || looks.theme;
			const round = value( 'round' );
			const language = form.dataset.openplugLanguage || '';
			const text = Object.fromEntries( Object.entries( words[ language ] || words[ '' ] ).map( ( [ key, ready ] ) => {
				let own = String( ( language ? ( ( saved._lang || {} )[ language ] || {} )[ key ] : saved[ key ] ) || '' );
				const field = [ ...form.elements ].find( ( one ) => one.name.endsWith( language ? `[_lang][${ language }][${ key }]` : `[${ key }]` ) && ( language || ! one.name.includes( '[_lang]' ) ) );
				own = field ? field.value : own;
				return [ key, own.trim() || ready ];
			} ) );
			frame.contentWindow.postMessage( { openplugLook: { position: value( 'position' ), back: color( 'back', look[ 1 ] ), button: color( 'button', look[ 2 ] ), round: round === 'look' ? String( look[ 3 ] ) : round, words: text } }, location.origin );
		};
		form.addEventListener( 'openplug-change', ( event ) => {
			last = event.detail.values;
			tell();
		} );
		form.addEventListener( 'click', ( event ) => event.target.closest( '.openplug-languages' ) && setTimeout( tell ) );
		// Without an answer from the banner, a few words in place of an empty box.
		const lost = ( kind ) => {
			box.querySelectorAll( '[data-openplug-preview-lost]' ).forEach( ( text ) => ( text.hidden = text.dataset.openplugPreviewLost !== kind ) );
			[ screen, box.querySelector( '[data-openplug-preview-note]' ), box.querySelector( '.openplug-consent-preview-bar span' ) ].forEach( ( part ) => ( part.hidden = Boolean( kind ) ) );
		};
		let timer;
		const wait = ( time ) => {
			timer = setTimeout( () => {
				try {
					const page = frame.contentWindow.document;
					if ( page.readyState !== 'complete' || page.URL === 'about:blank' ) {
						wait( 3000 ); // Slow, not lost.
						return;
					}
					lost( 'empty' );
				} catch ( error ) {
					lost( 'closed' ); // The browser does not let us look: the page was refused.
				}
			}, time );
		};
		wait( 8000 );
		window.addEventListener( 'message', ( event ) => {
			if ( event.source === frame.contentWindow && event.data?.openplugTrial === 'ready' ) {
				clearTimeout( timer );
				lost( '' );
				tell();
			}
		} );
	} );

	// One click settles it, without leaving the page.
	document.querySelectorAll( '[data-openplug-settle]' ).forEach( ( form ) => form.addEventListener( 'submit', async ( event ) => {
		const button = event.submitter;
		const row = form.closest( '.openplug-consent-unsure li' );
		if ( ! button || ! row ) {
			return; // From the lists, the page loads again: other rows change too.
		}
		event.preventDefault();
		row.classList.add( 'is-busy' );
		try {
			const answer = await send( form.dataset.openplugSettle, [ ...new FormData( form ), [ button.name, button.value ] ] );
			if ( ! answer.success ) {
				throw new Error();
			}
			window.openplug.toast( answer.data.message );
			const next = row.nextElementSibling || row.previousElementSibling;
			row.remove();
			if ( next ) {
				next.querySelector( 'button' ).focus();
			}
			if ( ! answer.data.left ) {
				setTimeout( () => location.reload(), 1200 );
			}
		} catch ( error ) {
			row.classList.remove( 'is-busy' );
			window.openplug.toast( window.openplugWords.failed );
		}
	} ) );

	// In the first steps, the main button starts the scan and waits for its end.
	const step = document.querySelector( 'form.openplug-step [data-openplug-visitor]' );
	if ( step && ! step.querySelector( '[value="start"]' ) ) {
		const form = step.closest( 'form' );
		const main = form.querySelector( '.button-hero' );
		const working = () => {
			main.hidden = true;
		};
		if ( JSON.parse( step.dataset.openplugVisitor ).state === 'running' ) {
			working();
		}
		form.addEventListener( 'submit', ( event ) => {
			if ( event.submitter && event.submitter.name === 'skip' ) {
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			working();
			step.dispatchEvent( new Event( 'openplug-visit' ) );
			step.querySelector( '[value="stop"]' ).focus();
		}, true );
	}

	// The home page in a frame nobody sees, as a new visitor: what it asks for before the answer is what starts too early.
	const look = document.querySelector( '[data-openplug-check]' );
	if ( look ) {
		const data = JSON.parse( look.dataset.openplugCheck );
		look.hidden = false;
		// What the browser saw. Without "banner" it could not look as a new visitor.
		const seen = async () => {
			const frame = document.createElement( 'iframe' );
			Object.assign( frame, { src: data.page, tabIndex: -1, title: '' } );
			frame.setAttribute( 'aria-hidden', 'true' );
			frame.style.cssText = 'position:fixed;left:-3000px;top:0;width:1280px;height:900px;visibility:hidden';
			const loaded = new Promise( ( done ) => {
				frame.addEventListener( 'load', () => setTimeout( done, 2000 ) );
				setTimeout( done, 20000 );
			} );
			document.body.append( frame );
			await loaded;
			try {
				const inside = frame.contentWindow;
				return {
					asked: inside.performance.getEntriesByType( 'resource' ).map( ( entry ) => [ entry.name, entry.initiatorType ] ).filter( ( [ address ] ) => ! address.startsWith( `${ location.origin }/` ) ),
					cookies: inside.document.cookie.split( '; ' ).map( ( cookie ) => cookie.split( '=' )[ 0 ] ).filter( Boolean ),
					banner: Boolean( inside.document.querySelector( '#openplug-consent.is-trial' ) ),
				};
			} catch ( error ) {
				return { banner: false }; // The site does not let itself be opened inside a page.
			} finally {
				frame.remove();
			}
		};
		// The page loads again to show what changed, and never twice for the same check.
		const isFirst = () => {
			try {
				const first = sessionStorage.openplugConsentLook !== data.id;
				sessionStorage.openplugConsentLook = data.id;
				return first;
			} catch ( error ) {
				return false;
			}
		};
		( async () => {
			try {
				if ( ! data.checked ) {
					await send( data.url, { action: 'openplug_consent_check', _wpnonce: data.nonce } );
				}
				const answer = await send( data.url, { action: 'openplug_consent_seen', _wpnonce: data.nonce, seen: JSON.stringify( await seen() ) } );
				const { changed, title } = answer.data;
				// Not while somebody is deciding.
				const isFree = ! document.activeElement || document.activeElement === document.body;
				if ( changed && isFirst() && isFree ) {
					location.reload();
					return;
				}
				look.hidden = ! changed; // Otherwise the page says it already.
				if ( changed ) {
					look.textContent = title;
					look.append( ' ', Object.assign( document.createElement( 'button' ), { type: 'button', className: 'button button-small', textContent: data.more, onclick: () => location.reload() } ) );
				}
			} catch ( error ) {
				look.hidden = true; // The check of every week looks again.
			}
		} )();
	}
} )();
