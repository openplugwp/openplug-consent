<?php
/**
 * Holds back scripts and frames in the finished page. The decision is made in the browser,
 * so the same page works for everybody and can be cached.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'template_redirect', __NAMESPACE__ . '\\start', 0 );

/**
 * Whether the banner works on this request.
 *
 * @return bool
 */
function is_active() {
	// In the preview it is there also before it is turned on, to see it.
	return ( settings()->get( 'on' ) || 'look' === trial() ) && ! is_admin() && ! is_feed() && ! is_embed() && ! is_customize_preview() && ! is_robots()
		/** Filters whether this is only a look at a page from inside an editor, where a banner would cover it. */
		&& ! apply_filters( 'openplug_is_preview', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
}

/**
 * Collects the page. Twice: once inside the buffers of the plugins that join or delay scripts,
 * where every script is still by itself, and once outside, for what they add.
 */
function start() {
	if ( ! is_active() ) {
		return;
	}
	rules(); // Read now: filters must not run while the page is being sent.
	ob_start( buffer( head_code() ) );
	add_action(
		'template_redirect',
		function () {
			ob_start( buffer() );
		},
		PHP_INT_MAX
	);
}

/**
 * Makes the function that receives the page, whole or in pieces.
 *
 * @param string $head Code to put first in the page.
 * @return \Closure
 */
function buffer( $head = '' ) {
	$is_page = false;
	return function ( $html ) use ( &$is_page, &$head ) {
		$is_page = $is_page || ( false !== stripos( $html, '<html' ) && ! preg_grep( '~^content-type:(?!\s*(?:text/html|application/xhtml))~i', headers_list() ) );
		return $is_page ? hold_back( $html, $head ) : $html;
	};
}

/**
 * Turns off what needs consent. Reads the page tag by tag, as a browser does: what is written
 * in a comment or in the code of a script is not a tag. Only the tags that must wait are changed.
 *
 * @param string        $html Page.
 * @param string        $head Code to put before the first thing that can load something. Emptied when done.
 * @param callable|null $look Only looks: it is given each tag that can load something, and nothing is changed.
 *                            Its name, its attributes as written, its code and whether it is inside <noscript>.
 * @param bool          $all  Whether it looks at every tag that opens, not only at those that load something.
 * @return string
 */
function hold_back( $html, &$head = '', $look = null, $all = false ) {
	$found  = array();
	$result = '';
	$done   = 0; // Up to here the page is already in the result.
	$at     = 0;
	$no_js  = false; // Inside <noscript>.
	while ( false !== ( $at = strpos( $html, '<', $at ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition, WordPress.CodeAnalysis.AssignmentInCondition
		if ( '<!--' === substr( $html, $at, 4 ) ) {
			$at = strpos( $html, '-->', $at + 2 );
			if ( false === $at ) {
				break;
			}
			continue;
		}
		if ( ! preg_match( '~\G<(/?[a-z][^\s/>]*+)((?:[\s/]++|=?[^\s/>=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s>"\'][^\s>]*+)?+)?+)*+)>~i', $html, $match, 0, $at ) ) {
			++$at;
			continue;
		}
		$name = strtolower( $match[1] );
		$end  = $at + strlen( $match[0] );
		$next = in_array( $name, array( 'script', 'style', 'textarea', 'title', 'iframe', 'xmp', 'noembed', 'noframes' ), true ) ? closing( $html, $name, $end ) : $end;
		$tag  = $match[0];
		if ( '' !== $head && in_array( $name, array( 'script', 'link', 'style', 'noscript', '/head', 'body', 'iframe', 'img' ), true ) ) {
			$result .= substr( $html, $done, $at - $done ) . $head;
			$done    = $at;
			$head    = '';
		}
		if ( $look ) {
			if ( 'script' === $name || in_array( $name, frames(), true ) || ( $all && '/' !== $name[0] ) ) {
				$look( $name, $match[2], 'script' === $name ? substr( $html, $end, $next - $end ) : '', $no_js );
			}
			$no_js = 'noscript' === $name || ( $no_js && '/noscript' !== $name );
			$at    = $next;
			continue;
		}
		if ( 'script' === $name ) {
			$tag = hold_script( $tag, $match[2], substr( $html, $end, $next - $end ), $found );
		} elseif ( in_array( $name, frames(), true ) ) {
			$tag = hold_frame( $tag, $name, $match[2], 'img' === $name && ! $no_js, $found );
			if ( $no_js && $tag !== $match[0] && in_array( $name, array( 'iframe', 'img' ), true ) ) {
				// Without JavaScript nobody can agree, so tracking pictures and frames go away.
				$close = 'iframe' === $name ? strpos( $html, '>', $next ) : false;
				$tag   = '';
				$end   = false === $close ? $next : $close + 1;
				$next  = $end;
			}
		} elseif ( 'link' === $name ) {
			$tag = hold_hint( $tag, $match[2] );
		} elseif ( 'noscript' === $name || '/noscript' === $name ) {
			$no_js = 'noscript' === $name;
		}
		if ( $tag !== $match[0] ) {
			$result .= substr( $html, $done, $at - $done ) . $tag;
			$done    = $end;
		}
		$at = $next;
	}
	$found && note_services( $found );
	return $result . substr( $html, $done );
}

/**
 * Elements that show something from an address, other than scripts.
 *
 * @return string[]
 */
function frames() {
	return array( 'iframe', 'img', 'embed', 'object', 'video', 'audio', 'source' );
}

/**
 * Whether an attribute holds the address that a frame loads. It can also wait in data-src, data-lazy-src and the like,
 * for who loads it later.
 *
 * @param string $tag  Name of the element.
 * @param string $name Name of the attribute.
 * @return bool
 */
function is_address( $tag, $name ) {
	return 'src' === substr( $name, -3 ) || ( 'object' === $tag && 'data' === $name );
}

/**
 * Where the text of an element ends.
 *
 * @param string $html Page.
 * @param string $name Element.
 * @param int    $at   Where its text starts.
 * @return int
 */
function closing( $html, $name, $at ) {
	$size = strlen( $name );
	while ( false !== ( $at = strpos( $html, '</', $at ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition, WordPress.CodeAnalysis.AssignmentInCondition
		if ( 0 === strcasecmp( substr( $html, $at + 2, $size ), $name ) && strspn( $html, " \t\r\n\f/>", $at + 2 + $size, 1 ) ) {
			return $at;
		}
		$at += 2;
	}
	return strlen( $html );
}

/**
 * Attributes of a tag. When one is repeated, only the first counts, as in browsers.
 *
 * @param string $text Attributes as written.
 * @return array Name => array( value, as written ).
 */
function attributes( $text ) {
	$attributes = array();
	preg_match_all( '~(=?[^\s/>=]++)(?:\s*+=\s*+(?:"([^"]*+)"|\'([^\']*+)\'|([^\s>"\'][^\s>]*+))?+)?+~', $text, $matches, PREG_SET_ORDER );
	foreach ( $matches as $match ) {
		$name = strtolower( $match[1] );
		if ( ! isset( $attributes[ $name ] ) ) {
			$attributes[ $name ] = array( count( $match ) > 2 ? trim( html_entity_decode( end( $match ), ENT_QUOTES | ENT_HTML5 ) ) : '', $match[0] );
		}
	}
	return $attributes;
}

/**
 * Whether a script runs, given its type. Others are only data.
 *
 * @param string $type Type as written.
 * @return bool
 */
function is_program( $type ) {
	return '' === $type || (bool) preg_match( '~^(?:module|(?:text|application)/(?:x-)?(?:java|ecma|live|j)script)~i', $type );
}

/**
 * Services in a list of tags written as data. OPTags starts them in the browser after the yes, so there is no script to
 * hold back, but visitors must read about them, and choose them, as the others.
 *
 * @param array  $attributes Attributes of the script, from attributes().
 * @param string $code       Its text.
 * @return array{0:array,1:bool} Name => purposes separated by spaces, and whether they wait for a yes.
 */
function listed( array $attributes, $code ) {
	$list  = isset( $attributes['id'] ) && 'openplug-tags' === $attributes['id'][0] ? json_decode( $code, true ) : null;
	$found = array();
	foreach ( isset( $list['tags'] ) && is_array( $list['tags'] ) ? $list['tags'] : array() as $tag ) {
		$purposes = isset( $tag['service'], $tag['purpose'] ) && is_string( $tag['service'] ) && is_string( $tag['purpose'] ) ? array_intersect( explode( ' ', $tag['purpose'] ), array( 'preferences', 'statistics', 'marketing' ) ) : array();
		if ( $purposes && '' !== $tag['service'] && ! is_numeric( $tag['service'] ) ) {
			$found[ $tag['service'] ] = implode( ' ', $purposes );
		}
	}
	return array( $found, empty( $list['free'] ) );
}

/**
 * Turns off a script, if it needs consent.
 *
 * @param string $tag   Tag as written.
 * @param string $text  Its attributes.
 * @param string $code  Its code.
 * @param array  $found Services found so far.
 * @return string New tag.
 */
function hold_script( $tag, $text, $code, array &$found ) {
	$attributes = attributes( $text );
	$type       = isset( $attributes['type'] ) ? $attributes['type'][0] : '';
	$source     = isset( $attributes['src'] ) ? $attributes['src'][0] : '';
	$found     += listed( $attributes, $code )[0];
	if ( isset( $attributes['data-openplug-consent'] ) || isset( $attributes['data-openplug-own'] ) || ! is_program( $type ) ) {
		return $tag; // Already marked, ours, or not a program.
	}
	if ( '' === $source && isset( $attributes['id'] ) && preg_match( '~-js-(?:extra|translations)$~', $attributes['id'][0] ) ) {
		return $tag; // Only data for a script that may run now, and would not find it.
	}
	$services = '' !== $source ? find_services( $source ) : find_services( $code, true );
	if ( ! $services ) {
		return $tag;
	}
	$found += $services;
	unset( $attributes['type'] );
	// Code that starts several services waits for a yes to each.
	return '<script type="text/plain" data-openplug-consent="' . esc_attr( implode( ' + ', $services ) ) . '" data-openplug-service="' . esc_attr( implode( ' + ', array_keys( $services ) ) ) . '"' . ( $type ? ' data-openplug-type="' . esc_attr( $type ) . '"' : '' ) . rtrim( ' ' . implode( ' ', array_column( $attributes, 1 ) ) ) . '>';
}

/**
 * Empties a frame, a video or a tracking picture, if it needs consent.
 *
 * @param string $tag    Tag as written.
 * @param string $name   One of frames().
 * @param string $text   Its attributes.
 * @param bool   $strict Whether to stop only what counts visits.
 * @param array  $found  Services found so far.
 * @return string New tag.
 */
function hold_frame( $tag, $name, $text, $strict, array &$found ) {
	$attributes = attributes( $text );
	$services   = array();
	$new        = '';
	$cover      = '';
	foreach ( isset( $attributes['data-openplug-consent'] ) ? array() : $attributes as $key => $attribute ) {
		$held = is_address( $name, $key ) ? find_services( $attribute[0] ) : array();
		if ( $held && $strict ) {
			// Of pictures, only those that count visits: a map or a photo would leave a hole nobody explains.
			$held = array_diff( array_intersect_key( $held, held_services() ), array( 'preferences' ) );
		}
		if ( $held ) {
			$new      .= $services ? '' : ' data-openplug-src' . substr( $attribute[1], strlen( $key ) );
			$services += $held;
			$cover     = '' === $cover && 'iframe' === $name ? cover_of( $attribute[0] ) : $cover;
		} else {
			$new .= ' ' . ( 'srcdoc' === $key ? 'data-openplug-' : '' ) . $attribute[1];
		}
	}
	if ( ! $services ) {
		return $tag;
	}
	$found += $services;
	return '<' . $name . ' data-openplug-consent="' . esc_attr( reset( $services ) ) . '" data-openplug-service="' . esc_attr( key( $services ) ) . '"' . ( '' !== $cover ? ' data-openplug-cover="' . esc_attr( $cover ) . '"' : '' ) . $new . '>';
}

/**
 * Takes away the hints that make the browser contact a service before the visitor agrees.
 *
 * @param string $tag  Tag as written.
 * @param string $text Its attributes.
 * @return string New tag.
 */
function hold_hint( $tag, $text ) {
	$attributes = attributes( $text );
	if ( ! isset( $attributes['rel'], $attributes['href'] ) || ! preg_match( '~preload|prefetch|preconnect|prerender~i', $attributes['rel'][0] ) ) {
		return $tag;
	}
	if ( find_services( $attributes['href'][0] ) ) {
		return '';
	}
	// Most hints name only the server.
	$host  = preg_replace( '~^www\.~', '', same_google( strtolower( (string) wp_parse_url( $attributes['href'][0], PHP_URL_HOST ) ) ) );
	$path  = trim( (string) wp_parse_url( $attributes['href'][0], PHP_URL_PATH ), '/' );
	$rules = rules();
	foreach ( '' === $host || '' !== $path ? array() : array_merge( $rules['own'], $rules['known'] ) as $rule ) {
		if ( 0 === strpos( preg_replace( '~^(?:https?:)?(?://)?(?:www\.)?~', '', $rule[0] ) . '/', $host . '/' ) ) {
			return '';
		}
	}
	return $tag;
}
