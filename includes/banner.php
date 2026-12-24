<?php
/**
 * Prints the banner.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue' );
add_action( 'wp_footer', __NAMESPACE__ . '\\print_banner' );
add_shortcode( 'openplug_consent_button', __NAMESPACE__ . '\\button_shortcode' );
add_shortcode( 'openplug_consent_services', __NAMESPACE__ . '\\services_shortcode' );

// WP Consent API: without a type, the plugins that follow it take everything as allowed.
add_filter( 'wp_consent_api_registered_openplug-consent/openplug-consent.php', '__return_true' );
add_filter(
	'wp_get_consent_type',
	function ( $type ) {
		return settings()->get( 'on' ) ? 'optin' : $type;
	}
);
// The page can be cached, so it never says yes for one visitor: the browser does, after the answer.
add_filter(
	'wc_order_attribution_allow_tracking',
	function ( $allow ) {
		return settings()->get( 'on' ) && function_exists( 'wp_has_consent' ) ? false : $allow;
	},
	100
);

/**
 * Cookie with the choice. The sites of a network can share a domain: a yes to one is not a yes to the others.
 *
 * @return string
 */
function cookie_name() {
	return 'openplug_consent' . ( is_multisite() && ! is_main_site() ? '_' . get_current_blog_id() : '' );
}

/**
 * Beginnings of the names of the cookies to delete when someone takes consent back: the most common ones, and those
 * of the services this site uses.
 *
 * @return array Category => beginnings.
 */
function cookies_to_delete() {
	$cookies = array(
		'preferences' => array(),
		'statistics'  => array( '_ga', '_gid', '_gat', '_hj', '_clck', '_clsk', '_ym_', '_pk_' ),
		'marketing'   => array( 'sbjs_', '_fbp', '_fbc', '_gcl_', '_ttp', '_pin_', '_uet', '_scid', '__kla_id', 'hubspotutk', '__hstc' ),
	);
	foreach ( found() as $name => $category ) {
		$about = about( $name );
		$first = strtok( $category, ' ' );
		if ( isset( $about['cookies'], $cookies[ $first ] ) && ! in_array( $name, google_tags(), true ) ) {
			$cookies[ $first ] = array_values( array_unique( array_merge( $cookies[ $first ], array_keys( $about['cookies'] ) ) ) );
		}
	}
	$cookies = array_filter( $cookies );

	/**
	 * Filters the cookies deleted when someone takes consent back.
	 *
	 * @param array $cookies Category => beginnings of cookie names.
	 */
	return apply_filters( 'openplug_consent_cookies', $cookies );
}

/**
 * What the script in the page needs to know.
 *
 * @return array
 */
function script_data() {
	$exact = array(); // Those the owner settled by hand: only that name, not all that begin so.
	foreach ( (array) settings()->get( 'cookies' ) as $name => $category ) {
		if ( 'necessary' !== $category ) {
			$exact[ $category ][] = (string) $name;
		}
	}
	return array(
		'name'       => cookie_name(),
		'version'    => (int) settings()->get( 'version' ),
		'days'       => max( 1, (int) settings()->get( 'days' ) ),
		'path'       => COOKIEPATH ? COOKIEPATH : '/',
		'gpc'        => (bool) settings()->get( 'gpc' ),
		'categories' => array_keys( categories() ),
		'cookies'    => cookies_to_delete(),
		'exact'      => (object) $exact,
		'record'     => settings()->get( 'record' ) ? rest_url( 'openplug-consent/v1/record' ) : '',
		'modal'      => 'center' === settings()->get( 'position' ),
		'blocked'    => word( 'blocked' ),
		'show'       => word( 'show' ),
		'always'     => word( 'always' ),
		'each'       => (object) each_data(),
		'google'     => google_names(),
		'trial'      => '' !== trial(),
	);
}

/**
 * Code that must run before anything else in the page: it reads the choice already made, if any,
 * watches what other scripts add, and tells Google's tags to hold back.
 *
 * @return string
 */
function head_code() {
	$rules    = rules();
	$counts   = held_services();
	$services = array(); // Addresses of the same service together: it is in every page, so it is kept short.
	foreach ( array_merge( $rules['own'], $rules['known'] ) as $rule ) {
		if ( ! preg_match( '/[(\s]/', $rule[0] ) ) { // A piece of code is never an address.
			$key = $rule[1] . ' ' . $rule[2];
			if ( ! isset( $services[ $key ] ) ) {
				// Of pictures, only those that count visits wait: see hold_frame().
				$services[ $key ] = array( array(), $rule[1], $rule[2], isset( $counts[ $rule[2] ] ) && 'preferences' !== $rule[1] ? 1 : 0 );
			}
			$services[ $key ][0][] = $rule[0];
		}
	}
	$data = array(
		'name'       => trial() ? 'openplug_consent_trial' : cookie_name(), // Somebody new has not answered yet.
		'version'    => (int) settings()->get( 'version' ),
		'categories' => array_keys( categories() ),
		'google'     => google_names(),
		'never'      => $rules['never'],
		'services'   => array_values( $services ),
	);
	$code = trim( (string) file_get_contents( dirname( __DIR__ ) . '/assets/guard.js' ) ) . '(' . wp_json_encode( $data, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE ) . ');';
	if ( 'off' !== settings()->get( 'google' ) ) {
		$code .= "\nwindow.dataLayer=window.dataLayer||[];window.gtag=window.gtag||function(){dataLayer.push(arguments)};(function(){var g=function(k){return openplugConsentGuard.says(k)?'granted':'denied'};gtag('consent','default',{ad_storage:g('marketing'),ad_user_data:g('marketing'),ad_personalization:g('marketing'),analytics_storage:g('statistics'),functionality_storage:g('preferences'),personalization_storage:g('preferences'),security_storage:'granted',wait_for_update:500})})();";
	}
	if ( 'check' === trial() ) {
		$code .= "\nperformance.setResourceTimingBufferSize(5000);"; // The browser forgets what comes after the first 250.
	}
	// The other attributes ask the plugins and services that join or delay scripts to leave it where it is.
	return wp_get_inline_script_tag(
		$code,
		array(
			'data-openplug-own' => true,
			'data-cfasync'      => 'false',
			'data-noptimize'    => '1',
			'data-no-optimize'  => '1',
			'nowprocket'        => true,
		)
	);
}

/**
 * Marks as ours the data of the banner: they hold the names of the services, often an address, and would be taken for
 * one of them and held back, banner included.
 *
 * @param array $attributes Attributes of an inline script.
 * @return array
 */
function mark_own( $attributes ) {
	if ( isset( $attributes['id'] ) && 'openplug-consent-js-before' === $attributes['id'] ) {
		$attributes['data-openplug-own'] = true;
	}
	return $attributes;
}
add_filter( 'wp_inline_script_attributes', __NAMESPACE__ . '\\mark_own' );

/**
 * Loads style and script.
 */
function enqueue() {
	if ( ! is_active() ) {
		return;
	}
	wp_enqueue_style( 'openplug-consent', plugins_url( 'assets/consent.css', __DIR__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-consent', plugins_url( 'assets/consent.js', __DIR__ ), array(), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_add_inline_script( 'openplug-consent', 'window.openplugConsent = ' . wp_json_encode( script_data(), JSON_HEX_TAG ) . ';', 'before' );
	if ( 'look' === trial() ) {
		wp_enqueue_script( 'openplug-consent-trial', plugins_url( 'assets/trial.js', __DIR__ ), array( 'openplug-consent' ), VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
}

/**
 * A sign that changes with everything the banner shows, to tell when a page cache still gives the old one.
 *
 * @return string
 */
function sign() {
	$values = settings()->get();
	unset( $values['_setup'], $values['_draft'], $values['place'], $values['keep'], $values['needed'], $values['cookies'], $values['ignored'] );
	ksort( $values );
	return substr( md5( VERSION . wp_json_encode( $values ) ), 0, 8 );
}

/**
 * Page the banner links to, in the language of the page.
 *
 * @return int 0 when there is none, or it is not published.
 */
function policy_page() {
	$page     = (int) settings()->get( 'policy' ) ? (int) settings()->get( 'policy' ) : (int) get_option( 'wp_page_for_privacy_policy' );
	$language = current_language();
	$others   = $page && '' !== $language ? translations_of( $page ) : array();
	if ( isset( $others[ $language ] ) && 'publish' === get_post_status( $others[ $language ] ) ) {
		return $others[ $language ];
	}
	return $page && 'publish' === get_post_status( $page ) ? $page : 0;
}

/**
 * Prints the banner, closed. The script opens it when there is no choice yet.
 */
function print_banner() {
	if ( ! is_active() ) {
		return;
	}
	// Only for the preview, which changes the words while they are written.
	$mark = static function ( $name ) {
		return 'look' === trial() ? ' data-openplug-word="' . esc_attr( setting_of( $name ) ) . '"' : '';
	};
	$say  = static function ( $name, $element = '' ) use ( $mark ) {
		$element = '' === $element && '' !== $mark( $name ) ? 'span' : $element;
		return ( $element ? '<' . $element . $mark( $name ) . '>' : '' ) . esc_html( word( $name ) ) . ( $element ? '</' . $element . '>' : '' );
	};
	$policy              = policy_page();
	list( $class, $css ) = look();
	$language            = ready_language( page_language() );
	$language            = '' !== $language || '' !== trim( (string) settings()->get( 'message' ) ) ? str_replace( '_', '-', page_language() ) : 'en';

	// phpcs:disable WordPress.Security.EscapeOutput -- $say and $mark escape.
	$shown = keep_shown();
	echo '<dialog class="openplug-consent is-' . esc_attr( settings()->get( 'position' ) . $class . ( trial() ? ' is-trial' : '' ) ) . '" id="openplug-consent" lang="' . esc_attr( $language ) . '"' . ( $css ? ' style="' . esc_attr( $css ) . '"' : '' ) . ' data-sign="' . esc_attr( sign() ) . '"' . ( '' !== $shown ? ' data-shown="' . esc_attr( $shown ) . '"' : '' ) . ' aria-labelledby="openplug-consent-title"><form method="dialog">';
	echo '<div class="openplug-consent__text"><h2 id="openplug-consent-title"' . $mark( 'title' ) . '>' . esc_html( word( 'title' ) ) . '</h2><p><span' . $mark( 'message' ) . '>' . wp_kses_post( word( 'message' ) ) . '</span>';
	if ( $policy ) {
		echo ' <a href="' . esc_url( get_permalink( $policy ) ) . '">' . esc_html( get_the_title( $policy ) ) . '</a>';
	}
	echo '</p>';
	// What a yes is for must be read before pressing it, without opening anything.
	if ( categories() ) {
		echo '<p class="openplug-consent__purposes">' . esc_html( word( 'purposes' ) ) . ': ' . implode( ', ', array_map( $say, array_keys( categories() ) ) ) . '</p>';
	}
	echo '</div><fieldset class="openplug-consent__choices" hidden><legend class="screen-reader-text">' . esc_html( word( 'purposes' ) ) . '</legend>';
	echo '<label><input type="checkbox" checked disabled><span>' . $say( 'needed', 'strong' ) . '<br>' . $say( 'needed_text' ) . '</span></label>';
	foreach ( array_keys( categories() ) as $id ) {
		echo '<div class="openplug-consent__purpose"><label><input type="checkbox" name="' . esc_attr( $id ) . '"><span>' . $say( $id, 'strong' ) . '<br>' . $say( $id . '_text' ) . '</span></label>' . each_switches( $id ) . '</div>';
	}
	// Same style for "yes" and "no": neither is pushed.
	echo '</fieldset><div class="openplug-consent__buttons">';
	echo '<button type="button" class="wp-element-button" data-openplug-do="reject">' . $say( 'reject' ) . '</button>';
	echo '<button type="button" class="wp-element-button" data-openplug-do="accept">' . $say( 'accept' ) . '</button>';
	echo '<button type="button" class="openplug-consent__link" data-openplug-do="choose" aria-expanded="false">' . $say( 'choose' ) . '</button>';
	echo '<button type="button" class="wp-element-button" data-openplug-do="save" hidden>' . $say( 'save' ) . '</button>';
	// Closing without a choice is a no, as the Italian guidelines ask.
	echo '</div><button type="button" class="openplug-consent__close" data-openplug-do="close" aria-label="' . esc_attr( word( 'close' ) ) . '" title="' . esc_attr( word( 'close' ) ) . '" data-again="' . esc_attr( word( 'again' ) ) . '"><span aria-hidden="true">&times;</span></button></form></dialog>';
	if ( settings()->get( 'reopen' ) ) {
		echo '<button type="button" class="openplug-consent-reopen' . esc_attr( $class ) . '" lang="' . esc_attr( $language ) . '"' . ( $css ? ' style="' . esc_attr( $css ) . '"' : '' ) . ' data-openplug-consent-open hidden>' . $say( 'reopen' ) . '</button>';
	}
	// phpcs:enable
}

/**
 * Button that opens the banner again: [openplug_consent_button].
 *
 * @param array|string $attributes Attributes.
 * @return string
 */
function button_shortcode( $attributes ) {
	$attributes = shortcode_atts( array( 'text' => word( 'change' ) ), $attributes );
	return '<button type="button" class="wp-element-button" data-openplug-consent-open>' . esc_html( $attributes['text'] ) . '</button>' . ( settings()->get( 'record' ) ? '<span class="openplug-consent-number" data-openplug-consent-number hidden>' . esc_html( word( 'number' ) ) . ': <code></code></span>' : '' );
}

/**
 * Table of what the site uses, always as it is now: [openplug_consent_services].
 *
 * @return string
 */
function services_shortcode() {
	$found = found();
	$scan  = scan();
	foreach ( $scan['needed'] as $name => $page ) {
		if ( empty( about( $name )['files'] ) ) {
			$found += array( $name => 'necessary' );
		}
	}
	foreach ( (array) settings()->get( 'needed' ) as $host ) {
		$found += array( name_of( $host ) => 'necessary' );
	}
	if ( ! $found && ! settings()->get( 'on' ) ) {
		return '';
	}
	$purpose = static function ( $category ) {
		$labels = array();
		foreach ( explode( ' ', $category ) as $id ) {
			$labels[] = in_array( $id, array( 'preferences', 'statistics', 'marketing' ), true ) ? word( $id ) : ( 'necessary' === $id ? word( 'needed' ) : $id );
		}
		return implode( ', ', $labels );
	};
	wp_enqueue_style( 'openplug-consent', plugins_url( 'assets/consent.css', __DIR__ ), array(), VERSION ); // Also with the banner off.
	$heads   = array_map( __NAMESPACE__ . '\\word', array( 'service', 'company', 'purpose', 'cookies' ) );
	$row     = static function ( $name, $company, $purpose, $cookies ) use ( $heads ) {
		$list = array();
		foreach ( $cookies as $cookie => $time ) {
			$time   = preg_match( '/^(?:s|\d+[hdmy])$/', $time ) ? duration( $time ) : $time;
			$list[] = '<code>' . esc_html( $cookie ) . '</code>' . ( '' !== $time ? ' ' . esc_html( $time ) : '' );
		}
		$html = '<tr><td>' . esc_html( $name ) . '</td>';
		foreach ( array( $company, esc_html( $purpose ), implode( '<br>', $list ) ) as $place => $cell ) {
			// On a phone each row is a card, and each cell says what it is.
			$html .= '<td' . ( '' === $cell ? '' : ' data-label="' . esc_attr( $heads[ $place + 1 ] ) . '"' ) . '>' . $cell . '</td>';
		}
		return $html . '</tr>';
	};

	// What the site itself keeps. Of the others, those the scan has seen and that somebody has explained.
	$own  = array( cookie_name() => max( 1, (int) settings()->get( 'days' ) ) . 'd' );
	$rest = array();
	foreach ( $scan['cookies'] as $name => $cookie ) {
		$settled = settings()->get( 'cookies' );
		$info    = cookie_info( $name );
		$kind    = isset( $settled[ $name ] ) ? $settled[ $name ] : ( $info && '' === $info[0] ? $info[1] : '' );
		if ( '' === $kind || 0 === strpos( $name, 'wordpress_' ) || 0 === strpos( $name, 'openplug_consent' ) ) {
			continue;
		}
		$time = $cookie['days'] > 0 ? $cookie['days'] . 'd' : ( $info ? $info[2] : ( 'server' === $cookie['from'] ? 's' : '' ) );
		if ( 'necessary' === $kind ) {
			$own[ $name ] = $time;
		} else {
			$rest[ $kind ][ $name ] = $time;
		}
	}
	$rows = $row( word( 'site' ), '', word( 'needed' ) . '. ' . word( 'remember' ), $own );
	foreach ( $rest as $kind => $cookies ) {
		$rows .= $row( word( 'site' ), '', $purpose( $kind ), $cookies );
	}
	// By purpose, as in the banner.
	$order = array_flip( array( 'necessary', 'preferences', 'statistics', 'marketing' ) );
	$place = static function ( $name ) use ( $found, $order ) {
		$first = strtok( $found[ $name ], ' ' );
		return isset( $order[ $first ] ) ? $order[ $first ] : 9;
	};
	uksort(
		$found,
		static function ( $a, $b ) use ( $place ) {
			$first = $place( $a ) <=> $place( $b );
			return $first ? $first : strnatcasecmp( $a, $b );
		}
	);
	foreach ( $found as $name => $category ) {
		$about   = about( $name );
		$company = isset( $about['by'] ) ? esc_html( $about['by'] ) : '';
		if ( isset( $about['url'] ) ) {
			$company = '<a href="' . esc_url( $about['url'] ) . '" rel="noopener noreferrer">' . ( $company ? $company : esc_html( $name ) ) . '</a>';
		}
		$cookies = array();
		foreach ( isset( $about['cookies'] ) ? $about['cookies'] : array() as $start => $time ) {
			$cookies[ $start . ( preg_match( '/[_\-.]$/', $start ) ? '…' : '' ) ] = $time;
		}
		$rows .= $row( $name, $company, $purpose( $category ), $cookies );
	}
	return '<figure class="wp-block-table openplug-consent-table"><table><thead><tr><th scope="col">' . implode( '</th><th scope="col">', array_map( 'esc_html', $heads ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>' . ( $scan['time'] ? '<figcaption>' . esc_html( str_replace( '%s', wp_date( get_option( 'date_format' ), $scan['time'] ), word( 'updated' ) ) ) . '</figcaption>' : '' ) . '</figure>';
}
