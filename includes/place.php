<?php
/**
 * The rules that follow from where the site is based, in plain words, and the page that visitors read.
 *
 * Who visits is never located: everybody is asked first, wherever they are. What changes is for how long the answer
 * counts and whether the signal of the browser is a no. We say what we know, and never that a site is compliant.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Places with rules of their own.
 *
 * @return array Code => name.
 */
function places() {
	return array(
		'it'    => __( 'Italy', 'openplug-consent' ),
		'fr'    => __( 'France', 'openplug-consent' ),
		'es'    => __( 'Spain', 'openplug-consent' ),
		'eu'    => __( 'Another country of the European Union', 'openplug-consent' ),
		'uk'    => __( 'United Kingdom', 'openplug-consent' ),
		'us'    => __( 'United States', 'openplug-consent' ),
		'other' => __( 'Somewhere else', 'openplug-consent' ),
	);
}

/**
 * What changes with the place, in plain words. What is the same everywhere is not repeated here.
 *
 * @param string $place Code.
 * @return string[]
 */
function place_rules( $place ) {
	$rules = array(
		'it' => array(
			__( 'Who said no is not asked again for at least 6 months, as the Italian authority says.', 'openplug-consent' ),
			__( 'The X at the top closes the banner and means no.', 'openplug-consent' ),
		),
		'fr' => array( __( 'The answer is remembered for at least 6 months, as the French authority suggests.', 'openplug-consent' ) ),
		'es' => array( __( 'Visitors are asked again well before 2 years, the longest time the Spanish authority suggests.', 'openplug-consent' ) ),
		'eu' => array( __( 'The answer is remembered for 6 months, a time that several European authorities suggest.', 'openplug-consent' ) ),
		'uk' => array( __( 'Statistics wait for a yes too. British law has a few narrow exceptions: we do not use them.', 'openplug-consent' ) ),
		'us' => array( __( 'Browsers that say “do not sell or share my data” count as a no: several states, such as California, ask for it.', 'openplug-consent' ) ),
	);
	return isset( $rules[ $place ] ) ? $rules[ $place ] : array( __( 'We follow the strictest rules we know, those of Europe: ask first, and take a no as easily as a yes.', 'openplug-consent' ) );
}

/**
 * Settings that follow from the place. What is already stricter stays.
 *
 * @param string $place Code.
 * @return array
 */
function place_settings( $place ) {
	return array(
		'days' => max( 180, (int) settings()->get( 'days' ) ),
		'gpc'  => 'us' === $place ? 1 : (int) settings()->get( 'gpc' ),
	);
}

/**
 * Guesses where the site is based, from its time zone and its language. Only to choose the first answer.
 *
 * @return string Code, or empty when nothing says it: who owns the site must choose.
 */
function guess_place() {
	$zone  = (string) get_option( 'timezone_string' );
	$zones = array(
		'Europe/Rome'     => 'it',
		'Europe/Paris'    => 'fr',
		'Europe/Madrid'   => 'es',
		'Atlantic/Canary' => 'es',
		'Europe/London'   => 'uk',
		'Pacific/Honolulu' => 'us',
	);
	if ( isset( $zones[ $zone ] ) ) {
		return $zones[ $zone ];
	}
	if ( preg_match( '~^America/(?:New_York|Chicago|Denver|Los_Angeles|Phoenix|Anchorage|Detroit|Boise|Juneau|Indiana/|Kentucky/|North_Dakota/)~', $zone ) ) {
		return 'us';
	}
	if ( preg_match( '~^Europe/(?:Amsterdam|Athens|Berlin|Bratislava|Brussels|Bucharest|Budapest|Copenhagen|Dublin|Helsinki|Lisbon|Ljubljana|Luxembourg|Malta|Prague|Riga|Sofia|Stockholm|Tallinn|Vienna|Vilnius|Warsaw|Zagreb)$|^Asia/Nicosia$~', $zone ) ) {
		return 'eu';
	}
	if ( preg_match( '~^(?!Etc/)[A-Za-z]+/~', $zone ) ) {
		return 'other'; // A city, but none of those above.
	}
	$locales = array(
		'it_IT' => 'it',
		'fr_FR' => 'fr',
		'es_ES' => 'es',
		'en_GB' => 'uk',
	);
	$locale  = get_locale();
	if ( isset( $locales[ $locale ] ) ) {
		return $locales[ $locale ];
	}
	// English is the language WordPress starts with, so it says nothing.
	return preg_match( '/^(?:de_DE|de_AT|nl_NL|nl_BE|fr_BE|pt_PT|pl_PL|cs_CZ|sk_SK|sl_SI|hr|hu_HU|ro_RO|bg_BG|el|da_DK|sv_SE|fi|et|lv|lt_LT|ca)/', $locale ) ? 'eu' : '';
}

/**
 * Settings that go against the rules of the place chosen.
 *
 * @return array[] See problems().
 */
function broken_rules() {
	$place  = settings()->get( 'place' );
	$broken = array();
	if ( in_array( $place, array( 'it', 'fr' ), true ) && (int) settings()->get( 'days' ) < 180 ) {
		$broken[] = array(
			'type' => 'it' === $place ? 'warning' : 'minor',
			'name' => __( 'Visitors are asked again too soon', 'openplug-consent' ),
			'text' => 'it' === $place ? __( 'The Italian authority says to wait at least 6 months, unless something important has changed.', 'openplug-consent' ) : __( 'The French authority suggests remembering the answer for 6 months.', 'openplug-consent' ),
			'url'  => fix_url( 'days' ),
			'link' => __( 'Wait 6 months', 'openplug-consent' ),
		);
	}
	if ( 'us' === $place && ! settings()->get( 'gpc' ) ) {
		$broken[] = array(
			'type' => 'warning',
			'name' => __( 'The signal of the browser is ignored', 'openplug-consent' ),
			'text' => __( 'Several states of the USA, such as California, want “do not sell or share my data” to count as a no.', 'openplug-consent' ),
			'url'  => fix_url( 'gpc' ),
			'link' => __( 'Take it as a no', 'openplug-consent' ),
		);
	}
	return $broken;
}

/**
 * Whether a page shows the list of the services.
 *
 * @param int $page Page.
 * @return bool
 */
function has_list( $page ) {
	return $page && has_shortcode( (string) get_post_field( 'post_content', $page ), 'openplug_consent_services' );
}

/**
 * Finds a published page that shows the list already.
 *
 * @return int 0 when there is none.
 */
function page_with_list() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE '%[openplug\_consent\_services%' ORDER BY ID LIMIT 1" ); // phpcs:ignore WordPress.DB
}

/**
 * Publishes the page with the list of the services and the button to change one's mind, and links the banner to it.
 * If the site has one, uses that.
 *
 * @return int|\WP_Error
 */
function make_page() {
	$page = page_with_list();
	if ( ! $page ) {
		$all      = languages();
		$language = $all ? (string) array_key_first( $all ) : get_locale();
		$block    = static function ( $code ) {
			// In a paragraph the theme gives it the width of the text. The list is a table, which can't be in one.
			return 'openplug_consent_button' === $code ? "<!-- wp:paragraph -->\n<p>[" . $code . "]</p>\n<!-- /wp:paragraph -->" : "<!-- wp:shortcode -->\n[" . $code . "]\n<!-- /wp:shortcode -->";
		};
		$page     = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => word( 'page', $language ),
				'post_content'   => "<!-- wp:paragraph -->\n<p>" . esc_html( word( 'page_text', $language ) ) . "</p>\n<!-- /wp:paragraph -->\n\n" . $block( 'openplug_consent_button' ) . "\n\n" . $block( 'openplug_consent_services' ),
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);
	}
	if ( ! is_wp_error( $page ) ) {
		settings()->update( array( 'policy' => $page ) );
	}
	return $page;
}

/**
 * Whether visitors see the list of the services in a page. It opens the page, because the list can also come from a
 * page builder or from a reusable block.
 *
 * @param int $page Page.
 * @return bool True also when the page can't be opened: we say that something is missing only after having looked.
 */
function shows_list( $page ) {
	if ( has_list( $page ) ) {
		return true;
	}
	$seen = Visitor::open( (string) get_permalink( $page ) );
	return '' !== $seen['problem'] || false !== strpos( $seen['html'], 'openplug-consent-table' );
}

/**
 * Adds the list at the end of a page of the owner, then looks whether it is there. If it is not, puts the page back.
 *
 * @param int $page Page.
 * @return bool
 */
function add_list( $page ) {
	$before = get_post_field( 'post_content', $page, 'raw' );
	$write  = static function ( $content ) use ( $page ) {
		// What is in the page already was accepted when it was written: it must stay as it is.
		$filtered = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		$filtered && kses_remove_filters();
		$done = wp_update_post(
			array(
				'ID'           => $page,
				'post_content' => wp_slash( $content ),
			)
		);
		$filtered && kses_init_filters();
		return $done;
	};
	if ( ! $page || ! $write( $before . "\n\n<!-- wp:shortcode -->\n[openplug_consent_services]\n<!-- /wp:shortcode -->" ) ) {
		return false;
	}
	$seen = Visitor::open( add_query_arg( 'openplug-look', wp_generate_password( 8, false ), get_permalink( $page ) ) );
	if ( '' === $seen['problem'] && false === strpos( $seen['html'], 'openplug-consent-table' ) ) {
		$write( $before );
		return false;
	}
	return true;
}
