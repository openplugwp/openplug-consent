<?php
/**
 * The choice service by service: a video yes, advertising no.
 *
 * A yes to a purpose is a yes to all its services. When only some are chosen, the purpose stays a no, and the names of
 * those chosen are written beside it. So who comes later is never accepted by who chose one by one.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * The services of this site that visitors can choose one by one.
 *
 * @return array Name => purposes turned on in the settings.
 */
function choosable() {
	static $kept = array();
	$age = forget_rules( true );
	if ( isset( $kept[ $age ] ) ) {
		return $kept[ $age ];
	}
	$list = array();
	if ( settings()->get( 'each' ) ) {
		$never = rules()['never'];
		foreach ( found() as $name => $purposes ) {
			$purposes = array_values( array_intersect( explode( ' ', $purposes ), array_keys( categories() ) ) );
			$pieces   = isset( services()[ $name ] ) ? array_map( 'strtolower', services()[ $name ][1] ) : array( strtolower( $name ) );
			// Some start at once by choice of the owner: a switch for them would not be true.
			if ( $purposes && ! array_intersect( $pieces, $never ) && false === strpos( $name, ' + ' ) ) {
				$list[ (string) $name ] = $purposes;
			}
		}
		ksort( $list, SORT_NATURAL | SORT_FLAG_CASE );
		$list = array_slice( $list, 0, 60, true );
	}
	$kept = array( $age => $list );
	return $list;
}

/**
 * What the script in the page needs to know about them.
 *
 * @return array Name => purposes, beginnings of the names of its cookies.
 */
function each_data() {
	$list = array();
	foreach ( choosable() as $name => $purposes ) {
		$about         = about( $name );
		$list[ $name ] = array( $purposes, isset( $about['cookies'] ) ? array_map( 'strval', array_keys( $about['cookies'] ) ) : array() );
	}
	return $list;
}

/**
 * The services of Google that tell it a yes for a purpose, also when they are chosen alone. Tag Manager is not one: it
 * only carries others, and each waits for its own yes.
 *
 * @return array Purpose => names.
 */
function google_names() {
	return array(
		'statistics' => array( 'Google Analytics', 'Google tag' ),
		'marketing'  => array( 'Google Ads', 'Google tag' ),
	);
}

/**
 * The switches of the services of one purpose, closed until somebody opens them.
 *
 * @param string $purpose Purpose.
 * @return string
 */
function each_switches( $purpose ) {
	$rows = '';
	$many = 0;
	foreach ( choosable() as $name => $purposes ) {
		if ( ! in_array( $purpose, $purposes, true ) ) {
			continue;
		}
		++$many;
		$about = about( $name );
		$facts = array();
		if ( isset( $about['by'] ) && $about['by'] !== $name ) {
			$facts[] = esc_html( $about['by'] );
		}
		$cookies = array();
		foreach ( isset( $about['cookies'] ) ? $about['cookies'] : array() as $start => $time ) {
			$cookies[] = '<code>' . esc_html( $start . ( preg_match( '/[_\-.]$/', $start ) ? '…' : '' ) ) . '</code> ' . esc_html( duration( $time ) );
		}
		if ( $cookies ) {
			$facts[] = esc_html( word( 'cookies' ) ) . ': ' . implode( ', ', $cookies );
		}
		if ( isset( $about['url'] ) ) {
			$facts[] = '<a href="' . esc_url( $about['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( word( 'policy' ) ) . '<span class="screen-reader-text"> (' . esc_html( $name ) . ')</span></a>';
		}
		$rows .= '<li><label><input type="checkbox" data-openplug-each="' . esc_attr( $name ) . '" data-openplug-of="' . esc_attr( $purpose ) . '"><span><strong>' . esc_html( $name ) . '</strong></span></label>' . ( $facts ? '<p>' . implode( ' · ', $facts ) . '</p>' : '' ) . '</li>';
	}
	return $many ? '<details class="openplug-consent__each"><summary>' . esc_html( word( 'services' ) ) . ' (' . esc_html( number_format_i18n( $many ) ) . ')</summary><ul>' . $rows . '</ul></details>' : '';
}
