<?php
/**
 * Looks at the pages of the site as a visitor sees them, and says what they use: what we recognize, the cookies,
 * and what only the owner can decide.
 *
 * It reads what the server sends. What a script adds later is seen by the browser of the owner: see check.php.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_consent_settle', __NAMESPACE__ . '\\handle_settle' );
add_action( 'wp_ajax_openplug_consent_settle', __NAMESPACE__ . '\\handle_settle' );

/**
 * The look at the pages. See Visitor.
 *
 * @return Visitor
 */
function visitor() {
	static $visitor = null;
	if ( null === $visitor ) {
		$visitor = new Visitor(
			'openplug_consent_look',
			array(
				'read'  => __NAMESPACE__ . '\\read_page',
				'done'  => __NAMESPACE__ . '\\end_scan',
				'limit' => 60,
			)
		);
	}
	return $visitor;
}
visitor();

/**
 * Result of the last scan.
 *
 * @return array time (0: never), read and all (pages), whole (whether it reached the end, and every page answered), state, why, services (name =>
 *               purpose, page), needed (name => page), unsure (address => kind, example, page), cookies (name => from,
 *               days, page), early (name => page) and new (name => when it was first seen).
 */
function scan() {
	$scan = get_option( 'openplug_consent_scan' );
	return ( is_array( $scan ) ? $scan : array() ) + array(
		'time'     => 0,
		'read'     => 0,
		'all'      => 0,
		'whole'    => false,
		'state'    => '',
		'why'      => '',
		'services' => array(),
		'needed'   => array(),
		'unsure'   => array(),
		'cookies'  => array(),
		'early'    => array(),
		'new'      => array(),
	);
}

/**
 * Services the site uses: seen by the scan, or while the pages were being served.
 *
 * @return array Name => purposes separated by spaces.
 */
function found() {
	return array_filter( (array) get_option( 'openplug_consent_found', array() ) );
}

/**
 * Remembers the services seen while a page is served, for the settings page and the policy.
 *
 * @param array $found Name => category.
 */
function note_services( array $found ) {
	$known = (array) get_option( 'openplug_consent_found', array() );
	if ( array_diff_assoc( $found, $known ) ) {
		update_option( 'openplug_consent_found', array_slice( array_merge( $known, $found ), 0, 200 ), false );
		if ( array_diff_key( $found, $known ) && count( $known ) < 200 ) {
			// The pages kept by a cache, this one too, have a banner and a list without it. Not now: the page is being sent.
			add_action( 'shutdown', __NAMESPACE__ . '\\clear_caches', 99 );
		}
	}
	// Once a day is enough to know that a service is still there.
	$when = (array) get_option( 'openplug_consent_when', array() );
	$old  = array_filter(
		array_keys( $found ),
		static function ( $name ) use ( $when ) {
			return ! isset( $when[ $name ] ) || $when[ $name ] < time() - DAY_IN_SECONDS;
		}
	);
	if ( $old ) {
		update_option( 'openplug_consent_when', array_slice( array_fill_keys( $old, time() ) + $when, 0, 200 ), false );
	}
}

/**
 * Name to show for an address: the one of the service, if we know it.
 *
 * @param string $piece Address, as kept in the settings.
 * @return string
 */
function name_of( $piece ) {
	foreach ( services() as $name => $service ) {
		if ( in_array( strtolower( $piece ), array_map( 'strtolower', $service[1] ), true ) ) {
			return $name;
		}
	}
	return $piece;
}

/**
 * Names of the servers of this site.
 *
 * @return string[]
 */
function own_hosts() {
	static $hosts = null;
	if ( null === $hosts ) {
		$hosts = array();
		foreach ( array( home_url(), site_url(), content_url(), includes_url(), wp_get_upload_dir()['baseurl'] ) as $url ) {
			$hosts[] = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		}
		$hosts = array_unique( $hosts );
	}
	return $hosts;
}

/**
 * Name of the server of an address, when it is not this site.
 *
 * @param string $url Address.
 * @return string Empty for this site, and for what is not on the web.
 */
function other_host( $url ) {
	$url = 0 === strpos( $url, '//' ) ? 'https:' . $url : $url;
	if ( ! preg_match( '~^https?://~i', $url ) ) {
		return '';
	}
	$host = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
	return preg_match( '/^[a-z0-9.-]+\.[a-z0-9-]+$/', $host ) && ! in_array( $host, own_hosts(), true ) ? $host : '';
}

/**
 * Recognizes what does not wait for a yes by itself: what a site needs, and what depends on the site.
 *
 * @param string $text Address or code.
 * @return array{0:string,1:string}|null Name of the service and the piece that gave it away.
 */
function recognize( $text ) {
	$text = same_google( strtolower( $text ) );
	foreach ( array_diff_key( services(), held_services() ) as $name => $service ) {
		foreach ( $service[1] as $piece ) {
			if ( false !== strpos( $text, strtolower( $piece ) ) ) {
				return array( $name, strtolower( $piece ) );
			}
		}
	}
	return null;
}

/**
 * Notes what one address, or one piece of code, says.
 *
 * @param array  $memory  What was found so far.
 * @param string $text    Address or code.
 * @param string $kind    script, frame, code or browser.
 * @param string $page    Page where it is.
 * @param bool   $waiting Whether it waits for a yes already.
 * @return array
 */
function note( array $memory, $text, $kind, $page, $waiting ) {
	$is_code = 'code' === $kind;
	rules( true );
	$found = find_services( $text, $is_code );
	rules( false );
	foreach ( $found as $name => $category ) {
		$memory['services'] += array( $name => array( $category, $page ) );
		if ( ! $waiting ) {
			$memory['early'] += array( $name => $page );
		}
	}
	if ( $found ) {
		return $memory;
	}
	$known = recognize( $text );
	if ( $known && '' !== services()[ $known[0] ][0] ) {
		$memory['needed'] += array( $known[0] => $page );
		return $memory;
	}
	$places = array();
	if ( $known ) {
		$places[ $known[1] ] = $is_code ? '' : $text;
	} elseif ( ! $is_code ) {
		$places[ other_host( $text ) ] = $text;
	} elseif ( preg_match_all( '~["\'`]((?:https?:)?\\\\?/\\\\?/[a-z0-9.-]+\.[a-z]{2,}[^"\'`\s<>]*\.js(?:[?"\'`#])?)~i', substr( $text, 0, 200000 ), $matches ) ) {
		// Code that loads a script from somewhere else.
		foreach ( $matches[1] as $address ) {
			$address = rtrim( str_replace( '\\', '', $address ), '"\'`' );
			$more    = find_services( $address );
			if ( ! $more && ! recognize( $address ) ) {
				$places[ other_host( $address ) ] = $address;
			}
		}
	}
	foreach ( $places as $place => $example ) {
		if ( '' !== $place && count( $memory['unsure'] ) < 60 ) {
			$memory['unsure'] += array(
				$place => array(
					'kind'    => $kind,
					'example' => substr( $example, 0, 300 ),
					'page'    => $page,
				),
			);
		}
	}
	return $memory;
}

/**
 * Reads one page.
 *
 * @param array $page   See Visitor::open().
 * @param array $memory What was found so far.
 * @return array
 */
function read_page( array $page, array $memory ) {
	$memory += array(
		'services' => array(),
		'needed'   => array(),
		'unsure'   => array(),
		'cookies'  => array(),
		'early'    => array(),
	);
	foreach ( $page['cookies'] as $name => $days ) {
		if ( count( $memory['cookies'] ) < 100 ) {
			$memory['cookies'] += array(
				(string) $name => array(
					'from' => 'server',
					'days' => $days,
					'page' => $page['url'],
				),
			);
		}
	}
	$head = '';
	hold_back(
		$page['html'],
		$head,
		static function ( $tag, $text, $code, $no_js ) use ( &$memory, $page ) {
			$attributes = attributes( $text );
			$waiting    = isset( $attributes['data-openplug-consent'] );
			if ( isset( $attributes['data-openplug-own'] ) || $no_js ) {
				return;
			}
			if ( 'script' !== $tag ) {
				foreach ( $attributes as $name => $attribute ) {
					if ( ! is_address( $tag, $name ) ) {
						continue;
					}
					if ( ! in_array( $tag, array( 'iframe', 'embed', 'object' ), true ) ) {
						// A picture or a film from elsewhere is only a file. Of pictures, only those that count visits.
						rules( true );
						$found = find_services( $attribute[0] );
						$found = 'img' === $tag ? array_diff( array_intersect_key( $found, held_services() ), array( 'preferences' ) ) : $found;
						rules( false );
						if ( ! $found ) {
							continue;
						}
					}
					$memory = note( $memory, $attribute[0], 'frame', $page['url'], $waiting );
				}
				return;
			}
			list( $listed, $wait ) = listed( $attributes, $code );
			foreach ( $listed as $name => $category ) {
				$memory['services'] += array( $name => array( $category, $page['url'] ) );
				$memory['early']    += $wait ? array() : array( $name => $page['url'] );
			}
			$type = $waiting ? ( isset( $attributes['data-openplug-type'] ) ? $attributes['data-openplug-type'][0] : '' ) : ( isset( $attributes['type'] ) ? $attributes['type'][0] : '' );
			if ( ! is_program( $type ) ) {
				return;
			}
			if ( isset( $attributes['src'] ) && '' !== $attributes['src'][0] ) {
				$memory = note( $memory, $attributes['src'][0], 'script', $page['url'], $waiting );
			} elseif ( '' !== trim( $code ) && ! ( isset( $attributes['id'] ) && preg_match( '~-js-(?:extra|translations)$~', $attributes['id'][0] ) ) ) {
				$memory = note( $memory, $code, 'code', $page['url'], $waiting );
			}
		}
	);
	return $memory;
}

/**
 * Keeps what the scan found, and takes off the list what is not on the site any more.
 *
 * @param array $memory What was found.
 * @param array $work   See Visitor::work().
 */
function end_scan( array $memory, array $work ) {
	$old  = scan();
	$scan = array(
		'time'  => time(),
		'read'  => $work['read'],
		'all'   => $work['all'],
		'whole' => 'done' === $work['state'] && ! $work['failed'] && $work['read'] >= $work['all'],
		'state' => $work['state'],
		'why'   => $work['why'],
	) + $memory + array_fill_keys( array( 'services', 'needed', 'unsure', 'cookies', 'early', 'new' ), array() );
	if ( ! $work['read'] ) {
		// Nothing could be read: what was known before still counts.
		update_option( 'openplug_consent_scan', array( 'state' => $scan['state'], 'why' => $scan['why'] ) + $old, false );
		return;
	}
	foreach ( array( 'unsure', 'cookies' ) as $list ) { // The browser saw these. A server can't say that they are gone.
		foreach ( $old[ $list ] as $name => $item ) {
			if ( 'browser' === ( isset( $item['kind'] ) ? $item['kind'] : $item['from'] ) ) {
				$scan[ $list ] += array( $name => $item );
			}
		}
	}

	$seen  = wp_list_pluck( $scan['services'], 0 );
	$found = found();
	$before = $found;
	$when  = (array) get_option( 'openplug_consent_when', array() );
	foreach ( array_diff_key( $found, $seen ) as $name => $category ) {
		// From before we wrote down when: from now on we do.
		$when += array( $name => time() );
		// Gone only if every page was read and none had it, nor one opened by a visitor lately. Otherwise it stays, in
		// the cookie page too: the owner can take it off. See render_services().
		if ( $scan['whole'] && $when[ $name ] < time() - 30 * DAY_IN_SECONDS ) {
			unset( $found[ $name ], $when[ $name ] );
		}
	}
	if ( $old['time'] ) {
		// Not compared with the list: opening the pages has just added them to it.
		$scan['new'] = array_fill_keys( array_keys( array_diff_key( $seen, $old['services'] ) ), time() ) + array_filter(
			$old['new'],
			static function ( $time ) {
				return $time > time() - 2 * WEEK_IN_SECONDS;
			}
		);
	}
	update_option( 'openplug_consent_found', array_slice( array_merge( $found, $seen ), 0, 200 ), false );
	update_option( 'openplug_consent_when', array_slice( array_fill_keys( array_keys( $seen ), time() ) + $when, 0, 200 ), false );
	$scan['services'] += array_intersect_key( $old['services'], $found );
	if ( ! $scan['whole'] ) {
		$scan['needed'] += $old['needed'];
	}
	update_option( 'openplug_consent_scan', $scan, false );
	if ( $before != found() ) { // phpcs:ignore Universal.Operators.StrictComparisons -- The order says nothing.
		clear_caches(); // The banner and the cookie page list them.
	}
	if ( settings()->get( 'on' ) ) {
		run_check( $scan['early'] );
	}
}

/**
 * What waits for the owner to decide.
 *
 * @return array{places:array,cookies:array} Address => kind, example, page, name, hint, suggest. Name => from, days, page.
 *                                          A service with more than one address is there once.
 */
function unsure() {
	$scan    = scan();
	$settled = array_map( 'strtolower', array_merge( (array) settings()->get( 'needed' ), (array) settings()->get( 'never' ), ...array_map( 'array_values', array_values( array_intersect_key( settings()->get(), array( 'preferences' => 1, 'statistics' => 1, 'marketing' => 1 ) ) ) ) ) );
	$places  = array();
	$names   = array();
	foreach ( $scan['unsure'] as $place => $item ) {
		$covered = array_filter(
			$settled,
			static function ( $piece ) use ( $place, $item ) {
				return '' !== $piece && ( false !== strpos( $place, $piece ) || false !== strpos( strtolower( $item['example'] ), $piece ) );
			}
		);
		if ( $covered ) {
			continue;
		}
		$name = name_of( $place );
		if ( isset( $names[ $name ] ) ) {
			continue;
		}
		$names[ $name ]   = true;
		$about            = about( $name );
		$places[ $place ] = $item + array(
			'name'    => $name,
			'hint'    => isset( $about['hint'] ) ? $about['hint'] : '',
			'suggest' => isset( $about['suggest'] ) ? $about['suggest'] : '',
		);
	}
	$cookies = array();
	foreach ( $scan['cookies'] as $name => $cookie ) {
		if ( null === cookie_info( $name ) && ! isset( settings()->get( 'cookies' )[ $name ] ) ) {
			$cookies[ $name ] = $cookie;
		}
	}
	return array(
		'places'  => $places,
		'cookies' => $cookies,
	);
}

/**
 * How many things wait for the owner to decide.
 *
 * @return int
 */
function unsure_count() {
	$unsure = unsure();
	return count( $unsure['places'] ) + count( $unsure['cookies'] );
}

/**
 * What an address or a cookie can be for.
 *
 * @return array Purpose => name to read, what happens.
 */
function verdicts() {
	return array(
		'necessary'   => array( __( 'Needed', 'openplug-consent' ), __( 'The site can’t do without it. It starts at once, as now.', 'openplug-consent' ) ),
		'preferences' => array( __( 'Preferences', 'openplug-consent' ), __( 'Maps, chats, language. It waits for a yes.', 'openplug-consent' ) ),
		'statistics'  => array( __( 'Statistics', 'openplug-consent' ), __( 'It counts visits. It waits for a yes.', 'openplug-consent' ) ),
		'marketing'   => array( __( 'Marketing', 'openplug-consent' ), __( 'Advertising, videos, social networks. It waits for a yes.', 'openplug-consent' ) ),
	);
}

/**
 * Every address of the service an address belongs to: who has answered once must not be asked again when another shows up.
 *
 * @param string $place Address, as kept in the settings.
 * @return string[]
 */
function addresses_of( $place ) {
	$services = services();
	$name     = name_of( $place );
	return array_values( array_unique( array_merge( array( $place ), isset( $services[ $name ] ) ? array_map( 'strtolower', $services[ $name ][1] ) : array() ) ) );
}

/**
 * Takes a service off the list. If it is still on the site, it comes back when a page with it is opened.
 *
 * @param string $name Service.
 * @return bool Whether it was in the list.
 */
function take_off( $name ) {
	$found = found();
	if ( ! isset( $found[ $name ] ) ) {
		return false;
	}
	$scan = scan();
	$when = (array) get_option( 'openplug_consent_when', array() );
	unset( $found[ $name ], $when[ $name ], $scan['services'][ $name ] );
	update_option( 'openplug_consent_found', $found, false );
	update_option( 'openplug_consent_when', $when, false );
	update_option( 'openplug_consent_scan', $scan, false );
	return true;
}

/**
 * Whether nobody has seen a service since before the last scan, which may not have read every page.
 *
 * @param string $name Service.
 * @return bool
 */
function is_missing( $name ) {
	$when = (array) get_option( 'openplug_consent_when', array() );
	// The time is written once a day: two days, not to be wrong about what was there until yesterday.
	return isset( $when[ $name ] ) && $when[ $name ] < scan()['time'] - 2 * DAY_IN_SECONDS;
}

/**
 * Decides what an address or a cookie is for.
 *
 * @param string $what    place or cookie.
 * @param string $name    Address or name of the cookie.
 * @param string $verdict One of verdicts(), or again to be asked once more.
 * @return bool Whether it was in the list.
 */
function settle( $what, $name, $verdict ) {
	$scan = scan();
	if ( ( 'again' !== $verdict && ! isset( verdicts()[ $verdict ] ) ) || ! isset( $scan[ 'cookie' === $what ? 'cookies' : 'unsure' ][ $name ] ) ) {
		return false;
	}
	if ( 'cookie' === $what ) {
		$cookies = (array) settings()->get( 'cookies' );
		unset( $cookies[ $name ] );
		settings()->update( array( 'cookies' => 'again' === $verdict ? $cookies : array( $name => $verdict ) + $cookies ) );
		return true;
	}
	$values = array();
	$all    = addresses_of( $name );
	foreach ( array( 'needed', 'preferences', 'statistics', 'marketing' ) as $list ) {
		$values[ $list ] = array_values(
			array_filter(
				(array) settings()->get( $list ),
				static function ( $piece ) use ( $all ) {
					return ! in_array( strtolower( $piece ), $all, true );
				}
			)
		);
		if ( $list === ( 'necessary' === $verdict ? 'needed' : $verdict ) ) {
			$values[ $list ] = array_merge( $values[ $list ], $all );
		}
	}
	settings()->update( $values );

	// The list of services follows at once.
	$found  = found();
	$called = name_of( $name );
	unset( $found[ $called ] );
	if ( ! in_array( $verdict, array( 'necessary', 'again' ), true ) ) {
		$found[ $called ]             = $verdict;
		$scan['services'][ $called ] = array( $verdict, $scan['unsure'][ $name ]['page'] );
	} else {
		unset( $scan['services'][ $called ] );
	}
	update_option( 'openplug_consent_found', $found, false );
	update_option( 'openplug_consent_scan', $scan, false );
	return true;
}

/**
 * Settles one thing from the page.
 */
function handle_settle() {
	settings()->verify( 'openplug_consent_settle' );
	// phpcs:disable WordPress.Security.NonceVerification -- Checked by verify().
	$what    = isset( $_POST['what'] ) ? sanitize_key( $_POST['what'] ) : '';
	$name    = isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
	$verdict = isset( $_POST['verdict'] ) ? sanitize_key( $_POST['verdict'] ) : '';
	// phpcs:enable
	History::quiet( 1 ); // One line, with the decision, instead of the lists it changes.
	$done = 'service' === $what ? take_off( $name ) : settle( $what, $name, $verdict );
	History::quiet( -1 );
	if ( $done ) {
		$undo = array(
			'what'   => $what,
			'name'   => $name,
			'is_for' => 'undecided',
		);
		'service' === $what || 'again' === $verdict ? History::way() : History::way( 'openplug-consent/decide', $undo, array(), array( $what . '-' . $name => $name ) );
		clear_caches();
	}
	$left = unsure_count();
	if ( 'again' === $verdict ) {
		$text = __( 'Back in the list of what to decide.', 'openplug-consent' );
	} else {
		/* translators: %s: address of a service, or name of a cookie. */
		$text = sprintf( 'necessary' === $verdict ? __( '%s: needed. It starts at once.', 'openplug-consent' ) : __( '%s: from now on it waits for a yes.', 'openplug-consent' ), name_of( $name ) );
	}
	if ( 'service' === $what ) {
		/* translators: %s: name of a service. */
		$text = sprintf( __( '%s is off the list and off your cookie page. If a page still has it, it waits all the same, and comes back here when somebody opens that page.', 'openplug-consent' ), $name );
	} elseif ( 'cookie' === $what && 'again' !== $verdict ) {
		/* translators: 1: name of a cookie, 2: purpose. */
		$text = sprintf( __( '%1$s: %2$s. It is in your cookie page.', 'openplug-consent' ), $name, isset( verdicts()[ $verdict ] ) ? verdicts()[ $verdict ][0] : '' );
	}
	$text = $done ? $text : __( 'This is not in the list any more. Scan the site again.', 'openplug-consent' );
	if ( wp_doing_ajax() ) {
		History::note_message( $text, settings()->url() );
		wp_send_json( array( 'success' => $done, 'data' => array( 'message' => $text, 'left' => $left ) ) );
	}
	settings()->finish( '', $text, $done ? 'success' : 'error' );
}
