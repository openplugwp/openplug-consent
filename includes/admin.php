<?php
/**
 * Settings page and list of choices.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'admin_post_openplug_consent_again', __NAMESPACE__ . '\\handle_again' );
add_action( 'admin_post_openplug_consent_export', __NAMESPACE__ . '\\handle_export' );
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\admin_assets' );

/**
 * Loads the style and the script of the page.
 */
function admin_assets() {
	if ( ! settings()->is_here() ) {
		return;
	}
	wp_enqueue_style( 'openplug-consent-admin', plugins_url( 'assets/admin.css', __DIR__ ), array(), VERSION );
	wp_enqueue_script( 'openplug-consent-admin', plugins_url( 'assets/admin.js', __DIR__ ), array(), VERSION, true );
}

/**
 * A small drawing of a look, or of a place on the page.
 *
 * @param string $back     Background of the banner.
 * @param string $button   Buttons.
 * @param int    $round    Corners.
 * @param string $position bar, box or center.
 * @return string SVG.
 */
function drawing( $back, $button, $round, $position ) {
	$places = array(
		'bar'    => array( 0, 52, 160, 32 ),
		'box'    => array( 92, 30, 62, 48 ),
		'center' => array( 42, 16, 76, 52 ),
	);
	list( $x, $y, $wide, $high ) = $places[ $position ];
	$ink   = ink( $back );
	$round = 'bar' === $position ? 0 : min( 6, $round / 3 );
	$down  = $y + $high - 13;
	$html  = '<svg viewBox="0 0 160 84" xmlns="http://www.w3.org/2000/svg"><rect width="160" height="84" rx="4" fill="#dfe3e8"/><path d="M12 14h60M12 24h90M12 34h74" stroke="#b4bac2" stroke-width="5"/>';
	$html .= sprintf( '<rect x="%s" y="%s" width="%s" height="%s" rx="%s" fill="%s"/>', $x, $y, $wide, $high, $round, $back );
	$html .= sprintf( '<path d="M%s %sh%s" stroke="%s" stroke-width="4"/>', $x + 8, $y + 10, $wide - 24, $ink );
	foreach ( array( 0, 1 ) as $place ) {
		$html .= sprintf( '<rect x="%s" y="%s" width="22" height="8" rx="%s" fill="%s"/>', $x + 8 + 26 * $place, $down, min( 4, $round ), $button );
	}
	return $html . '</svg>';
}

/**
 * A field for a text that visitors read. Empty: the ready text, shown in gray.
 *
 * @param string $name  Name of the text. See default_words().
 * @param string $label Label.
 * @param array  $more  More of the field.
 * @return array
 */
function word_field( $name, $label, array $more = array() ) {
	$all    = languages();
	$ready  = ready_words( $all ? (string) array_key_first( $all ) : get_locale() );
	$others = array();
	foreach ( array_slice( array_keys( $all ), 1 ) as $language ) {
		$others[ $language ] = ready_words( $language )[ $name ];
	}
	return $more + array(
		'type'         => 'text',
		'label'        => $label,
		'translate'    => true,
		'placeholder'  => $ready[ $name ],
		'placeholders' => $others,
	);
}

/**
 * Describes the settings page.
 *
 * @return array
 */
function settings_page() {
	$names = array();
	foreach ( categories( true ) as $id => $category ) {
		$names[ $id ] = $category[0];
	}
	$pieces = array();
	foreach ( $names as $id => $name ) {
		$pieces[ $id ] = array(
			'type'        => 'lines',
			/* translators: %s: purpose, such as Statistics. */
			'label'       => sprintf( __( 'Wait for “%s”', 'openplug-consent' ), $name ),
			'placeholder' => 'example.com/script.js',
		);
	}
	$looks = array();
	foreach ( looks() as $id => $look ) {
		$looks[ $id ] = array( $look[0], 'theme' === $id ? __( 'Its colors and its buttons', 'openplug-consent' ) : '', drawing( $look[1] ? $look[1] : '#ffffff', $look[2] ? $look[2] : '#6b7280', (int) $look[3], 'box' ) );
	}
	$count = unsure_count();
	return array(
		'title'    => __( 'Cookie consent', 'openplug-consent' ),
		'menu'     => __( 'Cookie consent', 'openplug-consent' ),
		'intro'    => esc_html__( 'Asks visitors before running what needs a yes, and holds it back until they answer.', 'openplug-consent' ),
		'overview' => __NAMESPACE__ . '\\overview',
		'setup'    => setup_steps(),
		'tabs'     => array(
			'services' => array(
				'title'  => __( 'Services', 'openplug-consent' ),
				'render' => __NAMESPACE__ . '\\render_services',
				'count'  => $count ? number_format_i18n( $count ) : '',
			),
			'log'      => array(
				'title'  => __( 'Choices', 'openplug-consent' ),
				'render' => __NAMESPACE__ . '\\render_log',
			),
			'banner'   => array(
				'title'    => __( 'Banner', 'openplug-consent' ),
				'preview'  => __NAMESPACE__ . '\\render_preview',
				'sections' => array(
					array(
						'title'  => __( 'The banner', 'openplug-consent' ),
						'text'   => __( 'What visitors see on their first visit. Accepting and refusing always take one click, and look the same.', 'openplug-consent' ),
						'fields' => array(
							'on'       => array(
								'type'  => 'checkbox',
								'label' => __( 'Banner', 'openplug-consent' ),
								'text'  => __( 'Ask visitors before running what needs a yes', 'openplug-consent' ),
								'local' => true,
							),
							'look'     => array(
								'type'    => 'cards',
								'label'   => __( 'Look', 'openplug-consent' ),
								'options' => $looks,
							),
							'position' => array(
								'type'    => 'cards',
								'label'   => __( 'Position', 'openplug-consent' ),
								'options' => array(
									'bar'    => array( __( 'Bar at the bottom', 'openplug-consent' ), '', drawing( '#ffffff', '#3858e9', 0, 'bar' ) ),
									'box'    => array( __( 'Box in the corner', 'openplug-consent' ), '', drawing( '#ffffff', '#3858e9', 9, 'box' ) ),
									'center' => array( __( 'In the middle', 'openplug-consent' ), __( 'The page waits for an answer.', 'openplug-consent' ), drawing( '#ffffff', '#3858e9', 9, 'center' ) ),
								),
							),
							'back'     => array(
								'type'  => 'color',
								'label' => __( 'Background', 'openplug-consent' ),
								'help'  => __( 'Empty: the one of the look. The text turns black or white by itself, so that it can always be read.', 'openplug-consent' ),
							),
							'button'   => array(
								'type'  => 'color',
								'label' => __( 'Buttons', 'openplug-consent' ),
								'help'  => __( 'Empty: the one of the look. It is the same for Accept and Reject.', 'openplug-consent' ),
							),
							'round'    => array(
								'type'    => 'select',
								'label'   => __( 'Corners', 'openplug-consent' ),
								'options' => array(
									'look' => __( 'As in the look', 'openplug-consent' ),
									'0'    => __( 'Square', 'openplug-consent' ),
									'8'    => __( 'Soft', 'openplug-consent' ),
									'20'   => __( 'Round', 'openplug-consent' ),
								),
							),
						),
					),
					array(
						'id'     => 'words',
						'title'  => __( 'Words', 'openplug-consent' ),
						'text'   => __( 'In gray, what visitors read now, in the language of each page. Write only what you want to change.', 'openplug-consent' ),
						'fields' => array(
							'title'       => word_field( 'title', __( 'Title of the banner', 'openplug-consent' ) ),
							'message'     => word_field( 'message', __( 'Text of the banner', 'openplug-consent' ), array( 'type' => 'html' ) ),
							'word_accept' => word_field( 'accept', __( 'Button that accepts', 'openplug-consent' ) ),
							'word_reject' => word_field( 'reject', __( 'Button that refuses', 'openplug-consent' ) ),
							'word_choose' => word_field( 'choose', __( 'Link to choose', 'openplug-consent' ) ),
							'word_save'   => word_field( 'save', __( 'Button that saves the choice', 'openplug-consent' ) ),
							'word_reopen' => word_field( 'reopen', __( 'Button to change one’s mind', 'openplug-consent' ) ),
						),
					),
					array(
						'id'     => 'covers',
						'title'  => __( 'In the place of videos and maps', 'openplug-consent' ),
						'text'   => __( 'Until the yes, visitors see what it is and two buttons: one shows only that one, the other always shows that service.', 'openplug-consent' ),
						'fields' => array(
							'covers'       => array(
								'type'  => 'checkbox',
								'label' => __( 'Pictures of the videos', 'openplug-consent' ),
								'text'  => __( 'Show the picture of each YouTube and Vimeo video', 'openplug-consent' ),
								'help'  => __( 'Your server asks YouTube or Vimeo for each picture once, and keeps a copy on your site. Your visitors contact nobody. Off: they see a drawing.', 'openplug-consent' ),
							),
							'word_blocked' => word_field( 'blocked', __( 'Sentence', 'openplug-consent' ), array( 'help' => __( '%s becomes the name of the service.', 'openplug-consent' ) ) ), // phpcs:ignore WordPress.WP.I18n -- Not a placeholder: it is explained as it is.
							'word_show'    => word_field( 'show', __( 'Button that shows only that one', 'openplug-consent' ) ),
							'word_always'  => word_field( 'always', __( 'Button that always shows the service', 'openplug-consent' ), array( 'help' => __( '%s becomes the name of the service.', 'openplug-consent' ) ) ), // phpcs:ignore WordPress.WP.I18n -- Not a placeholder: it is explained as it is.
						),
					),
					array(
						'id'     => 'more-words',
						'title'  => __( 'Words of the purposes', 'openplug-consent' ),
						'text'   => __( 'What is read by who chooses one by one.', 'openplug-consent' ),
						'closed' => true,
						'fields' => array(
							'word_needed'           => word_field( 'needed', __( 'Necessary: name', 'openplug-consent' ) ),
							'word_needed_text'      => word_field( 'needed_text', __( 'Necessary: explanation', 'openplug-consent' ) ),
							'word_preferences'      => word_field( 'preferences', __( 'Preferences: name', 'openplug-consent' ) ),
							'word_preferences_text' => word_field( 'preferences_text', __( 'Preferences: explanation', 'openplug-consent' ) ),
							'word_statistics'       => word_field( 'statistics', __( 'Statistics: name', 'openplug-consent' ) ),
							'word_statistics_text'  => word_field( 'statistics_text', __( 'Statistics: explanation', 'openplug-consent' ) ),
							'word_marketing'        => word_field( 'marketing', __( 'Marketing: name', 'openplug-consent' ) ),
							'word_marketing_text'   => word_field( 'marketing_text', __( 'Marketing: explanation', 'openplug-consent' ) ),
						),
					),
				),
			),
			'settings' => array(
				'title'    => __( 'Settings', 'openplug-consent' ),
				'sections' => array(
					array(
						'title'  => __( 'The choice', 'openplug-consent' ),
						'text'   => __( 'For how long the answer counts, and where visitors can read more.', 'openplug-consent' ),
						'fields' => array(
							'place'  => array(
								'type'    => 'select',
								'label'   => __( 'Your business is based in', 'openplug-consent' ),
								'options' => array( '' => __( '&mdash; Not said &mdash;', 'openplug-consent' ) ) + places(),
								'help'    => __( 'Some rules change with the country. If a setting goes against those we know, the first tab says so. It is not legal advice.', 'openplug-consent' ),
							),
							'policy' => array(
								'type'  => 'page',
								'label' => __( 'Page to read', 'openplug-consent' ),
								'help'  => __( 'The banner links to it. Not chosen: the privacy page set in WordPress. To show the list of your services in a page, add <code>[openplug_consent_services]</code>.', 'openplug-consent' ),
							),
							'days'   => array(
								'type'  => 'number',
								'label' => __( 'Ask again after', 'openplug-consent' ),
								'after' => __( 'days', 'openplug-consent' ),
								'min'   => 1,
								'max'   => 395,
							),
							'reopen' => array(
								'type'  => 'checkbox',
								'label' => __( 'Change of mind', 'openplug-consent' ),
								'text'  => __( 'Show a small button to open the banner again', 'openplug-consent' ),
								'help'  => __( 'If you turn it off, put <code>[openplug_consent_button]</code> in a page: changing one\'s mind must be as easy as agreeing.', 'openplug-consent' ),
							),
							'gpc'    => array(
								'type'  => 'checkbox',
								'label' => __( 'Browser signal', 'openplug-consent' ),
								'text'  => __( 'Take as a no the browsers that say “do not sell or share my data” (GPC)', 'openplug-consent' ),
							),
						),
					),
					array(
						'title'  => __( 'What waits for a yes', 'openplug-consent' ),
						'text'   => __( 'OPConsent recognizes the most common services by itself.', 'openplug-consent' ),
						'fields' => array(
							'categories' => array(
								'type'    => 'checks',
								'label'   => __( 'Purposes', 'openplug-consent' ),
								'options' => categories( true ),
								'help'    => __( 'Scripts of a purpose that is not chosen here never run.', 'openplug-consent' ),
							),
							'each'       => array(
								'type'  => 'checkbox',
								'label' => __( 'Service by service', 'openplug-consent' ),
								'text'  => __( 'Let visitors choose each service too, inside its purpose', 'openplug-consent' ),
								'help'  => __( 'A yes to YouTube and a no to advertising, for example. The list is closed until they open it.', 'openplug-consent' ),
							),
							'known'      => array(
								'type'  => 'checkbox',
								'label' => __( 'Known services', 'openplug-consent' ),
								/* translators: %s: number of services. */
								'text'  => sprintf( __( 'Hold back the %s services OPConsent knows', 'openplug-consent' ), number_format_i18n( count( held_services() ) ) ),
								'help'  => '<details><summary>' . esc_html__( 'Which ones', 'openplug-consent' ) . '</summary>' . esc_html( implode( ', ', array_keys( held_services() ) ) ) . '</details>',
							),
							'google'     => array(
								'type'    => 'radio',
								'label'   => __( 'Google tags', 'openplug-consent' ),
								'options' => array(
									'block'   => array( __( 'Hold them back, then tell them the answer', 'openplug-consent' ), __( 'Nothing reaches Google before a yes. After it, the tags run with Consent Mode.', 'openplug-consent' ) ),
									'signals' => array( __( 'Let them run at once, without cookies', 'openplug-consent' ), __( 'Consent Mode starts from “denied”. Google still receives some data before the answer.', 'openplug-consent' ) ),
									'off'     => array( __( 'Hold them back, without Consent Mode', 'openplug-consent' ), __( 'Only if you manage Consent Mode elsewhere.', 'openplug-consent' ) ),
								),
							),
						),
					),
					array(
						'title'  => __( 'Proof of the choices', 'openplug-consent' ),
						'text'   => __( 'A random number, the choice and the time. No name and no IP address.', 'openplug-consent' ),
						'fields' => array(
							'record' => array(
								'type'  => 'checkbox',
								'label' => __( 'Keep the choices', 'openplug-consent' ),
								'text'  => __( 'Write down what visitors chose, in case you have to prove it', 'openplug-consent' ),
							),
							'keep'   => array(
								'type'  => 'number',
								'label' => __( 'Delete choices after', 'openplug-consent' ),
								'after' => __( 'days', 'openplug-consent' ),
								'min'   => 0,
								'max'   => 3650,
								'help'  => __( '0: they stay for good.', 'openplug-consent' ),
								'when'  => array( 'record' => array( 1 ) ),
							),
						),
					),
					array(
						'id'     => 'own',
						'title'  => __( 'Advanced', 'openplug-consent' ),
						'text'   => __( 'Scripts and frames OPConsent does not know. What you decide on the first tab is written here. One per line: part of the address, or a piece of the code.', 'openplug-consent' ),
						'closed' => true,
						'fields' => $pieces + array(
							'needed' => array(
								'type'  => 'lines',
								'label' => __( 'Needed by the site', 'openplug-consent' ),
								'help'  => __( 'They start at once, and we do not ask about them any more.', 'openplug-consent' ),
							),
							'never'  => array(
								'type'  => 'lines',
								'label' => __( 'Never hold back', 'openplug-consent' ),
								'help'  => __( 'Also if we know them. Only what the site can\'t work without.', 'openplug-consent' ),
							),
						),
					),
				),
			),
		),
	);
}

/**
 * Link to a page of the site, shown by its path.
 *
 * @param string $url Address.
 * @return string
 */
function page_link( $url ) {
	$path = '' === $url ? '' : (string) wp_parse_url( $url, PHP_URL_PATH );
	return '' === $url ? '' : '<a href="' . esc_url( $url ) . '">' . esc_html( '' === $path || '/' === $path ? __( 'Home page', 'openplug-consent' ) : rawurldecode( $path ) ) . '</a>';
}

/**
 * Prints the buttons that settle one thing.
 *
 * @param string $what     place or cookie.
 * @param string $name     Address or name of the cookie.
 * @param array  $verdicts Verdict => text of the button.
 * @param string $suggest  Verdict that fits most sites, if there is one.
 */
function render_verdicts( $what, $name, array $verdicts, $suggest = '' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="openplug-consent-settle" data-openplug-settle="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '"><input type="hidden" name="action" value="openplug_consent_settle"><input type="hidden" name="what" value="' . esc_attr( $what ) . '"><input type="hidden" name="name" value="' . esc_attr( $name ) . '"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'openplug_consent_settle' ) ) . '">';
	foreach ( $verdicts as $verdict => $text ) {
		echo '<button type="submit" name="verdict" value="' . esc_attr( $verdict ) . '" class="button' . ( 'again' === $verdict ? '-link' : '' ) . '" aria-label="' . esc_attr( name_of( $name ) . ': ' . $text ) . '">' . esc_html( $text ) . ( $suggest === $verdict ? ' <span class="openplug-tag">' . esc_html__( 'Usual', 'openplug-consent' ) . '</span>' : '' ) . '</button> ';
	}
	echo '</form>';
}

/**
 * Prints what only the owner can decide.
 */
function render_unsure() {
	$unsure = unsure();
	if ( ! $unsure['places'] && ! $unsure['cookies'] ) {
		return;
	}
	$verdicts = wp_list_pluck( verdicts(), 0 );
	settings()->open_panel( __( 'What are these for?', 'openplug-consent' ), __( 'We don’t know them, or it depends on your site. One click each: what is not needed will wait for a yes.', 'openplug-consent' ), false, 'openplug-consent-unsure' );
	echo '<ul class="openplug-consent-unsure">';
	foreach ( $unsure['places'] as $place => $item ) {
		echo '<li><div><strong>' . esc_html( $item['name'] ) . '</strong>';
		render_about( $item );
		echo '</div>';
		render_verdicts( 'place', $place, $verdicts, $item['suggest'] );
		echo '</li>';
	}
	foreach ( $unsure['cookies'] as $name => $cookie ) {
		echo '<li><div><strong>' . esc_html( $name ) . '</strong> <span class="openplug-tag">' . esc_html__( 'Cookie', 'openplug-consent' ) . '</span><p>' . esc_html__( 'Your answer goes in your cookie page. If it is not needed, it is deleted when a visitor changes their mind.', 'openplug-consent' ) . '</p></div>';
		render_verdicts( 'cookie', $name, $verdicts );
		echo '</li>';
	}
	echo '</ul><div class="openplug-body">';
	render_meanings();
	echo '</div>';
	settings()->close_panel();
}

/**
 * Prints what helps to decide on one thing: what it is, where it is, its address.
 *
 * @param array $item One of the places of unsure().
 */
function render_about( array $item ) {
	$kinds = array(
		'script'  => __( 'A script', 'openplug-consent' ),
		'frame'   => __( 'A frame', 'openplug-consent' ),
		'code'    => __( 'Loaded by a script', 'openplug-consent' ),
		'browser' => __( 'Loaded by a script', 'openplug-consent' ),
	);
	echo '<p>' . esc_html( $item['hint'] ? $item['hint'] : __( 'We don’t know this one. Who added it to your site can tell you: often it is a plugin or the theme.', 'openplug-consent' ) ) . '</p><p class="openplug-from">' . esc_html( $kinds[ $item['kind'] ] ) . ' · ' . page_link( $item['page'] ) . ( $item['example'] ? ' · <code>' . esc_html( preg_replace( '/[?#].*$/', '', $item['example'] ) ) . '</code>' : '' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- page_link() escapes.
}

/**
 * Prints what happens with each answer.
 */
function render_meanings() {
	echo '<details class="openplug-consent-meanings"><summary>' . esc_html__( 'What the four answers mean', 'openplug-consent' ) . '</summary><ul>';
	foreach ( verdicts() as $verdict ) {
		echo '<li><strong>' . esc_html( $verdict[0] ) . '</strong>: ' . esc_html( $verdict[1] ) . '</li>';
	}
	echo '</ul></details>';
}

/**
 * Prints what needs more than one button to be solved: another banner, and a page without the list.
 */
function render_loose_ends() {
	$other = other_banner_seen();
	if ( '' !== $other ) {
		settings()->open_panel( __( 'Another cookie banner?', 'openplug-consent' ), __( 'We saw something in your home page that cookie banners leave there. If your site has another one, turn it off among the plugins, or in the theme.', 'openplug-consent' ), false, 'openplug-consent-other' );
		echo '<div class="openplug-body"><p>' . esc_html__( 'What we saw:', 'openplug-consent' ) . ' <code>' . esc_html( $other ) . '</code></p><p><a class="button" href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'openplug-consent' ) . '</a> <a class="button" href="' . esc_url( fix_url( 'other' ) ) . '">' . esc_html__( 'This is not a banner', 'openplug-consent' ) . '</a></p></div>';
		settings()->close_panel();
	}
	$page = page_without_list();
	if ( $page ) {
		$name = get_the_title( $page );
		/* translators: %s: title of a page. */
		settings()->open_panel( __( 'The list of your services', 'openplug-consent' ), esc_html( sprintf( __( 'Visitors who open “%s” do not find the services you use, their purposes and their cookies.', 'openplug-consent' ), $name ) ), false, 'openplug-consent-list' );
		/* translators: %s: title of a page. */
		echo '<div class="openplug-body"><p><a class="button" href="' . esc_url( fix_url( 'list' ) ) . '" data-openplug-confirm="' . esc_attr( sprintf( __( 'Add the list at the end of “%s”? Visitors see it at once. The rest of the page stays as it is.', 'openplug-consent' ), $name ) ) . '" data-openplug-yes="' . esc_attr__( 'Add the list', 'openplug-consent' ) . '">' . esc_html__( 'Add it at the end of the page', 'openplug-consent' ) . '</a> <a class="button" href="' . esc_url( fix_url( 'nolist' ) ) . '">' . esc_html__( 'My page is fine without', 'openplug-consent' ) . '</a></p><p>' . esc_html__( 'Or put it where you prefer: copy this code,', 'openplug-consent' ) . ' ';
		settings()->copy( '[openplug_consent_services]', __( 'Copy the code of the list', 'openplug-consent' ) );
		echo ' ' . sprintf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $page, 'raw' ) ), esc_html__( 'then open the page and paste it.', 'openplug-consent' ) ) . '</p></div>';
		settings()->close_panel();
	}
}

/**
 * Says whether the banner is at work, and what is left to do.
 */
function render_status() {
	$now    = overview();
	$scan   = scan();
	$policy = policy_page();
	$main   = $now['main'] ? $now['main'] : array( home_url( '/' ), __( 'See your site', 'openplug-consent' ) );
	$facts  = array(
		__( 'Need a yes', 'openplug-consent' )         => number_format_i18n( count( found() ) ),
		__( 'Choices in 30 days', 'openplug-consent' ) => settings()->get( 'record' ) ? number_format_i18n( choices_since( 30 ) ) : __( 'Not recorded', 'openplug-consent' ),
		__( 'Page to read', 'openplug-consent' )       => $policy ? get_the_title( $policy ) : __( 'None', 'openplug-consent' ),
	);
	$check  = last_check();
	if ( settings()->get( 'on' ) ) {
		$looked      = browser_looked();
		$now['text'] = '' !== $now['text'] && 'not' !== $looked ? $now['text'] : __( 'Once a week we look at your site again by ourselves, and say here if something is wrong.', 'openplug-consent' );
		/* translators: %s: time, such as "2 hours". */
		$facts[ __( 'Checked', 'openplug-consent' ) ] = is_checked() ? sprintf( __( '%s ago', 'openplug-consent' ), human_time_diff( $check['time'] ) ) : __( 'Not yet', 'openplug-consent' );
	}
	settings()->status(
		$now['state'],
		$now['title'],
		esc_html( $now['text'] ),
		$facts,
		static function () use ( $main ) {
			echo '<a class="button button-primary" href="' . esc_url( $main[0] ) . '">' . esc_html( $main[1] ) . '</a>';
			if ( settings()->get( 'on' ) && is_checked() && fix_url( 'check' ) !== $main[0] ) {
				echo '<a class="button" href="' . esc_url( fix_url( 'check' ) ) . '">' . esc_html__( 'Check now', 'openplug-consent' ) . '</a>';
			}
		}
	);
	if ( settings()->get( 'on' ) ) {
		settings()->todo( $now['todo'] );
		// The browser looks too: it sees what a script adds by itself, which the server can't.
		$url = trial_url( 'check' );
		if ( 'not' === $looked && 'running' !== visitor()->work()['state'] ) {
			$data = array(
				// The same check never loads the page twice: see admin.js.
				'id'      => ( is_checked() ? $check['time'] : 'new' ) . ' ' . sign(),
				'more'    => __( 'Show what is new', 'openplug-consent' ),
				'url'     => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'openplug_consent_check' ),
				'page'    => $url,
				'checked' => is_checked(),
			);
			echo '<p class="openplug-mood openplug-consent-looking" role="status" hidden data-openplug-check="' . esc_attr( wp_json_encode( $data ) ) . '">' . esc_html__( 'Your browser is looking at your site as a new visitor. It takes a few seconds…', 'openplug-consent' ) . '</p>';
		}
	}
}

/**
 * Prints how things are, what to decide, what the site uses, and what is needed now and then.
 */
function render_services() {
	render_status();
	if ( settings()->get( 'on' ) && is_checked() ) {
		render_loose_ends();
	}
	render_unsure();
	if ( covers_undecided() ) {
		settings()->open_panel( __( 'A picture in the place of your videos?', 'openplug-consent' ), __( 'Until the yes, visitors can see the picture of each video in place of a drawing. Your server asks YouTube or Vimeo for it once, and keeps a copy: your visitors contact nobody.', 'openplug-consent' ) );
		echo '<div class="openplug-body"><p><a class="button" href="' . esc_url( fix_url( 'covers' ) ) . '">' . esc_html__( 'Yes, show the pictures', 'openplug-consent' ) . '</a> <a class="button" href="' . esc_url( fix_url( 'nocovers' ) ) . '">' . esc_html__( 'No, a drawing is fine', 'openplug-consent' ) . '</a></p></div>';
		settings()->close_panel();
	}
	$scan  = scan();
	$early = last_check()['early'];
	$names = categories( true );
	$found = found();
	ksort( $found, SORT_NATURAL | SORT_FLAG_CASE );

	if ( $scan['time'] ) {
		/* translators: 1: number of pages read, 2: number of pages of the site, 3: time, such as "2 hours". */
		$text = sprintf( __( 'Pages read: %1$s of %2$s, %3$s ago.', 'openplug-consent' ), number_format_i18n( $scan['read'] ), number_format_i18n( max( $scan['read'], $scan['all'] ) ), human_time_diff( $scan['time'] ) );
		if ( $scan['read'] < $scan['all'] && 'done' === $scan['state'] ) {
			$text .= ' ' . __( 'We read the home, the pages and the newest of the rest, up to 60. What is on the others is recognized when people open them.', 'openplug-consent' );
		}
	} else {
		$text = __( 'We open your pages as a visitor does, and list what they load. The list also grows as people visit your pages with the banner on.', 'openplug-consent' );
	}
	settings()->open_panel( __( 'What your site uses', 'openplug-consent' ), esc_html( $text ), false, 'openplug-consent-uses' );
	echo '<div class="openplug-body">';
	if ( 'blocked' === $scan['state'] ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'The last scan could not go on.', 'openplug-consent' ) . '</strong> ' . esc_html( $scan['why'] ) . '</p></div>';
	}
	visitor()->render( $scan['time'] ? __( 'Scan again', 'openplug-consent' ) : __( 'Scan my site', 'openplug-consent' ) );
	echo '</div>';
	settings()->close_panel();

	$heads = array( __( 'Service', 'openplug-consent' ), __( 'Purpose', 'openplug-consent' ), __( 'Before the yes', 'openplug-consent' ), __( 'Seen on', 'openplug-consent' ) );
	echo '<table class="wp-list-table widefat striped"><thead><tr>';
	foreach ( $heads as $place => $head ) {
		echo '<th scope="col"' . ( $place ? '' : ' class="column-primary"' ) . '>' . esc_html( $head ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	$again = array( 'again' => __( 'Decide again', 'openplug-consent' ) );
	$row   = static function ( $name, $purpose, $mood, $page, $place = '', $gone = false ) use ( $heads, $again ) {
		echo '<tr><td class="column-primary"><strong>' . esc_html( $name ) . '</strong>';
		if ( '' !== $place ) {
			render_verdicts( 'place', $place, $again );
		}
		if ( $gone ) {
			render_verdicts( 'service', $name, array( 'again' => __( 'Take it off the list', 'openplug-consent' ) ) );
		}
		echo '</td><td data-colname="' . esc_attr( $heads[1] ) . '">' . esc_html( $purpose ) . '</td><td data-colname="' . esc_attr( $heads[2] ) . '"><span class="openplug-mood openplug-' . esc_attr( $mood[0] ) . '">' . esc_html( $mood[1] ) . '</span></td><td data-colname="' . esc_attr( $heads[3] ) . '">' . page_link( $page ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- page_link() escapes.
	};
	$place_of = static function ( $name ) use ( $scan ) {
		foreach ( array_keys( $scan['unsure'] ) as $place ) {
			if ( name_of( $place ) === $name ) {
				return (string) $place;
			}
		}
		return '';
	};
	foreach ( $found as $name => $category ) {
		$labels = array();
		foreach ( explode( ' ', $category ) as $id ) {
			$labels[] = isset( $names[ $id ] ) ? $names[ $id ][0] : $id;
		}
		$mood = settings()->get( 'on' ) ? array( 'good', __( 'It waits', 'openplug-consent' ) ) : array( 'off', __( 'It starts: the banner is off', 'openplug-consent' ) );
		if ( settings()->get( 'on' ) && isset( $early[ $name ] ) ) {
			$mood = 'late' === $early[ $name ]['reason'] || 'known' === $early[ $name ]['reason'] ? array( 'bad', __( 'It starts', 'openplug-consent' ) ) : array( 'warning', __( 'It starts, by your choice', 'openplug-consent' ) );
		} elseif ( is_missing( $name ) ) {
			$mood = array( 'off', __( 'Not seen lately', 'openplug-consent' ) );
		}
		$row( $name, implode( ', ', $labels ), $mood, isset( $scan['services'][ $name ] ) ? $scan['services'][ $name ][1] : '', $place_of( $name ), is_missing( $name ) );
	}
	$needed = array(); // A service can have more than one address.
	foreach ( array_map( 'strtolower', (array) settings()->get( 'needed' ) ) as $place ) {
		$called            = name_of( $place );
		$needed[ $called ] = isset( $needed[ $called ], $scan['unsure'][ $needed[ $called ] ] ) ? $needed[ $called ] : $place;
	}
	$start  = array( 'off', __( 'It starts: it is needed', 'openplug-consent' ) );
	foreach ( $scan['needed'] as $name => $page ) {
		$row( $name, __( 'Needed', 'openplug-consent' ), $start, $page );
	}
	foreach ( $needed as $called => $place ) {
		$row( (string) $called, __( 'Needed', 'openplug-consent' ), $start, isset( $scan['unsure'][ $place ] ) ? $scan['unsure'][ $place ]['page'] : '', isset( $scan['unsure'][ $place ] ) ? $place : '' );
	}
	if ( ! $found && ! $needed && ! $scan['needed'] ) {
		echo '<tr class="no-items"><td colspan="4" class="openplug-empty"><strong>' . esc_html( $scan['time'] ? __( 'Nothing that needs a yes', 'openplug-consent' ) : __( 'Nothing yet', 'openplug-consent' ) ) . '</strong>' . esc_html( $scan['time'] ? __( 'If you add a video, a map or statistics, they will be here and wait by themselves.', 'openplug-consent' ) : __( 'Scan your site to fill the list.', 'openplug-consent' ) ) . '</td></tr>';
	}
	echo '</tbody></table><p class="description">' . wp_kses_post( __( 'To show this list in a page, add <code>[openplug_consent_services]</code> to it. There, each service has its company, the cookies we know and how long they last.', 'openplug-consent' ) ) . '</p>';
	render_cookies( $scan, $names );
	render_again();
}

/**
 * Prints the cookies seen.
 *
 * @param array $scan  See scan().
 * @param array $names See categories().
 */
function render_cookies( array $scan, array $names ) {
	if ( ! $scan['cookies'] ) {
		return;
	}
	settings()->open_panel( __( 'Cookies found', 'openplug-consent' ), __( 'Those your site gives to who has not answered yet, and those in your own browser.', 'openplug-consent' ), true );
	$heads = array( __( 'Cookie', 'openplug-consent' ), __( 'Purpose', 'openplug-consent' ), __( 'It lasts', 'openplug-consent' ) );
	echo '<div class="openplug-body"><table class="wp-list-table widefat striped"><thead><tr>';
	foreach ( $heads as $place => $head ) {
		echo '<th scope="col"' . ( $place ? '' : ' class="column-primary"' ) . '>' . esc_html( $head ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	$settled = (array) settings()->get( 'cookies' );
	foreach ( $scan['cookies'] as $name => $cookie ) {
		$info = cookie_info( $name );
		$kind = isset( $settled[ $name ] ) ? $settled[ $name ] : ( $info ? strtok( $info[1], ' ' ) : '' );
		$kind = 'necessary' === $kind ? __( 'Needed', 'openplug-consent' ) : ( isset( $names[ $kind ] ) ? $names[ $kind ][0] : __( 'To decide', 'openplug-consent' ) );
		$time = $cookie['days'] > 0 ? $cookie['days'] . 'd' : ( $info ? $info[2] : ( 'server' === $cookie['from'] ? 's' : '' ) );
		echo '<tr><td class="column-primary"><code>' . esc_html( $name ) . '</code>' . ( $info && '' !== $info[0] ? ' ' . esc_html( $info[0] ) : '' );
		if ( isset( $settled[ $name ] ) ) {
			render_verdicts( 'cookie', $name, array( 'again' => __( 'Decide again', 'openplug-consent' ) ) );
		}
		echo '</td><td data-colname="' . esc_attr( $heads[1] ) . '">' . esc_html( $kind ) . '</td><td data-colname="' . esc_attr( $heads[2] ) . '">' . esc_html( 's' === $time ? __( 'until the browser closes', 'openplug-consent' ) : duration( $time ) ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
	settings()->close_panel( true );
}

/**
 * Prints the button that asks everybody again.
 */
function render_again() {
	settings()->open_panel( __( 'Ask everybody again', 'openplug-consent' ), __( 'When you add a service or a purpose, the choices already made don\'t cover it.', 'openplug-consent' ), true );
	echo '<div class="openplug-body">';
	settings()->open_form( 'openplug_consent_again' );
	echo '<button type="submit" class="button" data-openplug-confirm="' . esc_attr__( 'Ask everybody again? Every visitor will see the banner at the next visit, also those who have already chosen.', 'openplug-consent' ) . '">' . esc_html__( 'Ask everybody again', 'openplug-consent' ) . '</button></form></div>';
	settings()->close_panel( true );
}

/**
 * Makes the past choices expire.
 */
function handle_again() {
	settings()->verify( 'openplug_consent_again' );
	settings()->update( array( 'version' => (int) settings()->get( 'version' ) + 1 ) );
	History::way();
	settings()->finish( 'services', __( 'Every visitor will be asked again. If you use a page cache that we could not clear, clear it now.', 'openplug-consent' ) );
}

/**
 * Prints the choices.
 */
function render_log() {
	if ( isset( $_GET['proof'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- Only reads.
		render_proof( absint( $_GET['proof'] ) ); // phpcs:ignore WordPress.Security.NonceVerification -- Only reads.
		return;
	}
	require_once __DIR__ . '/table.php';
	if ( ! settings()->get( 'record' ) ) {
		/* translators: %s: address of the settings. */
		settings()->status( 'off', __( 'The choices are not kept', 'openplug-consent' ), sprintf( __( 'You could not prove what visitors agreed to. <a href="%s">Turn it on in the settings</a>', 'openplug-consent' ), esc_url( settings()->url( 'settings' ) ) ) );
	}
	render_numbers();
	echo '<div class="openplug-bar"><h2 class="openplug-list-title">' . esc_html__( 'What visitors chose', 'openplug-consent' ) . '</h2>';
	if ( choices_since( 3650 ) ) {
		settings()->open_form( 'openplug_consent_export' );
		echo '<button type="submit" class="button">' . esc_html__( 'Download as a spreadsheet', 'openplug-consent' ) . '</button></form>';
	}
	echo '</div><p>' . wp_kses_post( __( 'Each visitor is only a number, kept in the <code>openplug_consent</code> cookie of their browser. If someone asks about their choice, search for that number here: they read it in your cookie page, under the button to change it. “Proof” shows the exact words they had in front of them.', 'openplug-consent' ) ) . '</p>';
	$table = new Table(
		array(
			'table'    => table(),
			'url'      => settings()->url( 'log' ),
			'columns'  => array(
				'visitor' => __( 'Consent number', 'openplug-consent' ),
				'choices' => __( 'Choice', 'openplug-consent' ),
				'version' => __( 'Version', 'openplug-consent' ),
				'created' => __( 'Date', 'openplug-consent' ),
			),
			'sortable' => array( 'created', 'version' ),
			'search'   => array( 'visitor' ),
			'order'    => 'created',
			'empty'    => __( 'Nothing yet. The choices of your visitors will be here.', 'openplug-consent' ),
			'cell'     => function ( $row, $column ) {
				if ( 'visitor' === $column ) {
					return array(
						'<code>' . esc_html( $row->visitor ) . '</code>',
						array( 'proof' => '<a href="' . esc_url( settings()->url( 'log', array( 'proof' => (int) $row->id ) ) ) . '">' . esc_html__( 'Proof', 'openplug-consent' ) . '</a>' ),
					);
				}
				if ( 'choices' === $column ) {
					return esc_html( answer_text( read_answer( $row ) ) );
				}
				return 'created' === $column ? wp_kses_post( local_time( $row->created ) ) : null;
			},
		)
	);
	$table->show();
}
