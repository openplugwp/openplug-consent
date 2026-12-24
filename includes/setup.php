<?php
/**
 * The first steps: scan, look, cookie page, switch on. The last one proves that nothing starts before the yes.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the first steps. See Settings::render_setup().
 *
 * @return array
 */
function setup_steps() {
	$scan  = scan();
	$ready = $scan['time'] || 'blocked' === $scan['state'];
	$mute  = languages_without_words();
	$write = $mute && isset( $mute[ (string) array_key_first( languages() ) ] ); // The main language of the site.
	return array(
		'scan' => array(
			'short'  => __( 'Scan', 'openplug-consent' ),
			'title'  => $ready ? __( 'What your site uses', 'openplug-consent' ) : __( 'Let’s see what your site uses', 'openplug-consent' ),
			'text'   => $ready ? '' : esc_html__( 'We open your pages as a visitor does, one at a time, and look for videos, maps, statistics and advertising. Nothing leaves your site and nothing changes.', 'openplug-consent' ),
			'render' => __NAMESPACE__ . '\\render_step_scan',
			'save'   => __NAMESPACE__ . '\\save_step_scan',
			'button' => $ready ? __( 'Next', 'openplug-consent' ) : __( 'Scan my site', 'openplug-consent' ),
		),
		'look' => array(
			'short'      => __( 'Look', 'openplug-consent' ),
			'title'      => __( 'How should the banner look?', 'openplug-consent' ),
			'text'       => esc_html__( 'It is only a preview: visitors see nothing yet.', 'openplug-consent' ) . ' ' . esc_html(
				$mute
					/* translators: %s: names of languages. */
					? sprintf( $write ? __( 'We have no ready words in this language: %s. Write yours here below, or visitors read English.', 'openplug-consent' ) : __( 'We have no ready words in this language: %s. Visitors read English there, until you write yours in the Banner tab.', 'openplug-consent' ), implode( ', ', $mute ) )
					: __( 'The words are ready in the language of your site, and you can change them later.', 'openplug-consent' )
			),
			'fields'     => array_merge( array( 'look', 'position' ), $write ? array( 'title', 'message', 'word_accept', 'word_reject', 'word_choose' ) : array() ),
			'before'     => __NAMESPACE__ . '\\render_preview',
			'more'       => array( 'back', 'button', 'round' ),
			'more_title' => __( 'Your own colors', 'openplug-consent' ),
		),
		'page' => array(
			'short'  => __( 'Cookie page', 'openplug-consent' ),
			'title'  => __( 'Where can visitors read more?', 'openplug-consent' ),
			'text'   => esc_html__( 'The banner links to a page with the list of what your site uses. We keep the list up to date by ourselves.', 'openplug-consent' ),
			'render' => __NAMESPACE__ . '\\render_step_page',
			'save'   => __NAMESPACE__ . '\\save_step_page',
		),
		'on'   => array(
			'short'  => __( 'Switch on', 'openplug-consent' ),
			'title'  => __( 'Switch it on', 'openplug-consent' ),
			'text'   => esc_html__( 'From now on visitors choose, and what needs a yes waits for it. Right after, we open your site as a new visitor to check that it is so.', 'openplug-consent' ),
			'render' => __NAMESPACE__ . '\\render_step_on',
			'save'   => __NAMESPACE__ . '\\save_step_on',
			'button' => __( 'Switch the banner on', 'openplug-consent' ),
		),
	);
}

/**
 * First step: the scan, then what it found.
 */
function render_step_scan() {
	$scan = scan();
	$work = visitor()->work();
	$done = $scan['time'] || 'blocked' === $scan['state'];
	if ( ! $done || 'running' === $work['state'] ) {
		visitor()->render( '', false, true );
		return;
	}
	if ( 'blocked' === $scan['state'] ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'We could not read your pages.', 'openplug-consent' ) . '</strong> ' . esc_html( $scan['why'] ) . '</p><p>' . esc_html__( 'You can go on all the same: the services we know are recognized while people visit your pages.', 'openplug-consent' ) . '</p></div>';
	} else {
		/* translators: 1: number of pages read, 2: number of pages of the site. */
		echo '<p class="openplug-lead">' . esc_html( sprintf( __( 'Pages read: %1$s of %2$s.', 'openplug-consent' ), number_format_i18n( $scan['read'] ), number_format_i18n( max( $scan['read'], $scan['all'] ) ) ) ) . '</p>';
	}
	$names = categories( true );
	$found = found();
	if ( $found ) {
		echo '<h3>' . esc_html__( 'These will wait for a yes', 'openplug-consent' ) . '</h3><ul class="openplug-consent-found">';
		foreach ( $found as $name => $category ) {
			$first = strtok( $category, ' ' );
			echo '<li><strong>' . esc_html( $name ) . '</strong> <span class="openplug-tag">' . esc_html( isset( $names[ $first ] ) ? $names[ $first ][0] : $first ) . '</span></li>';
		}
		echo '</ul>';
	} elseif ( 'blocked' !== $scan['state'] ) {
		echo '<div class="openplug-found"><p>' . esc_html__( 'We found nothing that needs a yes. If you add a video, a map or statistics later, they will wait by themselves.', 'openplug-consent' ) . '</p></div>';
	}
	$places = unsure()['places'];
	if ( $places ) {
		echo '<h3>' . esc_html__( 'Only you know what these are for', 'openplug-consent' ) . '</h3><p class="description">' . esc_html__( 'If you are not sure, leave them for later: they will wait for you on the page of the plugin.', 'openplug-consent' ) . '</p>';
		$number = 0;
		foreach ( array_slice( $places, 0, 12, true ) as $place => $item ) {
			$id = 'openplug-unsure-' . ( ++$number );
			echo '<div class="openplug-consent-ask"><div><label for="' . esc_attr( $id ) . '"><strong>' . esc_html( $item['name'] ) . '</strong></label>';
			render_about( $item );
			echo '</div><select id="' . esc_attr( $id ) . '" name="unsure[' . esc_attr( $place ) . ']"><option value="">' . esc_html__( 'Decide later', 'openplug-consent' ) . '</option>';
			foreach ( verdicts() as $verdict => $text ) {
				/* translators: %s: an answer, such as Needed. It is the one that most sites give. */
				echo '<option value="' . esc_attr( $verdict ) . '">' . esc_html( $verdict === $item['suggest'] ? sprintf( __( '%s (usual)', 'openplug-consent' ), $text[0] ) : $text[0] ) . '</option>';
			}
			echo '</select></div>';
		}
		if ( count( $places ) > 12 ) {
			echo '<p class="description">' . esc_html__( 'The others are on the page of the plugin.', 'openplug-consent' ) . '</p>';
		}
		render_meanings();
	}
	visitor()->render( __( 'Scan again', 'openplug-consent' ), false, true );
}

/**
 * Saves the first step. Without JavaScript, its button starts the scan.
 *
 * @return true
 */
function save_step_scan() {
	$scan = scan();
	if ( ! $scan['time'] && 'blocked' !== $scan['state'] ) {
		if ( 'running' !== visitor()->work()['state'] ) {
			visitor()->start();
		}
		settings()->finish( '', __( 'We are reading your pages. It takes a few minutes: load this page again to see how far it is.', 'openplug-consent' ), 'info', array( 'setup' => 'scan' ) );
	}
	$choices = isset( $_POST['unsure'] ) && is_array( $_POST['unsure'] ) ? wp_unslash( $_POST['unsure'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Checked by handle_setup(); settle() takes only names it knows.
	foreach ( $choices as $place => $verdict ) {
		if ( is_string( $verdict ) && '' !== $verdict ) {
			settle( 'place', (string) $place, sanitize_key( $verdict ) );
		}
	}
	return true;
}

/**
 * Third step: the page to read.
 */
function render_step_page() {
	$now = policy_page();
	if ( has_list( $now ) ) {
		/* translators: %s: title of a page. */
		echo '<div class="openplug-found"><p>' . esc_html( sprintf( __( 'You have it already: “%s”.', 'openplug-consent' ), get_the_title( $now ) ) ) . '</p></div><input type="hidden" name="cookie_page" value="same">';
		return;
	}
	echo '<fieldset class="openplug-consent-pages"><legend class="screen-reader-text">' . esc_html__( 'Page to read', 'openplug-consent' ) . '</legend>';
	$ready = page_with_list();
	/* translators: %s: title of a page. */
	$name = $ready ? sprintf( __( 'Use “%s”, which has the list already', 'openplug-consent' ), get_the_title( $ready ) ) : __( 'Make the page for me', 'openplug-consent' );
	echo '<p><label><input type="radio" name="cookie_page" value="make" required> <strong>' . esc_html( $name ) . '</strong></label>';
	if ( ! $ready ) {
		/* translators: %s: title of a page. */
		echo '<br><span class="description">' . esc_html( sprintf( __( 'A new public page, “%s”, with the list and a button to change one’s mind.', 'openplug-consent' ), word( 'page' ) ) ) . '</span>';
	}
	echo '</p>';
	echo '<p><label><input type="radio" name="cookie_page" value="have"> <strong>' . esc_html__( 'I have a page', 'openplug-consent' ) . '</strong></label><br>';
	echo '<label class="screen-reader-text" for="openplug-cookie-page">' . esc_html__( 'Your page', 'openplug-consent' ) . '</label>';
	wp_dropdown_pages(
		array(
			'id'                => 'openplug-cookie-page',
			'name'              => 'cookie_page_id',
			'selected'          => absint( $now ),
			'show_option_none'  => esc_html__( '&mdash; Select &mdash;', 'openplug-consent' ),
			'option_none_value' => 0,
		)
	);
	echo '<br><span class="description">' . esc_html__( 'To show the list in it, add this to the page:', 'openplug-consent' ) . '</span> ';
	settings()->copy( '[openplug_consent_services]', __( 'Copy the code of the list', 'openplug-consent' ) );
	echo '</p><p><label><input type="radio" name="cookie_page" value="later"> <strong>' . esc_html__( 'Later', 'openplug-consent' ) . '</strong></label></p></fieldset>';
	echo '<p class="description">' . esc_html__( 'The list is not a full cookie policy. Who looks after your legal papers can tell you what else to write.', 'openplug-consent' ) . '</p>';
}

/**
 * Saves the third step.
 *
 * @return array|true|\WP_Error
 */
function save_step_page() {
	// phpcs:disable WordPress.Security.NonceVerification -- Checked by handle_setup().
	$answer = isset( $_POST['cookie_page'] ) ? sanitize_key( $_POST['cookie_page'] ) : '';
	$page   = isset( $_POST['cookie_page_id'] ) ? absint( $_POST['cookie_page_id'] ) : 0;
	// phpcs:enable
	if ( 'make' === $answer ) {
		$page = make_page();
		return is_wp_error( $page ) ? $page : true;
	}
	if ( 'have' === $answer ) {
		if ( ! $page || 'publish' !== get_post_status( $page ) ) {
			return new \WP_Error( 'page', __( 'Choose one of your pages in the list, or let us make one.', 'openplug-consent' ) );
		}
		return array( 'policy' => $page );
	}
	return in_array( $answer, array( 'same', 'later' ), true ) ? true : new \WP_Error( 'page', __( 'Choose one of the answers.', 'openplug-consent' ) );
}

/**
 * Prints what follows from each place. Only the one chosen is shown.
 *
 * @param string $chosen Place chosen now.
 */
function render_place_rules( $chosen ) {
	$common = array(
		__( 'Nothing optional starts before the yes.', 'openplug-consent' ),
		__( 'Accept and Reject are the same size, one click each.', 'openplug-consent' ),
	);
	foreach ( places() as $place => $name ) {
		echo '<div class="openplug-consent-rules' . ( $place === $chosen ? '' : ' openplug-hidden' ) . '" data-openplug-when="' . esc_attr( wp_json_encode( array( 'place' => array( $place ) ) ) ) . '"><strong>' . esc_html( $name ) . '</strong><ul>';
		foreach ( array_merge( $common, place_rules( $place ) ) as $rule ) {
			echo '<li>' . esc_html( $rule ) . '</li>';
		}
		echo '</ul></div>';
	}
	echo '<p class="description">' . esc_html__( 'This is what we know, in short. It is not legal advice, and a banner alone does not make a site compliant.', 'openplug-consent' ) . '</p>';
}

/**
 * Last step: where the site is based, and what follows.
 */
function render_step_on() {
	$chosen = settings()->get( 'place' ) ? settings()->get( 'place' ) : guess_place();
	echo '<p><label for="openplug-place"><strong>' . esc_html__( 'Where is your business based?', 'openplug-consent' ) . '</strong></label><br><select id="openplug-place" name="openplug_consent[place]" required>';
	if ( '' === $chosen ) {
		echo '<option value="">' . esc_html__( '— Choose your country —', 'openplug-consent' ) . '</option>';
	}
	foreach ( places() as $place => $name ) {
		echo '<option value="' . esc_attr( $place ) . '"' . selected( $place, $chosen, false ) . '>' . esc_html( $name ) . '</option>';
	}
	echo '</select></p>';
	render_place_rules( $chosen );
}

/**
 * Turns the banner on, then looks at the site as a visitor.
 *
 * @return \WP_Error Only when the place is not one of ours: otherwise it goes to the page of the plugin.
 */
function save_step_on() {
	// phpcs:ignore WordPress.Security.NonceVerification -- Checked by handle_setup().
	$place = isset( $_POST['openplug_consent']['place'] ) ? sanitize_key( $_POST['openplug_consent']['place'] ) : '';
	if ( ! isset( places()[ $place ] ) ) {
		return new \WP_Error( 'place', __( 'Choose where your business is based.', 'openplug-consent' ) );
	}
	settings()->update(
		array(
			'on'     => 1,
			'place'  => $place,
			'_setup' => 'done',
			'_draft' => array(),
		) + place_settings( $place )
	);
	$check = run_check();
	if ( '' === $check['why'] && '' === $check['missing'] && ! array_filter( early() ) ) {
		settings()->finish( '', __( 'The banner is on.', 'openplug-consent' ) . ' ' . server_is_fine() );
	}
	settings()->finish( '', __( 'The banner is on, but something is left to do: it is here below.', 'openplug-consent' ), 'warning' );
}
