<?php
/**
 * How the banner looks: ready looks, two colors, and the real thing over the home page while one chooses.
 *
 * The color of the text is never asked: it is worked out, so that the banner can always be read. "Yes" and "no"
 * always share one style.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\\start_trial', PHP_INT_MIN );

/**
 * Ready looks.
 *
 * @return array Name => name to read, background, buttons, corners in pixels. The first one follows the theme.
 */
function looks() {
	return array(
		'theme' => array( __( 'Your theme', 'openplug-consent' ), '', '', '' ),
		'light' => array( __( 'Light', 'openplug-consent' ), '#ffffff', '#1e1e1e', 10 ),
		'dark'  => array( __( 'Dark', 'openplug-consent' ), '#16181d', '#ffffff', 10 ),
		'warm'  => array( __( 'Warm', 'openplug-consent' ), '#fbf4ea', '#7a3b12', 18 ),
		'green' => array( __( 'Green', 'openplug-consent' ), '#eef6f0', '#14532d', 6 ),
		'blue'  => array( __( 'Blue', 'openplug-consent' ), '#ffffff', '#1d4ed8', 24 ),
	);
}

/**
 * How much light a color gives back, from 0 to 1.
 *
 * @param string $color Color, such as #ffffff.
 * @return float
 */
function light( $color ) {
	$parts = array();
	foreach ( array( 1, 3, 5 ) as $at ) {
		$part    = hexdec( substr( $color, $at, 2 ) ) / 255;
		$parts[] = $part <= 0.04045 ? $part / 12.92 : pow( ( $part + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
}

/**
 * How well two colors can be told apart, from 1 to 21.
 *
 * @param string $one   Color.
 * @param string $other Color.
 * @return float
 */
function contrast( $one, $other ) {
	$lights = array( light( $one ), light( $other ) );
	return ( max( $lights ) + 0.05 ) / ( min( $lights ) + 0.05 );
}

/**
 * Black or white, whichever is read better on a color.
 *
 * @param string $color Color.
 * @return string
 */
function ink( $color ) {
	return contrast( $color, '#ffffff' ) >= contrast( $color, '#000000' ) ? '#ffffff' : '#000000';
}

/**
 * What the choices about the look become in the page.
 *
 * @return array{0:string,1:string} Classes and style. The same is worked out in assets/trial.js for the preview.
 */
function look() {
	$looks = looks();
	$look  = settings()->get( 'look' );
	$look  = isset( $looks[ $look ] ) ? $looks[ $look ] : $looks['theme'];
	$back  = settings()->get( 'back' ) ? sanitize_hex_color( settings()->get( 'back' ) ) : $look[1];
	$press = settings()->get( 'button' ) ? sanitize_hex_color( settings()->get( 'button' ) ) : $look[2];
	$round = 'look' === settings()->get( 'round' ) ? $look[3] : (int) settings()->get( 'round' );
	$long  = static function ( $color ) {
		return 4 === strlen( (string) $color ) ? '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3] : (string) $color;
	};
	$back  = $long( $back );
	$press = $long( $press );
	$class = '';
	$style = '';
	if ( '' !== $back ) {
		$class .= ' has-back';
		$style .= '--opc-back:' . $back . ';--opc-ink:' . ink( $back ) . ';';
	}
	if ( '' !== $press ) {
		// A button that gets lost in the background has a line around.
		$class .= ' has-button';
		$style .= '--opc-button:' . $press . ';--opc-button-ink:' . ink( $press ) . ';--opc-line:' . ( '' !== $back && contrast( $press, $back ) < 3 ? ink( $back ) : $press ) . ';';
	}
	if ( '' !== $round ) {
		$class .= ' has-round';
		$style .= '--opc-round:' . $round . 'px;';
	}
	return array( $class, $style );
}

/**
 * Whether the page is shown to its owner as a new visitor sees it, inside our own pages.
 *
 * @return string look (while one chooses), check (as it is now), or empty.
 */
function trial() {
	return start_trial( true );
}

/**
 * Turns the request into the visit of somebody new, if the owner asked for it from our pages.
 *
 * @param mixed $ask True only asks.
 * @return string
 */
function start_trial( $ask = null ) {
	static $trial = '';
	if ( true === $ask || ! isset( $_GET['openplug_consent_trial'], $_GET['key'] ) || is_admin() ) {
		return $trial;
	}
	$kind = sanitize_key( $_GET['openplug_consent_trial'] );
	if ( ! in_array( $kind, array( 'look', 'check' ), true ) || ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( sanitize_key( $_GET['key'] ), 'openplug_consent_trial' ) ) {
		return $trial;
	}
	$trial = $kind;
	wp_set_current_user( 0 ); // Some plugins count only the visits of who is not logged in: here they must show what they do.
	add_filter( 'show_admin_bar', '__return_false', PHP_INT_MAX );
	foreach ( array( 'DONOTCACHEPAGE', 'DONOTCACHEOBJECT', 'DONOTMINIFY' ) as $name ) {
		defined( $name ) || define( $name, true ); // phpcs:ignore WordPress.NamingConventions -- Names that the page caches know.
	}
	add_action(
		'send_headers',
		static function () {
			nocache_headers();
			header_remove( 'X-Frame-Options' );
			header( 'X-Frame-Options: SAMEORIGIN' );
			header( 'X-Robots-Tag: noindex' );
		},
		PHP_INT_MAX
	);
	return $trial;
}

/**
 * Address of the home page seen by somebody new.
 *
 * @param string $kind     look or check.
 * @param string $language Language of the page, if the site has more than one.
 * @return string Empty when the dashboard is at another address: the browser would not show it here.
 */
function trial_url( $kind ) {
	$home  = wp_parse_url( home_url( '/' ) );
	$admin = wp_parse_url( admin_url() );
	foreach ( array( 'scheme', 'host', 'port' ) as $part ) {
		if ( ( isset( $home[ $part ] ) ? $home[ $part ] : '' ) !== ( isset( $admin[ $part ] ) ? $admin[ $part ] : '' ) ) {
			return '';
		}
	}
	return add_query_arg(
		array(
			'openplug_consent_trial' => $kind,
			'key'                    => wp_create_nonce( 'openplug_consent_trial' ),
		),
		home_url( '/' )
	);
}

/**
 * Prints the real banner over the home page, beside the choices.
 */
function render_preview() {
	$url = trial_url( 'look' );
	if ( '' === $url ) {
		echo '<div class="openplug-consent-preview"><p>' . esc_html__( 'The preview can’t be shown here, because your dashboard and your site have different addresses. Save, then look at the banner on your site in a private window.', 'openplug-consent' ) . '</p></div>';
		return;
	}
	$languages = languages();
	$words     = array();
	foreach ( $languages ? array_keys( $languages ) : array( '' ) as $place => $language ) {
		$ready = ready_words( '' === $language ? get_locale() : $language );
		foreach ( $ready as $name => $text ) {
			if ( '' !== setting_of( $name ) ) {
				$words[ $place ? $language : '' ][ setting_of( $name ) ] = $text;
			}
		}
	}
	$data = array(
		'looks' => looks(),
		'words' => $words,
		'saved' => array_intersect_key( settings()->get(), array_flip( array( 'position', 'look', 'back', 'button', 'round', '_lang' ) ) + reset( $words ) ),
	);
	echo '<div class="openplug-consent-preview" data-openplug-preview="' . esc_attr( wp_json_encode( $data ) ) . '"><div class="openplug-consent-preview-bar"><strong>' . esc_html__( 'Your home page, with the banner', 'openplug-consent' ) . '</strong><span class="hide-if-no-js">';
	echo '<button type="button" class="openplug-pill" data-openplug-size="wide" aria-pressed="true">' . esc_html__( 'Computer', 'openplug-consent' ) . '</button> <button type="button" class="openplug-pill" data-openplug-size="phone" aria-pressed="false">' . esc_html__( 'Phone', 'openplug-consent' ) . '</button></span></div>';
	// Shown by admin.js when the banner does not answer.
	$open = ' <a href="' . esc_url( home_url( '/' ) ) . '" target="_blank">' . esc_html__( 'Open your site', 'openplug-consent' ) . '</a>';
	echo '<p hidden role="status" data-openplug-preview-lost="closed">' . esc_html__( 'The preview can’t be shown: a security rule does not let your site be seen inside another page. Your choices work all the same: save them, then look at your site in a private window.', 'openplug-consent' ) . $open . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
	echo '<p hidden role="status" data-openplug-preview-lost="empty">' . esc_html__( 'The preview can’t be shown: your home page opens, but without the banner. Visitors may be seeing a page such as “coming soon”, or your theme does not print what plugins add at the end of the page. Your choices are kept all the same.', 'openplug-consent' ) . $open . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
	echo '<div class="openplug-consent-screen"><iframe src="' . esc_url( $url ) . '" title="' . esc_attr__( 'Your home page, with the banner', 'openplug-consent' ) . '" tabindex="-1"></iframe></div>';
	echo '<p class="description" data-openplug-preview-note>' . esc_html__( 'Seen as by a new visitor. Here the buttons only show how they work.', 'openplug-consent' ) . '</p></div>';
}
