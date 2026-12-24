<?php
/**
 * Keeps proof of the choices: a random number, the choice and the time. No IP address, no name.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );
add_action( 'openplug_consent_daily', __NAMESPACE__ . '\\prune' );
// On every request and not only in the admin: after an automatic update, visitors come first.
add_action(
	'init',
	function () {
		if ( TABLE !== get_option( 'openplug_consent_db' ) ) {
			install();
		}
	},
	0
);

/**
 * Table name.
 *
 * @return string
 */
function table() {
	global $wpdb;
	return $wpdb->prefix . 'openplug_consent_log';
}

/**
 * Creates or updates the table.
 */
function install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table = table();
	dbDelta(
		"CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			visitor varchar(36) NOT NULL,
			choices varchar(200) NOT NULL,
			version int(10) unsigned NOT NULL,
			services varchar(1000) NOT NULL DEFAULT '',
			how varchar(10) NOT NULL DEFAULT '',
			shown varchar(12) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created (created),
			KEY visitor (visitor),
			KEY shown (shown)
		) {$wpdb->get_charset_collate()};"
	);
	$shown = shown_table();
	dbDelta(
		"CREATE TABLE $shown (
			code varchar(12) NOT NULL,
			created datetime NOT NULL,
			content longtext NOT NULL,
			PRIMARY KEY  (code)
		) {$wpdb->get_charset_collate()};"
	);
	if ( ! wp_next_scheduled( 'openplug_consent_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'openplug_consent_daily' );
	}
	// After an update the banner is looked at again, without waiting for the week.
	if ( settings()->get( 'on' ) && ! wp_next_scheduled( 'openplug_consent_recheck' ) ) {
		wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'openplug_consent_recheck' );
	}
	update_option( 'openplug_consent_db', TABLE );
}

/**
 * Route that receives the choices.
 */
function register_route() {
	register_rest_route(
		'openplug-consent/v1',
		'/record',
		array(
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\record',
			'permission_callback' => '__return_true',
			'args'                => array(
				'visitor' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9-]{36}\\z' ),
				'choices' => array( 'type' => 'object', 'required' => true, 'additionalProperties' => array( 'type' => 'boolean' ) ),
				'version' => array( 'type' => 'integer', 'required' => true, 'minimum' => 1 ),
				// Pages kept by a cache since before an update do not send these.
				'services' => array( 'type' => 'array', 'maxItems' => 60, 'items' => array( 'type' => 'string', 'maxLength' => 200 ) ),
				'how'      => array( 'type' => 'string', 'enum' => array( 'accept', 'reject', 'close', 'choose', 'signal', 'always' ) ),
				'shown'    => array( 'type' => 'string', 'pattern' => '^[a-f0-9]{12}\\z' ),
				'partial'  => array( 'type' => 'boolean' ),
			),
		)
	);
}

/**
 * Saves a choice.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response
 */
function record( $request ) {
	global $wpdb;
	if ( ! settings()->get( 'on' ) || ! settings()->get( 'record' ) || ! get_option( 'openplug_consent_db' ) ) {
		return new \WP_REST_Response( null, 204 );
	}
	// Pages kept by a cache can be behind, never ahead.
	if ( $request['version'] > (int) settings()->get( 'version' ) ) {
		return new \WP_REST_Response( null, 400 );
	}
	if ( is_flood() ) {
		return new \WP_REST_Response( null, 429 );
	}

	$choices = array();
	// Who asked to always see one service has not answered the banner yet.
	foreach ( empty( $request['partial'] ) ? array_keys( categories() ) : array() as $category ) {
		$choices[] = $category . ':' . ( empty( $request['choices'][ $category ] ) ? 'no' : 'yes' );
	}
	// Only names of this site: anybody can write to this address.
	$services = array_values( array_intersect( array_map( 'strval', array_keys( found() ) ), (array) $request['services'] ) );
	while ( strlen( implode( "\n", $services ) ) > 1000 ) {
		array_pop( $services );
	}
	// phpcs:ignore WordPress.DB
	$wpdb->insert(
		table(),
		array(
			'created' => current_time( 'mysql', true ),
			'visitor' => $request['visitor'],
			'choices' => implode( ' ', $choices ),
			'version' => (int) $request['version'],
			'services' => implode( "\n", $services ),
			'how'     => (string) $request['how'],
			'shown'   => (string) $request['shown'],
		)
	);
	return new \WP_REST_Response( null, 204 );
}

/**
 * Whether too many choices come from one address. Nobody changes their mind 20 times an hour.
 * The address is only counted, as a hash, and never saved with the choice.
 *
 * @return bool
 */
function is_flood() {
	$address = function ( $name ) {
		// In a list the first is the visitor, the others are proxies.
		$ip = isset( $_SERVER[ $name ] ) ? sanitize_text_field( substr( wp_unslash( $_SERVER[ $name ] ), 0, 200 ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Cleaned after the cut.
		$ip = preg_replace( '/^::ffff:(?=\d+\.)/i', '', trim( explode( ',', $ip )[0] ) );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		// With IPv6 each connection has billions of addresses: their first half is the same.
		return false === strpos( $ip, ':' ) ? $ip : wp_privacy_anonymize_ip( $ip );
	};
	$from    = $address( 'REMOTE_ADDR' );
	$behind  = $address( 'HTTP_CF_CONNECTING_IP' );
	$behind  = '' !== $behind ? $behind : $address( 'HTTP_X_FORWARDED_FOR' );
	if ( '' === $behind || $behind === $from ) {
		return over_limit( $from, 20 );
	}
	// Behind a proxy all visitors come from its address. The header says who they are, but anybody can write it:
	// so it counts, and what comes from the proxy has a limit too.
	return over_limit( $from . ' proxy', 1000 ) || over_limit( $from . ' ' . $behind, 20 );
}

/**
 * Counts a choice, and says when there are too many in one hour.
 *
 * @param string $who   Who it is about. Kept as a hash.
 * @param int    $limit How many are allowed.
 * @return bool
 */
function over_limit( $who, $limit ) {
	global $wpdb;
	$key = 'openplug_consent_' . md5( wp_salt() . $who );
	// One at a time, or choices that arrive together would all read the same count.
	$quiet = $wpdb->suppress_errors();
	$turn  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $key ) ); // phpcs:ignore WordPress.DB
	$wpdb->suppress_errors( $quiet );
	if ( '0' === $turn ) {
		return true;
	}
	$data = get_transient( $key );
	$data = is_array( $data ) && $data['until'] > time() ? $data : array( 'count' => 0, 'until' => time() + HOUR_IN_SECONDS );
	++$data['count'];
	if ( $data['count'] <= $limit + 1 ) {
		set_transient( $key, $data, max( 1, $data['until'] - time() ) );
	}
	if ( '1' === $turn ) {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) ); // phpcs:ignore WordPress.DB
	}
	return $data['count'] > $limit;
}

/**
 * Deletes old records.
 */
function prune() {
	global $wpdb;
	$days = (int) settings()->get( 'keep' );
	if ( $days > 0 ) {
		// phpcs:ignore WordPress.DB
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s', table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
	}
	prune_shown();
}
