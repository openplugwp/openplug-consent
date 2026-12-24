/**
 * Only in the preview, inside our settings: the banner follows the choices while they are made.
 */
( () => {
	const dialog = document.getElementById( 'openplug-consent' );
	if ( ! dialog || window.parent === window ) {
		return;
	}
	const reopen = document.querySelector( '.openplug-consent-reopen' );

	// The same as look() in includes/look.php.
	const light = ( color ) => [ 1, 3, 5 ].map( ( at ) => parseInt( color.slice( at, at + 2 ), 16 ) / 255 ).map( ( part ) => ( part <= 0.04045 ? part / 12.92 : ( ( part + 0.055 ) / 1.055 ) ** 2.4 ) ).reduce( ( sum, part, place ) => sum + part * [ 0.2126, 0.7152, 0.0722 ][ place ], 0 );
	const contrast = ( ...colors ) => {
		const lights = colors.map( light );
		return ( Math.max( ...lights ) + 0.05 ) / ( Math.min( ...lights ) + 0.05 );
	};
	const ink = ( color ) => ( contrast( color, '#ffffff' ) >= contrast( color, '#000000' ) ? '#ffffff' : '#000000' );

	// Only what the text of the banner may hold: the rest is read, not run.
	const simple = ( text ) => {
		const { body } = new DOMParser().parseFromString( text, 'text/html' );
		body.querySelectorAll( 'script, style' ).forEach( ( element ) => element.remove() );
		body.querySelectorAll( '*' ).forEach( ( element ) => {
			[ ...element.attributes ].forEach( ( { name } ) => element.removeAttribute( name ) );
			if ( ! element.matches( 'a, b, strong, em, i, br, p' ) ) {
				element.replaceWith( ...element.childNodes );
			} else if ( element.matches( 'a' ) ) {
				element.href = '#';
			}
		} );
		return [ ...body.childNodes ];
	};

	const show = ( { position, back, button, round, words } ) => {
		const style = {};
		if ( back ) {
			style[ '--opc-back' ] = back;
			style[ '--opc-ink' ] = ink( back );
		}
		if ( button ) {
			style[ '--opc-button' ] = button;
			style[ '--opc-button-ink' ] = ink( button );
			style[ '--opc-line' ] = back && contrast( button, back ) < 3 ? ink( back ) : button;
		}
		if ( round !== '' ) {
			style[ '--opc-round' ] = `${ round }px`;
		}
		for ( const element of [ dialog, reopen ].filter( Boolean ) ) {
			element.classList.toggle( 'has-back', Boolean( back ) );
			element.classList.toggle( 'has-button', Boolean( button ) );
			element.classList.toggle( 'has-round', round !== '' );
			element.setAttribute( 'style', Object.entries( style ).map( ( [ name, value ] ) => `${ name }:${ value }` ).join( ';' ) );
		}
		[ 'bar', 'box', 'center' ].forEach( ( name ) => dialog.classList.toggle( `is-${ name }`, name === position ) );
		document.querySelectorAll( '[data-openplug-word]' ).forEach( ( element ) => {
			const text = words[ element.dataset.openplugWord ];
			if ( text !== undefined ) {
				element.replaceChildren( ...simple( text ) );
			}
		} );
	};

	window.addEventListener( 'message', ( event ) => {
		if ( event.origin === location.origin && event.source === window.parent && event.data && event.data.openplugLook ) {
			show( event.data.openplugLook );
		}
	} );
	// The page behind is only to look at.
	[ 'click', 'submit' ].forEach( ( name ) => document.addEventListener( name, ( event ) => {
		if ( event.target.closest( 'a' ) || ! event.target.closest( '.openplug-consent, .openplug-consent-reopen' ) ) {
			event.preventDefault();
			event.stopPropagation();
		}
	}, true ) );
	window.parent.postMessage( { openplugTrial: 'ready' }, location.origin );
} )();
