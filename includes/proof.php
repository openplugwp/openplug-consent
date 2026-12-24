<?php
/**
 * What visitors answered, in numbers, and the proof of each answer: with the words that were on the banner that day.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Name of the table with the banners as they were shown.
 *
 * @return string
 */
function shown_table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_consent_shown';
}

/**
 * Everything the banner says now, in the language of the page.
 *
 * @return array
 */
function shown_now() {
	$policy = policy_page();
	$list   = array(
		'language' => page_language(),
		'title'    => word( 'title' ),
		'message'  => wp_kses_post( word( 'message' ) ),
		'policy'   => $policy ? array( get_the_title( $policy ), (string) get_permalink( $policy ) ) : array(),
		'purposes' => array( 'needed' => array( word( 'needed' ), word( 'needed_text' ), array() ) ),
		'buttons'  => array( word( 'reject' ), word( 'accept' ), word( 'choose' ), word( 'save' ), word( 'close' ) ),
	);
	foreach ( array_keys( categories() ) as $id ) {
		$list['purposes'][ $id ] = array( word( $id ), word( $id . '_text' ), array() );
	}
	foreach ( choosable() as $name => $purposes ) {
		foreach ( $purposes as $purpose ) {
			$list['purposes'][ $purpose ][2][] = (string) $name;
		}
	}
	return $list;
}

/**
 * Keeps the banner as it is now, if it is not kept already, and gives it a code. The answers say which one they saw.
 *
 * @return string Empty when the choices are not kept.
 */
function keep_shown() {
	global $wpdb;
	if ( ! settings()->get( 'record' ) || TABLE !== get_option( 'openplug_consent_db' ) ) {
		return '';
	}
	$list = shown_now();
	$code = substr( md5( (string) wp_json_encode( $list ) ), 0, 12 );
	$kept = (array) get_option( 'openplug_consent_signs', array() );
	if ( '' === trial() && ! in_array( $code, $kept, true ) ) {
		// phpcs:ignore WordPress.DB
		$done = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (code, created, content) VALUES (%s, %s, %s)', shown_table(), $code, current_time( 'mysql', true ), wp_json_encode( $list ) ) );
		if ( false === $done ) {
			return '';
		}
		$kept[] = $code;
		update_option( 'openplug_consent_signs', array_slice( $kept, -100 ), true );
	}
	return $code;
}

/**
 * A banner as it was.
 *
 * @param string $code Code.
 * @return array|null With when it was first shown, in "since". See shown_now().
 */
function shown( $code ) {
	global $wpdb;
	$row  = '' === $code ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', shown_table(), $code ) ); // phpcs:ignore WordPress.DB
	$list = $row ? json_decode( $row->content, true ) : null;
	return is_array( $list ) ? $list + array( 'since' => $row->created ) : null;
}

/**
 * Deletes the banners that no answer speaks of any more.
 */
function prune_shown() {
	global $wpdb;
	// phpcs:ignore WordPress.DB
	$wpdb->query( $wpdb->prepare( 'DELETE s FROM %i s LEFT JOIN %i l ON l.shown = s.code WHERE l.id IS NULL AND s.created < %s', shown_table(), table(), gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	delete_option( 'openplug_consent_signs' ); // The next page writes down again the one in use, if it went away.
}

/**
 * How an answer was given, in words.
 *
 * @return array
 */
function ways() {
	return array(
		'accept' => __( 'Pressed the button that accepts', 'openplug-consent' ),
		'reject' => __( 'Pressed the button that refuses', 'openplug-consent' ),
		'close'  => __( 'Closed the banner with the X, which means no', 'openplug-consent' ),
		'choose' => __( 'Chose one by one', 'openplug-consent' ),
		'signal' => __( 'The browser said no by itself (GPC)', 'openplug-consent' ),
		'always' => __( 'Asked to always show a service, in the place of its content', 'openplug-consent' ),
	);
}

/**
 * One answer, in a form that is easy to read.
 *
 * @param object $row Row of the table.
 * @return array id, number, date, version, purposes (purpose => bool), services (chosen one by one), how, code.
 */
function read_answer( $row ) {
	$purposes = array();
	foreach ( array_filter( explode( ' ', $row->choices ) ) as $choice ) {
		list( $id, $answer ) = array_pad( explode( ':', $choice ), 2, '' );
		$purposes[ $id ]     = 'yes' === $answer;
	}
	return array(
		'id'       => (int) $row->id,
		'number'   => $row->visitor,
		'date'     => get_date_from_gmt( $row->created ),
		'version'  => (int) $row->version,
		'purposes' => $purposes,
		'services' => array_values( array_filter( explode( "\n", (string) $row->services ), 'strlen' ) ),
		'how'      => (string) $row->how,
		'code'     => (string) $row->shown,
	);
}

/**
 * An answer as a line of text.
 *
 * @param array $answer See read_answer().
 * @return string
 */
function answer_text( array $answer ) {
	$names = categories( true );
	$text  = array();
	foreach ( $answer['purposes'] as $id => $yes ) {
		$text[] = ( isset( $names[ $id ] ) ? $names[ $id ][0] : $id ) . ': ' . ( $yes ? __( 'yes', 'openplug-consent' ) : __( 'no', 'openplug-consent' ) );
	}
	if ( $answer['services'] ) {
		/* translators: %s: names of services. */
		$text[] = sprintf( __( 'chosen alone: %s', 'openplug-consent' ), implode( ', ', $answer['services'] ) );
	}
	return implode( ', ', $text );
}

/**
 * What visitors answered lately.
 *
 * @param int $days Days.
 * @return array total, accept, refuse, some, signal (of those who refused, how many by their browser), always (asked for
 *               one service without answering the banner), purposes (purpose => yes), services (name => chosen alone) and days
 *               (date => all or some, none).
 */
function numbers( $days ) {
	global $wpdb;
	$zone  = (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS );
	$start = gmdate( 'Y-m-d H:i:s', (int) floor( ( time() + $zone ) / DAY_IN_SECONDS ) * DAY_IN_SECONDS - $zone - ( $days - 1 ) * DAY_IN_SECONDS );
	$all   = array(
		'total'    => 0,
		'accept'   => 0,
		'refuse'   => 0,
		'some'     => 0,
		'signal'   => 0,
		'always'   => 0,
		'purposes' => array_fill_keys( array_keys( categories() ), 0 ),
		'services' => array(),
		'days'     => array(),
	);
	for ( $back = $days - 1; $back >= 0; $back-- ) {
		$all['days'][ gmdate( 'Y-m-d', time() + $zone - $back * DAY_IN_SECONDS ) ] = array( 0, 0 );
	}
	// Equal answers are counted by the database: few rows come back, however many visitors there are.
	// phpcs:ignore WordPress.DB
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT DATE(DATE_ADD(created, INTERVAL %d SECOND)) AS day, choices, services, how = %s AS by_browser, COUNT(*) AS many FROM %i WHERE created >= %s GROUP BY day, choices, services, by_browser', $zone, 'signal', table(), $start ) );
	foreach ( $rows as $row ) {
		$many = (int) $row->many;
		foreach ( array_filter( explode( "\n", (string) $row->services ), 'strlen' ) as $name ) {
			$all['services'][ $name ] = ( isset( $all['services'][ $name ] ) ? $all['services'][ $name ] : 0 ) + $many;
		}
		if ( '' === $row->choices ) {
			$all['always'] += $many;
			continue;
		}
		$yes  = false !== strpos( $row->choices, ':yes' );
		$no   = false !== strpos( $row->choices, ':no' );
		$kind = $yes && ! $no ? 'accept' : ( ! $yes && '' === (string) $row->services ? 'refuse' : 'some' );
		$all['total']  += $many;
		$all[ $kind ]  += $many;
		$all['signal'] += (int) $row->by_browser ? $many : 0;
		foreach ( array_keys( $all['purposes'] ) as $id ) {
			$all['purposes'][ $id ] += preg_match( '/(?:^| )' . preg_quote( $id, '/' ) . ':yes/', $row->choices ) ? $many : 0;
		}
		if ( isset( $all['days'][ $row->day ] ) ) {
			$all['days'][ $row->day ][ 'refuse' === $kind ? 1 : 0 ] += $many;
		}
	}
	arsort( $all['services'] );
	return $all;
}

/**
 * A part of the whole, in words.
 *
 * @param int $part Part.
 * @param int $all  Whole.
 * @return string
 */
function percent( $part, $all ) {
	/* translators: %s: number. Percentage: keep the sign after it, written twice. */
	return sprintf( __( '%s%%', 'openplug-consent' ), number_format_i18n( $all ? round( 100 * $part / $all ) : 0 ) );
}

/**
 * Prints the numbers.
 */
function render_numbers() {
	$now = numbers( 30 );
	if ( ! $now['total'] ) {
		return;
	}
	$names = categories( true );
	$bars  = static function ( array $bars, $all ) {
		echo '<ul class="openplug-consent-share">';
		foreach ( $bars as $name => $many ) {
			echo '<li><span>' . esc_html( $name ) . '</span><span class="openplug-consent-bar" aria-hidden="true"><i style="width:' . esc_attr( round( 100 * $many / max( 1, $all ), 1 ) ) . '%"></i></span><strong>' . esc_html( percent( $many, $all ) ) . '</strong></li>';
		}
		echo '</ul>';
	};
	/* translators: %s: number of answers. */
	settings()->open_panel( __( 'The last 30 days', 'openplug-consent' ), esc_html( sprintf( _n( '%s answer. We count answers, not people: who changes their mind counts twice.', '%s answers. We count answers, not people: who changes their mind counts twice.', $now['total'], 'openplug-consent' ), number_format_i18n( $now['total'] ) ) ) );
	echo '<div class="openplug-body openplug-consent-numbers"><div>';
	$bars(
		array(
			__( 'Accept everything', 'openplug-consent' ) => $now['accept'],
			__( 'Refuse everything', 'openplug-consent' ) => $now['refuse'],
			__( 'Choose', 'openplug-consent' )            => $now['some'],
		),
		$now['total']
	);
	if ( $now['signal'] ) {
		/* translators: %s: number of answers. */
		echo '<p class="description">' . esc_html( sprintf( _n( '%s refusal was said by the browser, without showing the banner.', '%s refusals were said by the browser, without showing the banner.', $now['signal'], 'openplug-consent' ), number_format_i18n( $now['signal'] ) ) ) . '</p>';
	}
	echo '</div><div><h3>' . esc_html__( 'Yes to each purpose', 'openplug-consent' ) . '</h3>';
	$purposes = array();
	foreach ( $now['purposes'] as $id => $many ) {
		$purposes[ $names[ $id ][0] ] = $many;
	}
	$bars( $purposes, $now['total'] );
	echo '</div></div>';
	if ( $now['services'] ) {
		$list = array();
		foreach ( array_slice( $now['services'], 0, 10, true ) as $name => $many ) {
			$list[] = $name . ' (' . number_format_i18n( $many ) . ')';
		}
		echo '<div class="openplug-body"><p><strong>' . esc_html__( 'Chosen alone, without the rest of their purpose:', 'openplug-consent' ) . '</strong> ' . esc_html( implode( ', ', $list ) ) . '</p></div>';
	}
	settings()->close_panel();
	$rows = array();
	foreach ( $now['days'] as $day => $numbers ) {
		$rows[ wp_date( get_option( 'date_format' ), strtotime( $day . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) ] = $numbers;
	}
	settings()->chart( __( 'Answers day by day', 'openplug-consent' ), array( __( 'Yes, to all or to something', 'openplug-consent' ), __( 'No', 'openplug-consent' ) ), $rows );
}

/**
 * One answer of the table.
 *
 * @param int $id ID.
 * @return array|null See read_answer().
 */
function answer( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', table(), $id ) ); // phpcs:ignore WordPress.DB
	return $row ? read_answer( $row ) : null;
}

/**
 * Prints the proof of one answer, to be read, or printed on paper.
 *
 * @param int $id ID.
 */
function render_proof( $id ) {
	$answer = answer( $id );
	$back   = '<p><a href="' . esc_url( settings()->url( 'log' ) ) . '">&larr; ' . esc_html__( 'All the choices', 'openplug-consent' ) . '</a></p>';
	if ( ! $answer ) {
		settings()->nothing( __( 'This choice is not here any more', 'openplug-consent' ), __( 'It was deleted after the days you chose in the settings.', 'openplug-consent' ), settings()->url( 'log' ), __( 'All the choices', 'openplug-consent' ) );
		return;
	}
	$ways  = ways();
	$shown = shown( $answer['code'] );
	echo $back; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
	settings()->open_panel( __( 'Proof of a choice', 'openplug-consent' ), esc_html( home_url( '/' ) ) );
	echo '<div class="openplug-body"><table class="widefat striped openplug-consent-proof"><tbody>';
	$facts = array(
		__( 'Consent number', 'openplug-consent' ) => $answer['number'],
		__( 'Date', 'openplug-consent' )           => $answer['date'] . ' (' . wp_timezone_string() . ')',
		__( 'Choice', 'openplug-consent' )         => answer_text( $answer ),
		__( 'How', 'openplug-consent' )            => isset( $ways[ $answer['how'] ] ) ? $ways[ $answer['how'] ] : __( 'Not written down', 'openplug-consent' ),
		__( 'Version', 'openplug-consent' )        => (string) $answer['version'],
	);
	foreach ( $facts as $name => $fact ) {
		echo '<tr><th scope="row">' . esc_html( $name ) . '</th><td>' . esc_html( $fact ) . '</td></tr>';
	}
	echo '</tbody></table><p><button type="button" class="button hide-if-no-js" onclick="window.print()">' . esc_html__( 'Print, or save as PDF', 'openplug-consent' ) . '</button></p></div>';
	settings()->close_panel();
	settings()->open_panel( __( 'What the banner said', 'openplug-consent' ), $shown ? '' : __( 'Not written down: the page came from an old copy.', 'openplug-consent' ) );
	if ( $shown ) {
		echo '<div class="openplug-body openplug-consent-said" lang="' . esc_attr( str_replace( '_', '-', $shown['language'] ) ) . '"><h3>' . esc_html( $shown['title'] ) . '</h3><p>' . wp_kses_post( $shown['message'] );
		if ( $shown['policy'] ) {
			echo ' <a href="' . esc_url( $shown['policy'][1] ) . '">' . esc_html( $shown['policy'][0] ) . '</a>';
		}
		echo '</p><ul>';
		foreach ( $shown['purposes'] as $purpose ) {
			echo '<li><strong>' . esc_html( $purpose[0] ) . '</strong>: ' . esc_html( $purpose[1] ) . ( $purpose[2] ? '<br>' . esc_html( implode( ', ', $purpose[2] ) ) : '' ) . '</li>';
		}
		echo '</ul><p>';
		foreach ( $shown['buttons'] as $button ) {
			echo '<span class="openplug-tag">' . esc_html( $button ) . '</span> ';
		}
		/* translators: %s: date and time. */
		echo '</p><p class="description" lang="' . esc_attr( str_replace( '_', '-', get_user_locale() ) ) . '">' . esc_html( sprintf( __( 'These words were first shown on %s.', 'openplug-consent' ), get_date_from_gmt( $shown['since'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) ) . '</p></div>';
	}
	settings()->close_panel();
}

/**
 * Sends the choices as a spreadsheet.
 */
function handle_export() {
	global $wpdb;
	settings()->verify( 'openplug_consent_export' );
	$names = categories( true );
	$ways  = ways();
	// A cell that starts like a formula would run in a spreadsheet.
	$safe = static function ( $text ) {
		return preg_replace( '/(^|[;\t\r\n]\s*)(?=[=+\-@])/', "\$1'", (string) $text );
	};
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=cookie-choices-' . wp_date( 'Y-m-d' ) . '.csv' );
	// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // Excel needs it to read accents.
	fputcsv( $out, array_merge( array( __( 'Date', 'openplug-consent' ), __( 'Consent number', 'openplug-consent' ) ), array_values( wp_list_pluck( $names, 0 ) ), array( __( 'Services chosen alone', 'openplug-consent' ), __( 'How', 'openplug-consent' ), __( 'Version', 'openplug-consent' ), __( 'Banner', 'openplug-consent' ) ) ), ',', '"', '' );
	$last = 0;
	do { // A few at a time: all together, a million would not fit in memory.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id LIMIT 1000', table(), $last ) );
		foreach ( $rows as $row ) {
			$last   = (int) $row->id;
			$answer = read_answer( $row );
			$line   = array( $answer['date'], $answer['number'] );
			foreach ( array_keys( $names ) as $id ) {
				$line[] = isset( $answer['purposes'][ $id ] ) ? ( $answer['purposes'][ $id ] ? __( 'yes', 'openplug-consent' ) : __( 'no', 'openplug-consent' ) ) : '';
			}
			fputcsv( $out, array_merge( $line, array( $safe( implode( ', ', $answer['services'] ) ), isset( $ways[ $answer['how'] ] ) ? $ways[ $answer['how'] ] : '', $answer['version'], $answer['code'] ) ), ',', '"', '' );
		}
	} while ( $rows );
	fclose( $out );
	// phpcs:enable
	exit;
}
