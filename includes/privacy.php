<?php
/**
 * Suggests what to write in the privacy policy about this plugin.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_init', __NAMESPACE__ . '\\suggest_policy' );

/**
 * Adds a text to the guide of WordPress for the privacy policy.
 */
function suggest_policy() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	/* translators: %s: name of a cookie. */
	$text = '<p>' . sprintf( esc_html__( 'We remember your choice about cookies in a cookie of this site, called %s. It holds your choice, the services you chose one by one and a random number, and nothing that says who you are.', 'openplug-consent' ), '<code>' . esc_html( cookie_name() ) . '</code>' ) . '</p>';
	if ( settings()->get( 'record' ) ) {
		$keep  = (int) settings()->get( 'keep' );
		$text .= '<p>' . esc_html__( 'To be able to prove it, we also keep that number, your choice, how you gave it, its time and the text you were shown on our site, without your name and without your IP address.', 'openplug-consent' ) . ' ';
		/* translators: %s: number of days. */
		$text .= esc_html( $keep ? sprintf( _n( 'We delete them after %s day.', 'We delete them after %s days.', $keep, 'openplug-consent' ), number_format_i18n( $keep ) ) : __( 'We keep them for as long as the site exists.', 'openplug-consent' ) ) . '</p>';
	}
	wp_add_privacy_policy_content( 'OPConsent', wp_kses_post( $text ) );
}
