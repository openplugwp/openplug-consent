<?php
/**
 * "Is it working?": looks at the site as a visitor does, says what is wrong, and solves it with a button.
 *
 * Once a week it does so alone. What it finds is on the page of the plugin, on Home, in the weekly summary and in
 * Site Health.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'openplug_consent_daily', __NAMESPACE__ . '\\look_every_week' );
add_action( 'openplug_consent_recheck', __NAMESPACE__ . '\\run_check' );
add_action( 'update_option_openplug_consent', __NAMESPACE__ . '\\after_change', 20, 2 );
add_action(
	'add_option_openplug_consent',
	static function ( $name, $new ) {
		after_change( array(), $new );
	},
	20,
	2
);
add_action( 'admin_post_openplug_consent_fix', __NAMESPACE__ . '\\handle_fix' );
add_action( 'admin_post_openplug_consent_check', __NAMESPACE__ . '\\handle_check' );
add_action( 'wp_ajax_openplug_consent_check', __NAMESPACE__ . '\\handle_check' );
add_action( 'wp_ajax_openplug_consent_seen', __NAMESPACE__ . '\\handle_seen' );
add_filter( 'openplug_weekly', __NAMESPACE__ . '\\weekly' );
add_filter( 'site_status_tests', __NAMESPACE__ . '\\register_health_test' );
add_action( 'admin_notices', __NAMESPACE__ . '\\print_notice' );

/**
 * Result of the last check.
 *
 * @return array time (0: never), sign (of the banner checked), why (when the page can't be read), missing (cache, page or
 *               empty), old (whether a cache gives an old banner), early (name => page, reason, from: server or
 *               browser), other (what we saw of another banner, or empty), refused (whether the choices can't be written
 *               down), stuck (whether there is no way to change one's mind), unlisted (page to read without the list, or
 *               0), browser (when the browser of the owner tried to look) and blind (whether it could not).
 */
function last_check() {
	$check = get_option( 'openplug_consent_check' );
	return ( is_array( $check ) ? $check : array() ) + array(
		'time'     => 0,
		'sign'     => '',
		'why'      => '',
		'missing'  => '',
		'old'      => false,
		'early'    => array(),
		'other'    => '',
		'refused'  => false,
		'stuck'    => false,
		'unlisted' => 0,
		'browser'  => 0,
		'blind'    => false,
	);
}

/**
 * Whether the last check is about the banner as it is now.
 *
 * @return bool
 */
function is_checked() {
	$check = last_check();
	return $check['time'] && sign() === $check['sign'];
}

/**
 * Whether the browser of the owner has looked after the last check of the server. The server reads the pages as they
 * leave: only a browser sees what a script does later. Until it has looked, we do not say that nothing starts.
 *
 * @return string yes, not (not yet), or blind (it can't look from here).
 */
function browser_looked() {
	$check = last_check();
	if ( '' === trial_url( 'check' ) ) {
		return 'blind';
	}
	if ( ! is_checked() || $check['browser'] < max( $check['time'], scan()['time'] ) ) {
		return 'not';
	}
	return $check['blind'] ? 'blind' : 'yes';
}

/**
 * Tells why the browser could not look, and what to do.
 *
 * @return string
 */
function explain_blind() {
	return __( 'We read the pages your server sends. What a script adds later is seen only by your browser, which can’t open your site from here: a security rule of the site, a page cache or another address stops it. To be sure, look at your site in a private window.', 'openplug-consent' );
}

/**
 * Why a service starts before the answer.
 *
 * @param string $name Service.
 * @return string never (an exception of the owner), signals (Google, by choice), known (they are not held back), or late.
 */
function reason( $name ) {
	$services = services();
	$pieces   = isset( $services[ $name ] ) ? array_map( 'strtolower', $services[ $name ][1] ) : array( strtolower( $name ) );
	foreach ( (array) settings()->get( 'never' ) as $exception ) {
		foreach ( $pieces as $piece ) {
			if ( '' !== $exception && ( false !== strpos( $piece, strtolower( $exception ) ) || false !== strpos( strtolower( $exception ), $piece ) ) ) {
				return 'never';
			}
		}
	}
	if ( 'signals' === settings()->get( 'google' ) && in_array( $name, google_tags(), true ) ) {
		return 'signals';
	}
	return settings()->get( 'known' ) ? 'late' : 'known';
}

/**
 * Looks at the site as a visitor, and remembers what it sees.
 *
 * @param array|null $early What the scan has just seen starting too early, to read no page twice. Name => page.
 * @return array See last_check().
 */
function run_check( $early = null ) {
	if ( ! settings()->get( 'on' ) ) {
		return last_check();
	}
	$last  = last_check();
	$check = array(
		'time'    => time(),
		'sign'    => sign(),
		'missing' => '',
		// What only the browser saw is not in what the server sends: it stays until the browser does not see it any more.
		'early'   => array_filter(
			$last['early'],
			static function ( $item ) {
				return isset( $item['from'] ) && 'browser' === $item['from'];
			}
		),
		'browser' => $last['browser'],
		'blind'   => $last['blind'],
	);
	foreach ( $check['early'] as $name => $item ) {
		$check['early'][ $name ]['reason'] = reason( $name );
	}
	$home = Visitor::open( home_url( '/' ) );
	if ( '' !== $home['problem'] ) {
		$check['why'] = Visitor::explain( $home );
		update_option( 'openplug_consent_check', $check, false );
		return last_check();
	}

	$has = static function ( $html ) {
		// Without quotes too: some plugins take them away.
		return preg_match( '/<dialog [^>]*data-sign="?([a-f0-9]{8})/', $html, $match ) ? $match[1] : ( false !== strpos( $html, 'openplug-consent-title' ) ? 'old' : '' );
	};
	$now = $has( $home['html'] );
	if ( sign() !== $now ) {
		// An address nobody has opened before: a cache can't have it.
		$fresh = Visitor::open( add_query_arg( 'openplug-look', wp_generate_password( 8, false ), home_url( '/' ) ) );
		if ( '' === $now ) {
			$check['missing'] = '' !== $has( $fresh['html'] ) ? 'cache' : 'page';
		} else {
			$check['old'] = sign() === $has( $fresh['html'] );
		}
		$home = '' === $fresh['problem'] && '' === $check['missing'] ? $fresh : $home;
	}

	// The home, and where something is known to be.
	$memory = read_page( $home, array() );
	$pages  = array();
	if ( ! is_array( $early ) ) {
		$early = array();
		$pages = array_merge( wp_list_pluck( $last['early'], 'page' ), wp_list_pluck( scan()['services'], 1 ) );
	}
	foreach ( array_slice( array_diff( array_unique( $pages ), array( home_url( '/' ), $home['url'], '' ) ), 0, 3 ) as $url ) {
		$page   = Visitor::open( $url );
		$memory = '' === $page['problem'] ? read_page( $page, $memory ) : $memory;
	}
	foreach ( $memory['early'] + $early as $name => $page ) {
		$check['early'][ $name ] = array(
			'page'   => $page,
			'reason' => reason( $name ),
			'from'   => 'server',
		);
	}
	$check['other'] = other_banner( $home['html'] );

	if ( settings()->get( 'record' ) ) {
		$answer           = Visitor::open( rest_url( 'openplug-consent/v1/record' ) );
		$check['refused'] = in_array( $answer['status'], array( 401, 403 ), true );
	}
	$check['stuck'] = ! settings()->get( 'reopen' ) && ! preg_match( '/data-openplug-consent-open|href=["\'][^"\']*#cookies["\']/', $home['html'] ) && ! has_button_somewhere();
	$page           = policy_page();
	if ( $page && ! shows_list( $page ) ) {
		$check['unlisted'] = $page;
	}
	update_option( 'openplug_consent_check', $check, false );
	wp_clear_scheduled_hook( 'openplug_consent_recheck' );
	return last_check();
}

/**
 * Looks for the cookie banner of somebody else: the address of its script, or the names it gives to its box. A link
 * to a page that speaks of cookies, or to a policy kept elsewhere, is not a banner.
 *
 * @param string $html Page.
 * @return string What gave it away, or empty.
 */
function other_banner( $html ) {
	$scripts = '~/plugins/(?:cookie-law-info|webtoffee-gdpr-cookie-consent|complianz-gdpr|borlabs-cookie|gdpr-cookie-compliance|cookie-notice|real-cookie-banner|iubenda-cookie-law-solution|cookiebot|uk-cookie-consent)[^/]*/|cdn-cookieyes\.com/|iubenda\.com/(?:cs/|cookie[_-]solution/|widgets/)|cs\.iubenda\.com/|consent\.cookiebot\.(?:com|eu)/|cdn\.cookielaw\.org/|app\.termly\.io/|usercentrics\.eu/|sdk\.privacy-center\.org/|static\.axept\.io/|cmp\.osano\.com/|cookie-script\.com/s/|/(?:tarteaucitron|klaro|cookieconsent)(?:[.-][a-z0-9.-]+)?\.js~i';
	$names   = '~^(?:cookie-law-info-bar|cky-consent-container|cmplz-cookiebanner(?:-container)?|iubenda-cs-banner|CybotCookiebotDialog|BorlabsCookieBox|onetrust-(?:consent-sdk|banner-sdk)|moove_gdpr_cookie_info_bar|cookie-notice-(?:hidden|visible|container)|usercentrics-root|didomi-host|axeptio_overlay|tarteaucitronRoot|osano-cm-window|cc-window|cookiescript_injected)$~i';
	$head    = '';
	$other   = '';
	hold_back(
		$html,
		$head,
		static function ( $tag, $text ) use ( &$other, $scripts, $names ) {
			if ( '' !== $other ) {
				return;
			}
			$attributes = attributes( $text );
			if ( 'script' === $tag && isset( $attributes['src'] ) && preg_match( $scripts, $attributes['src'][0] ) ) {
				$other = preg_replace( '~^(?:https?:)?//|[?#].*$~i', '', $attributes['src'][0] );
			}
			foreach ( array( 'id', 'class' ) as $place ) {
				foreach ( 'script' !== $tag && isset( $attributes[ $place ] ) ? preg_split( '/\s+/', $attributes[ $place ][0] ) : array() as $name ) {
					if ( '' === $other && preg_match( $names, $name ) ) {
						$other = $name;
					}
				}
			}
		},
		true
	);
	return substr( $other, 0, 200 );
}

/**
 * Whether a published page has the button that opens the banner again.
 *
 * @return bool
 */
function has_button_somewhere() {
	global $wpdb;
	return (bool) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND ( post_content LIKE '%[openplug\_consent\_button%' OR post_content LIKE '%#cookies\"%' ) LIMIT 1" ); // phpcs:ignore WordPress.DB
}

/**
 * Checks again soon after a change, and clears the page caches, which would go on giving the old banner.
 *
 * @param mixed $old Settings before.
 * @param mixed $new Settings now.
 */
function after_change( $old, $new ) {
	$ours = static function ( $values ) {
		$values = (array) $values;
		unset( $values['_setup'], $values['_draft'], $values['place'], $values['needed'], $values['keep'], $values['ignored'] );
		return $values;
	};
	if ( $ours( $old ) == $ours( $new ) || ( empty( $new['on'] ) && empty( $old['on'] ) ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- The order and the kind of the values do not matter.
		return;
	}
	if ( isset( $old['covers'] ) && 1 === (int) $old['covers'] && empty( $new['covers'] ) ) {
		delete_covers();
	}
	clear_caches();
	if ( ! empty( $new['on'] ) && ! wp_next_scheduled( 'openplug_consent_recheck' ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'openplug_consent_recheck' );
	}
}

/**
 * Clears the page caches that say how to do it.
 */
function clear_caches() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	foreach ( array( '\\OpenPlug\\Cache\\purge_all', 'wp_cache_clear_cache', 'w3tc_flush_all', 'rocket_clean_domain', 'wpfc_clear_all_cache', 'sg_cachepress_purge_cache', 'wphb_clear_page_cache' ) as $function ) {
		if ( function_exists( $function ) ) {
			call_user_func( $function );
		}
	}
	foreach ( array( 'cache_enabler_clear_complete_cache', 'litespeed_purge_all', 'breeze_clear_all_cache', 'wphb_clear_page_cache' ) as $action ) {
		do_action( $action ); // phpcs:ignore WordPress.NamingConventions -- Actions the page caches listen to.
	}

	/**
	 * Fires when the banner has changed and the pages kept by a cache are old. For caches we do not know.
	 */
	do_action( 'openplug_consent_clear_caches' );
}

/**
 * Once a week, looks at the whole site again.
 */
function look_every_week() {
	$scan = scan();
	if ( settings()->get( 'on' ) && $scan['time'] < time() - WEEK_IN_SECONDS + HOUR_IN_SECONDS && 'running' !== visitor()->work()['state'] ) {
		visitor()->start( 'week' );
	}
}

/**
 * Address of our page. The weekly summary asks for it where the dashboard is not loaded.
 *
 * @param string $tab  Tab.
 * @param array  $args More of the address.
 * @return string
 */
function page_url( $tab = '', array $args = array() ) {
	return add_query_arg( array( 'page' => 'openplug-consent' ) + ( '' !== $tab ? array( 'tab' => $tab ) : array() ) + $args, admin_url( 'admin.php' ) );
}

/**
 * Address that solves a problem. It works from Home too.
 *
 * @param string $what See handle_fix().
 * @return string
 */
function fix_url( $what ) {
	return add_query_arg(
		array(
			'action'   => 'openplug_consent_fix',
			'what'     => $what,
			'_wpnonce' => wp_create_nonce( 'openplug_consent_fix' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Everything that is wrong, the worst first.
 *
 * @return array[] Each with type (error, warning or minor), name, text, url and link.
 */
function problems() {
	if ( ! settings()->get( 'on' ) ) {
		return array();
	}
	$check    = last_check();
	$again    = fix_url( 'check' );
	$problems = array();
	$add      = static function ( $type, $name, $text, $url, $link ) use ( &$problems ) {
		$problems[] = compact( 'type', 'name', 'text', 'url', 'link' );
	};

	if ( is_checked() ) {
		if ( 'cache' === $check['missing'] ) {
			$add( 'error', __( 'Visitors get pages without the banner', 'openplug-consent' ), __( 'A page cache still gives the pages made before you turned the banner on. If the button is not enough, clear the cache from the panel of your hosting too.', 'openplug-consent' ), fix_url( 'cache' ), __( 'Clear the page cache', 'openplug-consent' ) );
		} elseif ( 'page' === $check['missing'] ) {
			$add( 'error', __( 'The banner does not appear on your home page', 'openplug-consent' ), __( 'Your theme, or a page such as “coming soon”, does not print what plugins add at the end of the page. Who made the theme can solve it: it has to call wp_footer().', 'openplug-consent' ), $again, __( 'Check again', 'openplug-consent' ) );
		} elseif ( $check['old'] ) {
			$add( 'warning', __( 'Visitors still see the banner as it was before', 'openplug-consent' ), __( 'A page cache gives pages made before your last change. If the button is not enough, clear the cache from the panel of your hosting too.', 'openplug-consent' ), fix_url( 'cache' ), __( 'Clear the page cache', 'openplug-consent' ) );
		}
		$early = early();
		if ( $early['late'] ) {
			/* translators: %s: names of services. */
			$add( 'error', sprintf( __( 'It starts before the yes: %s', 'openplug-consent' ), implode( ', ', $early['late'] ) ), __( 'Another plugin adds it where OPConsent can’t hold it back, often one that joins or delays scripts. Turn that off for this service, then check again.', 'openplug-consent' ), $again, __( 'Check again', 'openplug-consent' ) );
		}
		if ( $early['script'] ) {
			/* translators: %s: names of services. */
			$add( 'error', sprintf( __( 'It starts before the yes: %s', 'openplug-consent' ), implode( ', ', $early['script'] ) ), __( 'A script of your site calls it by itself, where OPConsent can’t hold it back. Look for this service in the settings of your theme and of your plugins, or ask who made the site, and turn it off there. Then check again.', 'openplug-consent' ), $again, __( 'Check again', 'openplug-consent' ) );
		}
		if ( $early['known'] ) {
			/* translators: %s: names of services. */
			$add( 'error', sprintf( __( 'It starts before the yes: %s', 'openplug-consent' ), implode( ', ', $early['known'] ) ), __( 'The known services are not held back, because that setting is off.', 'openplug-consent' ), fix_url( 'known' ), __( 'Hold them back', 'openplug-consent' ) );
		}
		if ( $early['never'] ) {
			/* translators: %s: names of services. */
			$add( 'minor', sprintf( __( 'It starts before the yes, because you said so: %s', 'openplug-consent' ), implode( ', ', $early['never'] ) ), __( 'It is among those never to hold back. Right only if the site can’t work without it.', 'openplug-consent' ), fix_url( 'never' ), __( 'Hold it back', 'openplug-consent' ) );
		}
		if ( other_banner_seen() ) {
			$add( 'warning', __( 'There seems to be another cookie banner on your site', 'openplug-consent' ), __( 'If so, visitors are asked twice, and the two may not agree. Keep one of them.', 'openplug-consent' ), page_url() . '#openplug-consent-other', __( 'See what it is', 'openplug-consent' ) );
		}
		if ( $check['refused'] ) {
			$add( 'warning', __( 'The choices are not written down', 'openplug-consent' ), __( 'Something on your site, often a security plugin, does not let visitors use the address where the choices are saved. Allow “openplug-consent” in its settings for the REST API. The banner works all the same.', 'openplug-consent' ), $again, __( 'Check again', 'openplug-consent' ) );
		}
		if ( $check['stuck'] ) {
			$add( 'warning', __( 'Visitors can’t change their mind', 'openplug-consent' ), __( 'The button that opens the banner again is off, and no page has one.', 'openplug-consent' ), fix_url( 'reopen' ), __( 'Show the button', 'openplug-consent' ) );
		}
		if ( '' !== $check['why'] ) {
			$add( 'warning', __( 'We could not look at your site', 'openplug-consent' ), $check['why'] . ' ' . __( 'The banner may work all the same: look at your site in a private window.', 'openplug-consent' ), $again, __( 'Try again', 'openplug-consent' ) );
		}
	}
	if ( ! policy_page() ) {
		$add( 'warning', __( 'There is no page to read before choosing', 'openplug-consent' ), __( 'Visitors must be able to read what they agree to. We make a page with the list of what your site uses, always up to date. If you have a cookie policy already, choose it in the settings.', 'openplug-consent' ), fix_url( 'page' ), __( 'Make the page', 'openplug-consent' ) );
	}
	if ( is_checked() && page_without_list() ) {
		$add( 'minor', __( 'Your page does not show the list of services', 'openplug-consent' ), __( 'Visitors read there what they agree to. The list has every service, its purpose and its cookies, and stays up to date by itself.', 'openplug-consent' ), page_url() . '#openplug-consent-list', __( 'Add the list', 'openplug-consent' ) );
	}
	$count = unsure_count();
	if ( $count ) {
		/* translators: %s: number of things. */
		$add( 'warning', sprintf( _n( '%s thing to decide', '%s things to decide', $count, 'openplug-consent' ), number_format_i18n( $count ) ), __( 'Your site uses something we don’t know. Until you say what it is, it starts at once.', 'openplug-consent' ), page_url() . '#openplug-consent-unsure', __( 'Decide', 'openplug-consent' ) );
	}
	foreach ( languages_without_words() as $name ) {
		/* translators: %s: name of a language. */
		$add( 'warning', sprintf( __( 'The banner has no words in this language: %s', 'openplug-consent' ), $name ), __( 'There is no ready text for it, so visitors read English. Write yours: it takes a minute.', 'openplug-consent' ), page_url( 'banner' ) . '#openplug-group-words', __( 'Write the words', 'openplug-consent' ) );
	}
	$problems = array_merge( $problems, broken_rules() );
	$weight   = array(
		'error'   => 0,
		'warning' => 1,
		'minor'   => 2,
	);
	$order    = array_keys( $problems );
	usort(
		$order,
		static function ( $a, $b ) use ( $problems, $weight ) {
			$first = $weight[ $problems[ $a ]['type'] ] <=> $weight[ $problems[ $b ]['type'] ];
			return $first ? $first : $a <=> $b;
		}
	);
	return array_map(
		static function ( $place ) use ( $problems ) {
			return $problems[ $place ];
		},
		$order
	);
}

/**
 * What we saw of another cookie banner, unless the owner said that it is not one.
 *
 * @return string
 */
function other_banner_seen() {
	$other = (string) last_check()['other'];
	return in_array( 'banner ' . $other, (array) settings()->get( 'ignored' ), true ) ? '' : $other;
}

/**
 * The page to read, when it lacks the list and the owner did not say that it is fine so.
 *
 * @return int 0 when there is nothing to say.
 */
function page_without_list() {
	$page = (int) last_check()['unlisted'];
	return $page && policy_page() === $page && ! in_array( 'list ' . $page, (array) settings()->get( 'ignored' ), true ) ? $page : 0;
}

/**
 * Services that start before the answer, by reason. "script": only the browser saw them, so a script calls them.
 *
 * @return array{late:string[],script:string[],known:string[],never:string[],signals:string[]}
 */
function early() {
	$early = array_fill_keys( array( 'late', 'script', 'known', 'never', 'signals' ), array() );
	foreach ( last_check()['early'] as $name => $item ) {
		$early[ 'late' === $item['reason'] && isset( $item['from'] ) && 'browser' === $item['from'] ? 'script' : $item['reason'] ][] = $name;
	}
	return $early;
}

/**
 * How things are, for the page and for Home.
 *
 * @return array state, title, text, number, label, todo and main (button that solves what the title says: address, words).
 */
function overview() {
	global $wpdb;
	$now = array(
		'state'  => 'good',
		'title'  => __( 'The banner is on', 'openplug-consent' ),
		'text'   => '',
		'number' => '',
		'label'  => '',
		'todo'   => array(),
		'main'   => null,
	);
	if ( ! settings()->get( 'on' ) ) {
		$held         = array_intersect_key( found(), held_services() );
		$now['state'] = $held ? 'warning' : 'off';
		$now['title'] = __( 'The banner is off', 'openplug-consent' );
		$now['text']  = $held
			/* translators: %s: names of services. */
			? sprintf( __( 'Nobody is asked, and these start at once: %s.', 'openplug-consent' ), implode( ', ', array_keys( $held ) ) )
			: __( 'Nobody is asked, and every script runs at once.', 'openplug-consent' );
		$now['main']  = array( page_url( '', array( 'setup' => 'scan' ) ), __( 'Set it up in four steps', 'openplug-consent' ) );
		$now['todo']  = array(
			array(
				'state'  => $now['state'],
				'title'  => $now['title'],
				'text'   => $now['text'],
				'url'    => $now['main'][0],
				'button' => __( 'Set it up', 'openplug-consent' ),
			),
		);
		return $now;
	}
	if ( settings()->get( 'record' ) ) {
		$now['number'] = number_format_i18n( choices_since( 30 ) );
		$now['label']  = __( 'choices in 30 days', 'openplug-consent' );
	}
	$problems = problems();
	$types    = wp_list_pluck( $problems, 'type' );
	$early    = early();
	if ( ! is_checked() ) {
		$now['state'] = 'warning';
		$now['title'] = __( 'The banner is on, not checked yet', 'openplug-consent' );
		$now['text']  = __( 'We open your site as a visitor and see whether anything starts before the yes. It takes a few seconds.', 'openplug-consent' );
		$now['main']  = array( fix_url( 'check' ), __( 'Check now', 'openplug-consent' ) );
	} elseif ( '' !== last_check()['why'] ) {
		$now['state'] = 'warning';
		$now['title'] = __( 'The banner is on, but we could not look at it', 'openplug-consent' );
	} elseif ( ! array_filter( array_diff_key( $early, array( 'signals' => 1 ) ) ) && ! last_check()['missing'] ) {
		$looked = browser_looked();
		if ( 'yes' === $looked ) {
			$now['title'] = __( 'The banner is on, and nothing we know starts before the yes', 'openplug-consent' );
		} else {
			$now['title'] = __( 'The banner is on, and the pages your server sends are fine', 'openplug-consent' );
			$now['text']  = 'blind' === $looked ? explain_blind() : __( 'Open the page of the plugin: your browser looks at the site too, and sees what a script adds by itself.', 'openplug-consent' );
		}
		if ( $early['signals'] ) {
			$now['title'] = __( 'The banner is on', 'openplug-consent' );
			$now['text']  = __( 'Google’s tags run at once, without cookies, because you chose so.', 'openplug-consent' ) . ' ' . ( 'yes' === $looked ? __( 'The rest waits for the yes.', 'openplug-consent' ) : $now['text'] );
		}
	}
	foreach ( array( 'error' => 'bad', 'warning' => 'warning' ) as $type => $state ) {
		$place = array_search( $type, $types, true );
		if ( false !== $place && ( 'error' === $type || is_checked() ) ) {
			$now['state'] = $state;
			$now['title'] = 'bad' === $state || '' !== last_check()['why'] ? $problems[ $place ]['name'] : __( 'The banner is on, with something to finish', 'openplug-consent' );
			$now['main']  = array( $problems[ $place ]['url'], $problems[ $place ]['link'] );
			break;
		}
	}
	foreach ( $problems as $problem ) {
		$now['todo'][] = array(
			'state'  => 'error' === $problem['type'] ? 'bad' : ( 'minor' === $problem['type'] ? 'off' : 'warning' ),
			'title'  => $problem['name'],
			'text'   => $problem['text'],
			'url'    => $problem['url'],
			'button' => $problem['link'],
		);
	}
	return $now;
}

/**
 * Solves one problem, then looks again whether it is solved.
 */
function handle_fix() {
	settings()->verify( 'openplug_consent_fix' );
	$what   = isset( $_GET['what'] ) ? sanitize_key( $_GET['what'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Checked by verify().
	$done   = '';
	$change = array();
	switch ( $what ) {
		case 'cache':
			clear_caches();
			$done = __( 'The page cache was cleared.', 'openplug-consent' );
			break;
		case 'known':
			$change = array( 'known' => 1 );
			$done   = __( 'The known services now wait for a yes.', 'openplug-consent' );
			break;
		case 'never':
			$early  = early()['never'];
			$change = array(
				'never' => array_values(
					array_filter(
						(array) settings()->get( 'never' ),
						static function ( $exception ) use ( $early ) {
							foreach ( $early as $name ) {
								foreach ( isset( services()[ $name ] ) ? services()[ $name ][1] : array( $name ) as $piece ) {
									if ( false !== stripos( $piece, $exception ) || false !== stripos( $exception, $piece ) ) {
										return false;
									}
								}
							}
							return true;
						}
					)
				),
			);
			$done   = __( 'From now on it waits for a yes.', 'openplug-consent' );
			break;
		case 'reopen':
			$change = array( 'reopen' => 1 );
			$done   = __( 'The button to change one’s mind is on every page.', 'openplug-consent' );
			break;
		case 'days':
		case 'gpc':
			$change = array_intersect_key( place_settings( settings()->get( 'place' ) ), array( $what => 1 ) );
			$done   = __( 'The setting now follows the rules of your country.', 'openplug-consent' );
			break;
		case 'page':
			$page = make_page();
			if ( is_wp_error( $page ) ) {
				settings()->finish( '', $page->get_error_message(), 'error' );
			}
			History::way();
			/* translators: %s: title of a page. */
			$done = sprintf( __( 'The page “%s” is on your site, and the banner links to it. The list in it is always up to date.', 'openplug-consent' ), get_the_title( $page ) );
			break;
		case 'other':
			$other = other_banner_seen();
			if ( '' !== $other ) {
				$change = array( 'ignored' => array_merge( (array) settings()->get( 'ignored' ), array( 'banner ' . $other ) ) );
			}
			$done = __( 'We will not speak of it again. If another banner shows up, we will tell you.', 'openplug-consent' );
			break;
		case 'nolist':
			$page = page_without_list();
			if ( $page ) {
				$change = array( 'ignored' => array_merge( (array) settings()->get( 'ignored' ), array( 'list ' . $page ) ) );
			}
			$done = __( 'Fine: your page stays as it is.', 'openplug-consent' );
			break;
		case 'list':
			$page = page_without_list();
			if ( ! $page || ! add_list( $page ) ) {
				settings()->finish( '', __( 'We could not add the list, so your page is as it was. It may be made with a page builder: open the page there, and paste the code you find here below.', 'openplug-consent' ), 'error' );
			}
			History::way();
			/* translators: %s: title of a page. */
			$done = sprintf( __( 'The list is at the end of “%s”.', 'openplug-consent' ), get_the_title( $page ) );
			break;
		case 'covers':
			$change = array( 'covers' => 1 );
			$done   = __( 'The pictures arrive in a few minutes, and are shown in the place of the videos that wait.', 'openplug-consent' );
			break;
		case 'nocovers':
			$change = array( 'covers' => 0 );
			$done   = __( 'Fine: visitors see a drawing. You can change it in the Banner tab.', 'openplug-consent' );
			break;
		case 'check':
			break;
		default:
			settings()->finish( '' );
	}
	if ( $change ) {
		settings()->update( $change );
	}
	$check = run_check();
	if ( 'check' === $what ) {
		$bad = array_diff( wp_list_pluck( problems(), 'type' ), array( 'minor' ) );
		if ( ! $bad ) {
			settings()->finish( '', server_is_fine(), 'info' );
		}
		settings()->finish( '', '' !== $check['why'] ? $check['why'] : __( 'Checked. What is left to do is here below.', 'openplug-consent' ), 'warning' );
	}
	if ( 'cache' === $what && ( 'cache' === $check['missing'] || $check['old'] ) ) {
		settings()->finish( '', __( 'We asked to clear the page cache, but your site still gives the old pages. Clear it from its own page or from the panel of your hosting, then check again.', 'openplug-consent' ), 'warning' );
	}
	settings()->finish( '', $done );
}

/**
 * What to say when the server has found nothing and the browser has not looked yet.
 *
 * @return string
 */
function server_is_fine() {
	return '' === trial_url( 'check' ) ? __( 'The pages your server sends are fine.', 'openplug-consent' ) : __( 'The pages your server sends are fine. Now we look with your browser too: how it went is written here below.', 'openplug-consent' );
}

/**
 * Checks while the page is open, without leaving it.
 */
function handle_check() {
	settings()->verify( 'openplug_consent_check' );
	run_check();
	wp_doing_ajax() ? wp_send_json_success() : settings()->finish( '' );
}

/**
 * Takes what the browser of the owner saw: the home page opened as somebody new, and every address it asked for.
 * This way we also see what a script adds by itself.
 */
function handle_seen() {
	settings()->verify( 'openplug_consent_check' );
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by verify(); only read as addresses, below.
	$seen  = isset( $_POST['seen'] ) && is_string( $_POST['seen'] ) ? json_decode( wp_unslash( $_POST['seen'] ), true ) : null;
	$check = last_check();
	$scan  = scan();
	if ( ! is_array( $seen ) ) {
		wp_send_json_error();
	}
	$before = array( overview(), unsure_count(), $scan['cookies'] );
	$memory = array(
		'services' => array(),
		'needed'   => array(),
		'unsure'   => $scan['unsure'],
		'cookies'  => array(),
		'early'    => array(),
	);
	foreach ( array_slice( isset( $seen['asked'] ) && is_array( $seen['asked'] ) ? $seen['asked'] : array(), 0, 300 ) as $item ) {
		$url = isset( $item[0] ) && is_string( $item[0] ) ? esc_url_raw( substr( $item[0], 0, 500 ) ) : '';
		if ( '' === other_host( $url ) ) {
			continue;
		}
		$after = note( $memory, $url, 'browser', home_url( '/' ), false );
		// A picture or a letter from elsewhere is not a service: only what can run, or answers to what runs.
		if ( in_array( isset( $item[1] ) ? $item[1] : '', array( 'script', 'iframe', 'embed', 'object', 'beacon', 'fetch', 'xmlhttprequest' ), true ) || $after['early'] !== $memory['early'] ) {
			$memory = $after;
		}
	}
	foreach ( array_slice( isset( $seen['cookies'] ) && is_array( $seen['cookies'] ) ? $seen['cookies'] : array(), 0, 100 ) as $name ) {
		$name = is_string( $name ) ? sanitize_text_field( substr( $name, 0, 100 ) ) : '';
		// Those of who logs in are not of the visitors.
		if ( '' !== $name && ! preg_match( '/^(?:wordpress_|wp-settings|wp-saving|openplug_consent)/', $name ) && ! isset( $scan['cookies'][ $name ] ) ) {
			$scan['cookies'][ $name ] = array(
				'from' => 'browser',
				'days' => 0,
				'page' => '',
			);
		}
	}
	$scan['unsure'] = $memory['unsure'];
	update_option( 'openplug_consent_scan', $scan, false );
	if ( settings()->get( 'on' ) ) {
		// The time is always written: a look that failed must not start again by itself.
		$check['browser'] = time();
		$check['blind']   = empty( $seen['banner'] );
		if ( ! $check['blind'] ) {
			// This look counts, and not those before.
			foreach ( $check['early'] as $name => $item ) {
				if ( isset( $item['from'] ) && 'browser' === $item['from'] ) {
					unset( $check['early'][ $name ] );
				}
			}
			foreach ( $memory['early'] as $name => $page ) {
				$check['early'] += array(
					$name => array(
						'page'   => $page,
						'reason' => reason( $name ),
						'from'   => 'browser',
					),
				);
			}
		}
		update_option( 'openplug_consent_check', $check, false );
	}
	$now = overview();
	wp_send_json_success(
		array(
			'changed' => array( $now, unsure_count(), scan()['cookies'] ) !== $before,
			'title'   => $now['title'],
		)
	);
}

/**
 * How many choices visitors made lately.
 *
 * @param int $days Days.
 * @return int
 */
function choices_since( $days ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created > %s', table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB
}

/**
 * Adds a few lines to the weekly summary of the suite.
 *
 * @param array $parts Parts.
 * @return array
 */
function weekly( $parts ) {
	if ( ! settings()->get( 'on' ) ) {
		return $parts;
	}
	$lines = array();
	$new   = array_keys(
		array_filter(
			scan()['new'],
			static function ( $time ) {
				return $time > time() - WEEK_IN_SECONDS;
			}
		)
	);
	foreach ( problems() as $problem ) {
		if ( 'minor' !== $problem['type'] ) {
			$lines[] = $problem['name'] . '. ' . $problem['text'];
		}
	}
	if ( $new ) {
		/* translators: %s: names of services. */
		$lines[] = sprintf( __( 'New on your site: %s. It waits for a yes, and it is in your cookie page already.', 'openplug-consent' ), implode( ', ', $new ) );
	}
	$choices = settings()->get( 'record' ) ? choices_since( 7 ) : 0;
	if ( $choices ) {
		/* translators: %s: number of visitors. */
		$lines[] = sprintf( _n( '%s visitor made a choice.', '%s visitors made a choice.', $choices, 'openplug-consent' ), number_format_i18n( $choices ) );
	}
	if ( $lines && is_checked() && '' === last_check()['why'] && ! array_filter( early() ) && ! last_check()['missing'] ) {
		$lines[] = 'yes' === browser_looked() ? __( 'We looked at your site as a visitor: nothing we know starts before the yes.', 'openplug-consent' ) : __( 'We read the pages your server sends: nothing we know starts before the yes. Open the page of the plugin now and then: your browser sees what a script adds by itself.', 'openplug-consent' );
	}
	$parts['openplug-consent'] = array(
		'name'       => __( 'Cookie consent', 'openplug-consent' ),
		'url'        => page_url(),
		'capability' => 'manage_options',
		'lines'      => $lines,
	);
	return $parts;
}

/**
 * Tells on the Dashboard when visitors are not asked as they should. It goes away when it is solved.
 */
function print_notice() {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	foreach ( wp_list_filter( problems(), array( 'type' => 'error' ) ) as $problem ) {
		printf( '<div class="notice notice-error"><p><strong>%s</strong><br>%s <a href="%s">%s</a></p></div>', esc_html( $problem['name'] ), esc_html( $problem['text'] ), esc_url( $problem['url'] ), esc_html( $problem['link'] ) );
	}
}

/**
 * Adds a test to Site Health.
 *
 * @param array $tests Tests.
 * @return array
 */
function register_health_test( $tests ) {
	$tests['direct']['openplug_consent'] = array(
		'label' => __( 'Cookie consent', 'openplug-consent' ),
		'test'  => __NAMESPACE__ . '\\health_test',
	);
	return $tests;
}

/**
 * Test of Site Health.
 *
 * @return array
 */
function health_test() {
	$problems = array_values(
		array_filter(
			problems(),
			static function ( $problem ) {
				return 'minor' !== $problem['type'];
			}
		)
	);
	$text     = settings()->get( 'on' ) ? __( 'Nothing to do.', 'openplug-consent' ) : __( 'The banner is off, so there is nothing to check.', 'openplug-consent' );
	$result   = array(
		'label'       => __( 'The cookie banner works', 'openplug-consent' ),
		'status'      => 'good',
		'badge'       => array(
			'label' => __( 'Privacy', 'openplug-consent' ),
			'color' => 'blue',
		),
		'description' => '<p>' . esc_html( $text ) . '</p>',
		'actions'     => '',
		'test'        => 'openplug_consent',
	);
	if ( ! settings()->get( 'on' ) ) {
		$result['label'] = __( 'The cookie banner is off', 'openplug-consent' );
	} elseif ( $problems ) {
		$result['label']       = $problems[0]['name'];
		$result['status']      = 'error' === $problems[0]['type'] ? 'critical' : 'recommended';
		$result['description'] = '<p>' . esc_html( $problems[0]['text'] ) . '</p>';
		$result['actions']     = '<p><a href="' . esc_url( $problems[0]['url'] ) . '">' . esc_html( $problems[0]['link'] ) . '</a></p>';
	} elseif ( is_checked() && 'yes' !== browser_looked() ) {
		$now                   = overview();
		$result['label']       = $now['title'];
		$result['description'] = '<p>' . esc_html( $now['text'] ) . '</p>';
		$result['actions']     = '<p><a href="' . esc_url( page_url() ) . '">' . esc_html__( 'Open Cookie consent', 'openplug-consent' ) . '</a></p>';
	} elseif ( ! is_checked() ) {
		$result['label']       = __( 'The cookie banner is on, not checked yet', 'openplug-consent' );
		$result['description'] = '<p>' . esc_html__( 'It is checked by itself every week. You can do it now from its page.', 'openplug-consent' ) . '</p>';
		$result['actions']     = '<p><a href="' . esc_url( page_url() ) . '">' . esc_html__( 'Check now', 'openplug-consent' ) . '</a></p>';
	}
	return $result;
}
