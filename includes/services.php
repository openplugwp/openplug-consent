<?php
/**
 * Services the plugin recognizes, and how it looks for them.
 *
 * @package OpenPlug\Consent
 */

namespace OpenPlug\Consent;

defined( 'ABSPATH' ) || exit;

add_action( 'update_option_openplug_consent', __NAMESPACE__ . '\\forget_rules' );
add_action( 'add_option_openplug_consent', __NAMESPACE__ . '\\forget_rules' );

/**
 * Every service: name => purpose, pieces of text that give it away in a script or a frame, and what to tell about it:
 * by (who runs it), url (its policy), cookies (beginning of the name => how long: s session, or a number with h, d, m, y).
 *
 * The purpose can be more than one, separated by spaces: a yes to one of them is enough. "necessary": it is only
 * recognized, never held back. Empty: it depends on the site, so its owner is asked, with a hint and a suggestion.
 *
 * Written by us from what each service says of itself. When you add one, keep the more precise pieces first.
 *
 * @return array
 */
function services() {
	static $services = null;
	if ( null === $services ) {
		$google = array( 'by' => 'Google', 'url' => 'https://policies.google.com/privacy' );
		$meta   = array( 'by' => 'Meta', 'url' => 'https://www.facebook.com/privacy/policy/' );
		$ga     = array( '_ga' => '2y', '_gid' => '1d', '_gat' => '1h' );
		$ads    = array( '_gcl_' => '3m', '__gads' => '13m', '__gpi' => '13m' );

		// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Addresses to recognize in the pages: nothing is loaded from them.
		$services = array(
			'Google Tag Manager'    => array( 'statistics marketing', array( 'googletagmanager.com/gtm.js', 'googletagmanager.com/ns.html' ), $google ),
			'Google Analytics'      => array( 'statistics', array( 'googletagmanager.com/gtag/js?id=G-', 'googletagmanager.com/gtag/js?id=UA-', 'google-analytics.com', 'gtag(\'config\', \'G-', 'gtag("config", "G-', 'gtag("config","G-', 'gtag(\'config\',\'G-' ), $google + array( 'cookies' => $ga ) ),
			'Google Ads'            => array( 'marketing', array( 'googletagmanager.com/gtag/js?id=AW-', 'googletagmanager.com/gtag/js?id=DC-', 'googleadservices.com', 'googletagservices.com', 'googlesyndication.com', 'doubleclick.net', 'gtag(\'config\', \'AW-', 'gtag("config", "AW-' ), $google + array( 'cookies' => $ads ) ),
			'Google tag'            => array( 'statistics marketing', array( 'googletagmanager.com/gtag/' ), $google + array( 'cookies' => $ga + $ads ) ),
			'Meta Pixel'            => array( 'marketing', array( 'connect.facebook.net', 'facebook.com/tr', 'fbq(' ), $meta + array( 'cookies' => array( '_fbp' => '3m', '_fbc' => '3m' ) ) ),
			'Facebook'              => array( 'marketing', array( 'facebook.com/plugins' ), $meta ),
			'Instagram'             => array( 'marketing', array( 'instagram.com/embed', 'instagram.com/p/', 'instagram.com/reel/' ), array( 'url' => 'https://privacycenter.instagram.com/policy' ) + $meta ),
			'Threads'               => array( 'marketing', array( 'threads.net/embed', 'threads.com/embed' ), $meta ),
			'TikTok'                => array( 'marketing', array( 'analytics.tiktok.com', 'tiktok.com/embed', 'ttq.load' ), array( 'by' => 'TikTok', 'url' => 'https://www.tiktok.com/legal/privacy-policy', 'cookies' => array( '_ttp' => '13m', '_tt_enable_cookie' => '13m' ) ) ),
			'X'                     => array( 'marketing', array( 'static.ads-twitter.com', 'platform.twitter.com', 'platform.x.com' ), array( 'by' => 'X', 'url' => 'https://x.com/privacy' ) ),
			'LinkedIn'              => array( 'marketing', array( 'snap.licdn.com', 'px.ads.linkedin.com', 'linkedin.com/embed', 'platform.linkedin.com' ), array( 'by' => 'LinkedIn', 'url' => 'https://www.linkedin.com/legal/privacy-policy', 'cookies' => array( 'li_fat_id' => '30d' ) ) ),
			'Pinterest'             => array( 'marketing', array( 's.pinimg.com/ct', 'ct.pinterest.com', 'assets.pinterest.com', 'pintrk(' ), array( 'by' => 'Pinterest', 'url' => 'https://policy.pinterest.com/privacy-policy', 'cookies' => array( '_pin_' => '1y', '_pinterest_' => '1y' ) ) ),
			'Snapchat'              => array( 'marketing', array( 'sc-static.net/scevent' ), array( 'by' => 'Snap', 'url' => 'https://values.snap.com/privacy/privacy-policy', 'cookies' => array( '_scid' => '13m' ) ) ),
			'Reddit'                => array( 'marketing', array( 'redditstatic.com/ads', 'embed.reddit.com' ), array( 'by' => 'Reddit', 'url' => 'https://www.reddit.com/policies/privacy-policy', 'cookies' => array( '_rdt_uuid' => '3m' ) ) ),
			'Quora'                 => array( 'marketing', array( 'a.quora.com/qevents' ), array( 'by' => 'Quora', 'url' => 'https://www.quora.com/about/privacy' ) ),
			'Tumblr'                => array( 'marketing', array( 'assets.tumblr.com', 'embed.tumblr.com' ), array( 'by' => 'Automattic', 'url' => 'https://www.tumblr.com/privacy' ) ),
			'Bluesky'               => array( 'marketing', array( 'embed.bsky.app' ), array( 'by' => 'Bluesky', 'url' => 'https://bsky.social/about/support/privacy-policy' ) ),
			'Microsoft Advertising' => array( 'marketing', array( 'bat.bing.com', 'bat.bing.net' ), array( 'by' => 'Microsoft', 'url' => 'https://privacy.microsoft.com/privacystatement', 'cookies' => array( '_uetsid' => '1d', '_uetvid' => '13m', '_uetmsclkid' => '3m' ) ) ),
			'Microsoft Clarity'     => array( 'statistics', array( 'clarity.ms' ), array( 'by' => 'Microsoft', 'url' => 'https://privacy.microsoft.com/privacystatement', 'cookies' => array( '_clck' => '1y', '_clsk' => '1d' ) ) ),
			'Hotjar'                => array( 'statistics', array( 'static.hotjar.com', 'script.hotjar.com' ), array( 'by' => 'Contentsquare', 'url' => 'https://www.hotjar.com/legal/policies/privacy/', 'cookies' => array( '_hjSessionUser_' => '1y', '_hjSession_' => '1h', '_hj' => '1y' ) ) ),
			'Contentsquare'         => array( 'statistics', array( 't.contentsquare.net' ), array( 'by' => 'Contentsquare', 'url' => 'https://contentsquare.com/privacy-center/', 'cookies' => array( '_cs_' => '13m' ) ) ),
			'Yandex Metrica'        => array( 'statistics', array( 'mc.yandex.' ), array( 'by' => 'Yandex', 'url' => 'https://yandex.com/legal/confidential/', 'cookies' => array( '_ym_' => '1y' ) ) ),
			'Matomo Cloud'          => array( 'statistics', array( 'cdn.matomo.cloud' ), array( 'by' => 'InnoCraft', 'url' => 'https://matomo.org/matomo-cloud-privacy-policy/', 'cookies' => array( '_pk_id' => '13m', '_pk_ses' => '1h', '_pk_' => '13m' ) ) ),
			'Jetpack Stats'         => array( 'statistics', array( 'stats.wp.com/e-', 'stats.wp.com/s-' ), array( 'by' => 'Automattic', 'url' => 'https://automattic.com/privacy/' ) ),
			'Mixpanel'              => array( 'statistics', array( 'cdn.mxpnl.com', 'cdn4.mxpnl.com' ), array( 'by' => 'Mixpanel', 'url' => 'https://mixpanel.com/legal/privacy-policy', 'cookies' => array( 'mp_' => '1y' ) ) ),
			'Amplitude'             => array( 'statistics', array( 'cdn.amplitude.com', 'cdn.eu.amplitude.com' ), array( 'by' => 'Amplitude', 'url' => 'https://amplitude.com/privacy', 'cookies' => array( 'AMP_' => '1y' ) ) ),
			'Heap'                  => array( 'statistics', array( 'cdn.heapanalytics.com', 'heapanalytics.com/js' ), array( 'by' => 'Contentsquare', 'url' => 'https://www.heap.io/privacy', 'cookies' => array( '_hp2_' => '13m' ) ) ),
			'Segment'               => array( 'statistics marketing', array( 'cdn.segment.com' ), array( 'by' => 'Twilio', 'url' => 'https://www.twilio.com/en-us/legal/privacy', 'cookies' => array( 'ajs_' => '1y' ) ) ),
			'FullStory'             => array( 'statistics', array( 'edge.fullstory.com', 'fullstory.com/s/fs.js' ), array( 'by' => 'FullStory', 'url' => 'https://www.fullstory.com/legal/privacy-policy/', 'cookies' => array( 'fs_uid' => '1y', 'fs_lua' => '1h' ) ) ),
			'Mouseflow'             => array( 'statistics', array( 'cdn.mouseflow.com' ), array( 'by' => 'Mouseflow', 'url' => 'https://mouseflow.com/privacy/', 'cookies' => array( 'mf_' => '3m' ) ) ),
			'Lucky Orange'          => array( 'statistics', array( '.luckyorange.com', '.luckyorange.net' ), array( 'by' => 'Lucky Orange', 'url' => 'https://www.luckyorange.com/legal/privacy-policy', 'cookies' => array( '_lo_' => '1y' ) ) ),
			'Crazy Egg'             => array( 'statistics', array( 'script.crazyegg.com' ), array( 'by' => 'Crazy Egg', 'url' => 'https://www.crazyegg.com/privacy', 'cookies' => array( '_ce.' => '1y' ) ) ),
			'Smartlook'             => array( 'statistics', array( 'web-sdk.smartlook.com', 'rec.smartlook.com' ), array( 'by' => 'Cisco', 'url' => 'https://www.cisco.com/c/en/us/about/legal/privacy-full.html' ) ),
			'StatCounter'           => array( 'statistics', array( 'statcounter.com/counter', 'c.statcounter.com' ), array( 'by' => 'StatCounter', 'url' => 'https://statcounter.com/about/legal/', 'cookies' => array( 'sc_is_visitor_unique' => '2y' ) ) ),
			'Piwik PRO'             => array( 'statistics', array( '.piwik.pro' ), array( 'by' => 'Piwik PRO', 'url' => 'https://piwik.pro/privacy-policy/' ) ),
			'PostHog'               => array( 'statistics', array( '.i.posthog.com', 'app.posthog.com' ), array( 'by' => 'PostHog', 'url' => 'https://posthog.com/privacy', 'cookies' => array( 'ph_' => '1y' ) ) ),
			'Adobe Analytics'       => array( 'statistics marketing', array( 'assets.adobedtm.com', '.omtrdc.net' ), array( 'by' => 'Adobe', 'url' => 'https://www.adobe.com/privacy/policy.html', 'cookies' => array( 'AMCV_' => '13m', 's_vi' => '2y' ) ) ),
			'VWO'                   => array( 'statistics', array( 'dev.visualwebsiteoptimizer.com' ), array( 'by' => 'Wingify', 'url' => 'https://vwo.com/privacy-policy/', 'cookies' => array( '_vwo_' => '1y', '_vis_opt_' => '3m' ) ) ),
			'Optimizely'            => array( 'statistics', array( 'cdn.optimizely.com' ), array( 'by' => 'Optimizely', 'url' => 'https://www.optimizely.com/legal/privacy-notice/', 'cookies' => array( 'optimizely' => '6m' ) ) ),
			'AB Tasty'              => array( 'statistics', array( 'try.abtasty.com' ), array( 'by' => 'AB Tasty', 'url' => 'https://www.abtasty.com/privacy-policy/', 'cookies' => array( 'ABTasty' => '13m' ) ) ),
			'Parse.ly'              => array( 'statistics', array( 'cdn.parsely.com' ), array( 'by' => 'Automattic', 'url' => 'https://www.parse.ly/privacy-policy/', 'cookies' => array( '_parsely_' => '13m' ) ) ),
			'Chartbeat'             => array( 'statistics', array( 'static.chartbeat.com' ), array( 'by' => 'Chartbeat', 'url' => 'https://chartbeat.com/privacy/', 'cookies' => array( '_chartbeat' => '13m', '_cb' => '13m' ) ) ),
			'ShinyStat'             => array( 'statistics', array( 'shinystat.com', 'shinystat.it' ), array( 'by' => 'Triboo', 'url' => 'https://www.shinystat.com/en/privacy.html' ) ),
			'Histats'               => array( 'statistics', array( 'histats.com' ), array( 'by' => 'Histats', 'url' => 'https://www.histats.com/' ) ),
			'Piano Analytics'       => array( 'statistics', array( 'tag.aticdn.net' ), array( 'by' => 'Piano', 'url' => 'https://piano.io/privacy-policy/' ) ),
			'Quantcast'             => array( 'marketing', array( 'quantserve.com' ), array( 'by' => 'Quantcast', 'url' => 'https://www.quantcast.com/privacy/', 'cookies' => array( '__qca' => '13m' ) ) ),
			'Comscore'              => array( 'marketing', array( 'scorecardresearch.com' ), array( 'by' => 'Comscore', 'url' => 'https://www.comscore.com/About/Privacy-Policy' ) ),
			'HubSpot'               => array( 'marketing', array( '.hs-scripts.com', '.hs-analytics.net', '.hsforms.net', '.hs-banner.com' ), array( 'by' => 'HubSpot', 'url' => 'https://legal.hubspot.com/privacy-policy', 'cookies' => array( 'hubspotutk' => '6m', '__hstc' => '6m', '__hssc' => '1h', '__hssrc' => 's' ) ) ),
			'Klaviyo'               => array( 'marketing', array( 'static.klaviyo.com' ), array( 'by' => 'Klaviyo', 'url' => 'https://www.klaviyo.com/legal/privacy', 'cookies' => array( '__kla_id' => '2y' ) ) ),
			'Mailchimp'             => array( 'marketing', array( 'chimpstatic.com' ), array( 'by' => 'Intuit', 'url' => 'https://www.intuit.com/privacy/statement/' ) ),
			'ActiveCampaign'        => array( 'marketing', array( 'trackcmp.net' ), array( 'by' => 'ActiveCampaign', 'url' => 'https://www.activecampaign.com/legal/privacy-policy' ) ),
			'Brevo'                 => array( 'marketing', array( 'sibautomation.com', 'cdn.brevo.com/js' ), array( 'by' => 'Brevo', 'url' => 'https://www.brevo.com/legal/privacypolicy/', 'cookies' => array( 'sib_cuid' => '6m' ) ) ),
			'Omnisend'              => array( 'marketing', array( 'omnisnippet1.com' ), array( 'by' => 'Omnisend', 'url' => 'https://www.omnisend.com/privacy/', 'cookies' => array( 'omnisend' => '1y' ) ) ),
			'Drip'                  => array( 'marketing', array( 'tag.getdrip.com' ), array( 'by' => 'Drip', 'url' => 'https://www.drip.com/privacy', 'cookies' => array( '_drip_client_' => '2y' ) ) ),
			'Marketo'               => array( 'marketing', array( 'munchkin.marketo.net' ), array( 'by' => 'Adobe', 'url' => 'https://www.adobe.com/privacy/policy.html', 'cookies' => array( '_mkto_trk' => '2y' ) ) ),
			'Pardot'                => array( 'marketing', array( 'pi.pardot.com', 'cdn.pardot.com' ), array( 'by' => 'Salesforce', 'url' => 'https://www.salesforce.com/company/legal/privacy/', 'cookies' => array( 'visitor_id' => '1y' ) ) ),
			'Leadfeeder'            => array( 'marketing', array( '.lfeeder.com' ), array( 'by' => 'Dealfront', 'url' => 'https://www.leadfeeder.com/privacy/', 'cookies' => array( '_lfa' => '2y' ) ) ),
			'OptinMonster'          => array( 'marketing', array( 'a.omappapi.com', 'a.opmnstr.com' ), array( 'by' => 'OptinMonster', 'url' => 'https://optinmonster.com/privacy/', 'cookies' => array( '_omapp' => '1y', 'om-' => '1y' ) ) ),
			'Privy'                 => array( 'marketing', array( 'widget.privy.com' ), array( 'by' => 'Privy', 'url' => 'https://www.privy.com/privacy-policy', 'cookies' => array( '_privy_' => '1y' ) ) ),
			'ManyChat'              => array( 'marketing', array( 'widget.manychat.com' ), array( 'by' => 'ManyChat', 'url' => 'https://manychat.com/legal/privacy' ) ),
			'Criteo'                => array( 'marketing', array( 'static.criteo.net', 'dynamic.criteo.com' ), array( 'by' => 'Criteo', 'url' => 'https://www.criteo.com/privacy/', 'cookies' => array( 'cto_bundle' => '13m' ) ) ),
			'Taboola'               => array( 'marketing', array( 'cdn.taboola.com' ), array( 'by' => 'Taboola', 'url' => 'https://www.taboola.com/policies/privacy-policy' ) ),
			'Outbrain'              => array( 'marketing', array( 'amplify.outbrain.com', 'widgets.outbrain.com' ), array( 'by' => 'Outbrain', 'url' => 'https://www.outbrain.com/privacy/' ) ),
			'AdRoll'                => array( 'marketing', array( 's.adroll.com' ), array( 'by' => 'NextRoll', 'url' => 'https://www.nextroll.com/privacy', 'cookies' => array( '__adroll' => '13m', '__ar_v4' => '1y' ) ) ),
			'Amazon Ads'            => array( 'marketing', array( 'amazon-adsystem.com' ), array( 'by' => 'Amazon', 'url' => 'https://www.amazon.com/privacy' ) ),
			'Awin'                  => array( 'marketing', array( 'dwin1.com' ), array( 'by' => 'Awin', 'url' => 'https://www.awin.com/gb/privacy', 'cookies' => array( '_aw_' => '30d' ) ) ),
			'Tradedoubler'          => array( 'marketing', array( '.tradedoubler.com' ), array( 'by' => 'Tradedoubler', 'url' => 'https://www.tradedoubler.com/privacy-policy/' ) ),
			'YouTube'               => array( 'marketing', array( 'youtube.com/embed', 'youtube-nocookie.com/embed', 'youtube.com/iframe_api', 'youtube.com/player_api' ), $google + array( 'cookies' => array( 'VISITOR_INFO1_LIVE' => '6m', 'YSC' => 's' ) ) ),
			'Vimeo'                 => array( 'marketing', array( 'player.vimeo.com' ), array( 'by' => 'Vimeo', 'url' => 'https://vimeo.com/privacy', 'cookies' => array( 'vuid' => '2y' ) ) ),
			'Dailymotion'           => array( 'marketing', array( 'dailymotion.com/embed', 'geo.dailymotion.com' ), array( 'by' => 'Dailymotion', 'url' => 'https://legal.dailymotion.com/en/privacy-policy/' ) ),
			'Twitch'                => array( 'marketing', array( 'player.twitch.tv', 'embed.twitch.tv' ), array( 'by' => 'Twitch', 'url' => 'https://legal.twitch.com/legal/privacy-notice/' ) ),
			'Wistia'                => array( 'marketing', array( 'fast.wistia.com', 'fast.wistia.net' ), array( 'by' => 'Wistia', 'url' => 'https://wistia.com/privacy' ) ),
			'Loom'                  => array( 'marketing', array( 'loom.com/embed' ), array( 'by' => 'Atlassian', 'url' => 'https://www.atlassian.com/legal/privacy-policy' ) ),
			'Spotify'               => array( 'marketing', array( 'open.spotify.com/embed' ), array( 'by' => 'Spotify', 'url' => 'https://www.spotify.com/legal/privacy-policy/' ) ),
			'SoundCloud'            => array( 'marketing', array( 'w.soundcloud.com' ), array( 'by' => 'SoundCloud', 'url' => 'https://soundcloud.com/pages/privacy' ) ),
			'Deezer'                => array( 'marketing', array( 'widget.deezer.com' ), array( 'by' => 'Deezer', 'url' => 'https://www.deezer.com/legal/personal-datas' ) ),
			'Mixcloud'              => array( 'marketing', array( 'mixcloud.com/widget', 'player-widget.mixcloud.com' ), array( 'by' => 'Mixcloud', 'url' => 'https://www.mixcloud.com/privacy/' ) ),
			'Spreaker'              => array( 'marketing', array( 'widget.spreaker.com' ), array( 'by' => 'iHeartMedia', 'url' => 'https://www.spreaker.com/privacy' ) ),
			'Issuu'                 => array( 'marketing', array( 'issuu.com/embed', 'e.issuu.com' ), array( 'by' => 'Issuu', 'url' => 'https://issuu.com/legal/privacy' ) ),
			'Giphy'                 => array( 'marketing', array( 'giphy.com/embed' ), array( 'by' => 'Giphy', 'url' => 'https://support.giphy.com/hc/en-us/articles/360032872931-GIPHY-Privacy-Policy' ) ),
			'Trustpilot'            => array( 'marketing', array( 'widget.trustpilot.com' ), array( 'by' => 'Trustpilot', 'url' => 'https://corporate.trustpilot.com/legal/for-reviewers/privacy-policy-end-user' ) ),
			'Tripadvisor'           => array( 'marketing', array( 'jscache.com', 'tripadvisor.com/wejs' ), array( 'by' => 'Tripadvisor', 'url' => 'https://tripadvisor.mediaroom.com/us-privacy-policy' ) ),
			'Yotpo'                 => array( 'marketing', array( '.yotpo.com' ), array( 'by' => 'Yotpo', 'url' => 'https://www.yotpo.com/privacy-policy/' ) ),
			'Disqus'                => array( 'marketing', array( '.disqus.com/embed.js', '.disqus.com/count.js' ), array( 'by' => 'Disqus', 'url' => 'https://help.disqus.com/en/articles/1717103-disqus-privacy-policy' ) ),
			'ShareThis'             => array( 'marketing', array( 'platform-api.sharethis.com' ), array( 'by' => 'ShareThis', 'url' => 'https://sharethis.com/privacy/' ) ),
			'AddToAny'              => array( 'marketing', array( 'static.addtoany.com' ), array( 'by' => 'AddToAny', 'url' => 'https://www.addtoany.com/privacy' ) ),
			'Elfsight'              => array( 'marketing', array( 'static.elfsight.com', 'apps.elfsight.com' ), array( 'by' => 'Elfsight', 'url' => 'https://elfsight.com/privacy-policy/' ) ),
			'Google Maps'           => array( 'preferences', array( 'google.com/maps', 'maps.google.', 'maps.googleapis.com' ), $google + array( 'cookies' => array( 'NID' => '6m' ) ) ),
			'Google Translate'      => array( 'preferences', array( 'translate.google.com/translate_a', 'translate_a/element.js' ), $google + array( 'cookies' => array( 'googtrans' => 's' ) ) ),
			'Bing Maps'             => array( 'preferences', array( 'bing.com/maps/embed' ), array( 'by' => 'Microsoft', 'url' => 'https://privacy.microsoft.com/privacystatement' ) ),
			'Calendly'              => array( 'preferences', array( 'assets.calendly.com', 'calendly.com/' ), array( 'by' => 'Calendly', 'url' => 'https://calendly.com/legal/privacy-notice' ) ),
			'Tawk.to'               => array( 'preferences', array( 'embed.tawk.to' ), array( 'by' => 'tawk.to', 'url' => 'https://www.tawk.to/privacy-policy/', 'cookies' => array( 'twk_' => '6m', 'TawkConnectionTime' => 's' ) ) ),
			'Intercom'              => array( 'preferences', array( 'widget.intercom.io' ), array( 'by' => 'Intercom', 'url' => 'https://www.intercom.com/legal/privacy', 'cookies' => array( 'intercom-' => '9m' ) ) ),
			'Crisp'                 => array( 'preferences', array( 'client.crisp.chat' ), array( 'by' => 'Crisp', 'url' => 'https://crisp.chat/en/privacy/', 'cookies' => array( 'crisp-client' => '6m' ) ) ),
			'Zendesk'               => array( 'preferences', array( 'static.zdassets.com' ), array( 'by' => 'Zendesk', 'url' => 'https://www.zendesk.com/company/agreements-and-terms/privacy-notice/', 'cookies' => array( '__zlcmid' => '1y' ) ) ),
			'LiveChat'              => array( 'preferences', array( 'cdn.livechatinc.com' ), array( 'by' => 'Text', 'url' => 'https://www.text.com/legal/privacy-policy/', 'cookies' => array( '__lc_' => '2y' ) ) ),
			'Tidio'                 => array( 'preferences', array( 'code.tidio.co' ), array( 'by' => 'Tidio', 'url' => 'https://www.tidio.com/privacy-policy/' ) ),
			'Drift'                 => array( 'preferences', array( 'js.driftt.com' ), array( 'by' => 'Salesloft', 'url' => 'https://www.salesloft.com/privacy-notice', 'cookies' => array( 'drift' => '2y' ) ) ),
			'Olark'                 => array( 'preferences', array( 'static.olark.com' ), array( 'by' => 'Olark', 'url' => 'https://www.olark.com/privacy-policy', 'cookies' => array( '_okdetect' => 's', 'hblid' => '2y', 'olfsk' => '2y' ) ) ),
			'Smartsupp'             => array( 'preferences', array( 'smartsuppchat.com' ), array( 'by' => 'Smartsupp', 'url' => 'https://www.smartsupp.com/help/privacy/', 'cookies' => array( 'ssupp' => '6m' ) ) ),
			'JivoChat'              => array( 'preferences', array( 'code.jivosite.com', 'code.jivo' ), array( 'by' => 'JivoChat', 'url' => 'https://www.jivochat.com/files/privacy_policy.pdf' ) ),
			'Freshchat'             => array( 'preferences', array( '.freshchat.com' ), array( 'by' => 'Freshworks', 'url' => 'https://www.freshworks.com/privacy/' ) ),
			'Help Scout'            => array( 'preferences', array( 'beacon-v2.helpscout.net' ), array( 'by' => 'Help Scout', 'url' => 'https://www.helpscout.com/company/legal/privacy/' ) ),
			'Gorgias'               => array( 'preferences', array( 'config.gorgias.chat' ), array( 'by' => 'Gorgias', 'url' => 'https://www.gorgias.com/legal/privacy' ) ),
			// Writes where the buyer came from in cookies, to show it in the orders.
			'Order attribution'     => array( 'marketing', array( 'js/sourcebuster/sourcebuster', 'frontend/order-attribution' ), array( 'cookies' => array( 'sbjs_' => 's' ) ) ),
		);

		// What it depends on is known only by who runs the site.
		$form     = __( 'Visitors fill in or book something here. If the site can’t do without it, it is needed.', 'openplug-consent' );
		$counts   = __( 'Counts visits, and says it does so without cookies. Many sites run it without asking.', 'openplug-consent' );
		$robots   = __( 'Keeps robots out of your forms. If it waits for a yes, forms may not work until then. Some authorities want the yes anyway.', 'openplug-consent' );
		$services = $services + array(
			'Google reCAPTCHA'         => array( '', array( 'google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha.net' ), $google + array( 'hint' => $robots, 'suggest' => 'necessary' ) ),
			'hCaptcha'                 => array( '', array( 'hcaptcha.com' ), array( 'by' => 'Intuition Machines', 'url' => 'https://www.hcaptcha.com/privacy', 'hint' => $robots, 'suggest' => 'necessary' ) ),
			'Matomo'                   => array( '', array( '/matomo.js', '/piwik.js', '_paq.push' ), array( 'cookies' => array( '_pk_id' => '13m', '_pk_ses' => '1h', '_pk_' => '13m' ), 'hint' => __( 'Counts visits on a server of yours. It can work without cookies: if you set it that way, it may be needed only.', 'openplug-consent' ), 'suggest' => 'statistics' ) ),
			'Plausible'                => array( '', array( 'plausible.io/js' ), array( 'by' => 'Plausible Insights', 'url' => 'https://plausible.io/data-policy', 'hint' => $counts, 'suggest' => 'necessary' ) ),
			'Fathom'                   => array( '', array( 'cdn.usefathom.com' ), array( 'by' => 'Conva Ventures', 'url' => 'https://usefathom.com/privacy', 'hint' => $counts, 'suggest' => 'necessary' ) ),
			'Simple Analytics'         => array( '', array( 'scripts.simpleanalyticscdn.com' ), array( 'by' => 'Simple Analytics', 'url' => 'https://docs.simpleanalytics.com/what-we-collect', 'hint' => $counts, 'suggest' => 'necessary' ) ),
			'Umami'                    => array( '', array( 'cloud.umami.is' ), array( 'by' => 'Umami', 'url' => 'https://umami.is/privacy', 'hint' => $counts, 'suggest' => 'necessary' ) ),
			'Cloudflare Web Analytics' => array( '', array( 'static.cloudflareinsights.com' ), array( 'by' => 'Cloudflare', 'url' => 'https://www.cloudflare.com/privacypolicy/', 'hint' => $counts, 'suggest' => 'necessary' ) ),
			'Typeform'                 => array( '', array( 'embed.typeform.com', '.typeform.com/to/' ), array( 'by' => 'Typeform', 'url' => 'https://www.typeform.com/legal/privacy-policy', 'hint' => $form, 'suggest' => 'preferences' ) ),
			'Jotform'                  => array( '', array( 'jotform.com/jsform', 'form.jotform.com' ), array( 'by' => 'Jotform', 'url' => 'https://www.jotform.com/privacy/', 'hint' => $form, 'suggest' => 'preferences' ) ),
			'Google Forms'             => array( '', array( 'docs.google.com/forms' ), $google + array( 'hint' => $form, 'suggest' => 'preferences' ) ),
			'Google Calendar'          => array( '', array( 'calendar.google.com/calendar' ), $google + array( 'hint' => $form, 'suggest' => 'preferences' ) ),
			'Acuity Scheduling'        => array( '', array( 'acuityscheduling.com' ), array( 'by' => 'Squarespace', 'url' => 'https://www.squarespace.com/privacy', 'hint' => $form, 'suggest' => 'preferences' ) ),
			'Eventbrite'               => array( '', array( 'eventbrite.com/static/widgets' ), array( 'by' => 'Eventbrite', 'url' => 'https://www.eventbrite.com/l/legalterms/', 'hint' => $form, 'suggest' => 'preferences' ) ),
			'OpenTable'                => array( '', array( 'opentable.com/widget' ), array( 'by' => 'OpenTable', 'url' => 'https://www.opentable.com/legal/privacy-policy', 'hint' => $form, 'suggest' => 'preferences' ) ),
			'TheFork'                  => array( '', array( 'widget.thefork.com' ), array( 'by' => 'TheFork', 'url' => 'https://www.thefork.com/legal', 'hint' => $form, 'suggest' => 'preferences' ) ),
			'OpenStreetMap'            => array( '', array( 'openstreetmap.org/export/embed' ), array( 'by' => 'OpenStreetMap Foundation', 'url' => 'https://osmfoundation.org/wiki/Privacy_Policy', 'hint' => __( 'A map, without advertising. Its server sees the address of who looks at it.', 'openplug-consent' ), 'suggest' => 'preferences' ) ),
			'Stripe'                   => array( 'necessary', array( 'js.stripe.com', 'm.stripe.network' ), array( 'by' => 'Stripe', 'url' => 'https://stripe.com/privacy', 'cookies' => array( '__stripe_mid' => '1y', '__stripe_sid' => '1h' ) ) ),
			'PayPal'                   => array( 'necessary', array( 'paypal.com/sdk', 'paypalobjects.com' ), array( 'by' => 'PayPal', 'url' => 'https://www.paypal.com/webapps/mpp/ua/privacy-full' ) ),
			'Klarna'                   => array( 'necessary', array( '.klarnacdn.net', 'js.klarna.com' ), array( 'by' => 'Klarna', 'url' => 'https://www.klarna.com/international/privacy-policy/' ) ),
			'Mollie'                   => array( 'necessary', array( 'js.mollie.com' ), array( 'by' => 'Mollie', 'url' => 'https://www.mollie.com/legal/privacy' ) ),
			'Google Pay'               => array( 'necessary', array( 'pay.google.com' ), $google ),
			'Apple Pay'                => array( 'necessary', array( 'applepay.cdn-apple.com' ), array( 'by' => 'Apple', 'url' => 'https://www.apple.com/legal/privacy/' ) ),
			'Cloudflare Turnstile'     => array( 'necessary', array( 'challenges.cloudflare.com' ), array( 'by' => 'Cloudflare', 'url' => 'https://www.cloudflare.com/privacypolicy/' ) ),
			// Only files: they write nothing in the browser.
			'Shared files'             => array( 'necessary', array( 'cdnjs.cloudflare.com', 'cdn.jsdelivr.net', 'unpkg.com', 'code.jquery.com', 'ajax.googleapis.com', 'maxcdn.bootstrapcdn.com', 'stackpath.bootstrapcdn.com', 'cdn.tailwindcss.com', 'use.fontawesome.com', 'kit.fontawesome.com', 's.w.org', 'c0.wp.com', 's0.wp.com' ), array( 'files' => true ) ),
		);
		// phpcs:enable
	}
	$all = $services;

	// The shop asks by itself when there is an interface to ask: see banner.php.
	if ( function_exists( 'wp_has_consent' ) ) {
		unset( $all['Order attribution'] );
	}

	/**
	 * Filters the known services.
	 *
	 * @param array $services Name => array( categories separated by spaces, pieces of text, what to tell about it ). The third can miss.
	 */
	return apply_filters( 'openplug_consent_services', $all );
}

/**
 * The known services that wait for a yes.
 *
 * @return array
 */
function held_services() {
	return array_filter(
		services(),
		static function ( $service ) {
			return '' !== $service[0] && 'necessary' !== $service[0];
		}
	);
}

/**
 * What to tell about a service.
 *
 * @param string $name Name.
 * @return array by, url, cookies, hint, suggest: only those known.
 */
function about( $name ) {
	$services = services();
	return isset( $services[ $name ][2] ) ? (array) $services[ $name ][2] : array();
}

/**
 * Cookies that are not of a service: what they are for, and for how long.
 *
 * @return array Beginning of the name => purpose, how long.
 */
function common_cookies() {
	return array(
		'openplug_consent'            => array( 'necessary', '' ),
		'wordpress_'                  => array( 'necessary', 's' ),
		'wp-settings'                 => array( 'necessary', '1y' ),
		'wp-wpml_'                    => array( 'necessary', '1d' ),
		'pll_language'                => array( 'necessary', '1y' ),
		'wp_lang'                     => array( 'necessary', 's' ),
		'wp-postpass_'                => array( 'necessary', '10d' ),
		'wp_consent_'                 => array( 'necessary', '1m' ),
		'PHPSESSID'                   => array( 'necessary', 's' ),
		'woocommerce_cart_hash'       => array( 'necessary', 's' ),
		'woocommerce_items_in_cart'   => array( 'necessary', 's' ),
		'woocommerce_recently_viewed' => array( 'preferences', 's' ),
		'wp_woocommerce_session_'     => array( 'necessary', '2d' ),
		'store_notice'                => array( 'necessary', 's' ),
		'comment_author'              => array( 'necessary', '1y' ),
		'__cf_bm'                     => array( 'necessary', '1h' ),
		'cf_clearance'                => array( 'necessary', '1y' ),
		'__cflb'                      => array( 'necessary', '1d' ),
		'AWSALB'                      => array( 'necessary', '7d' ),
		'wfwaf-'                      => array( 'necessary', '1y' ),
		'wordfence_'                  => array( 'necessary', '1y' ),
		'tk_'                         => array( 'statistics', '1y' ),
	);
}

/**
 * What a cookie is, from its name.
 *
 * @param string $name Name.
 * @return array{0:string,1:string,2:string}|null Service (empty: this site), purpose, how long. Null when nobody knows.
 */
function cookie_info( $name ) {
	static $known = null;
	if ( null === $known ) {
		$known = array();
		foreach ( common_cookies() as $start => $cookie ) {
			$known[ $start ] = array( '', $cookie[0], $cookie[1] );
		}
		foreach ( services() as $service => $data ) {
			foreach ( isset( $data[2]['cookies'] ) ? $data[2]['cookies'] : array() as $start => $time ) {
				$known += array( $start => array( $service, $data[0] ? $data[0] : ( isset( $data[2]['suggest'] ) ? $data[2]['suggest'] : '' ), $time ) );
			}
		}
	}
	$best = null;
	foreach ( $known as $start => $cookie ) {
		if ( 0 === strpos( $name, (string) $start ) && ( null === $best || strlen( $start ) > strlen( $best ) ) ) {
			$best = (string) $start;
		}
	}
	return null === $best ? null : $known[ $best ];
}

/**
 * What to look for, in the order that counts: exceptions, rules of the site, known services.
 *
 * @param bool|null $everything True: from now on every service we know, whatever the settings hold back. It is for
 *                              looking at the site. False: back to the settings.
 * @return array{never:string[],own:array,known:array} Rules are piece of text, purposes, name.
 */
function rules( $everything = null ) {
	static $rules = array();
	static $all   = false;
	static $age   = 0;
	$all          = null === $everything ? $all : (bool) $everything;
	if ( forget_rules( true ) !== $age ) {
		$rules = array();
		$age   = forget_rules( true );
	}
	if ( isset( $rules[ (int) $all ] ) ) {
		return $rules[ (int) $all ];
	}
	$held  = held_services();
	$names = array();
	foreach ( services() as $name => $service ) {
		$names += array_fill_keys( array_map( 'strtolower', $service[1] ), $name );
	}
	$new = array(
		'never' => $all ? array() : array_values( array_filter( array_map( 'strtolower', (array) settings()->get( 'never' ) ), 'strlen' ) ),
		'own'   => array(),
		'known' => array(),
	);
	foreach ( array_keys( categories( true ) ) as $category ) {
		foreach ( array_filter( (array) settings()->get( $category ), 'strlen' ) as $piece ) {
			$low          = strtolower( $piece );
			$new['own'][] = array( $low, $category, isset( $names[ $low ] ) ? $names[ $low ] : $piece );
		}
	}
	foreach ( $all || settings()->get( 'known' ) ? $held : array() as $name => $service ) {
		// With Consent Mode "signals", Google's own tags run at once and hold back by themselves.
		if ( ! $all && 'signals' === settings()->get( 'google' ) && in_array( $name, google_tags(), true ) ) {
			continue;
		}
		foreach ( $service[1] as $piece ) {
			$new['known'][] = array( strtolower( $piece ), $service[0], $name );
		}
	}
	$rules[ (int) $all ] = $new;
	return $new;
}

/**
 * The settings have changed: the rules are to be read again.
 *
 * @param mixed $ask True only asks how many times it has happened.
 * @return int
 */
function forget_rules( $ask = null ) {
	static $times = 0;
	if ( true !== $ask ) {
		++$times;
	}
	return $times;
}

/**
 * Services of Google that follow Consent Mode.
 *
 * @return string[]
 */
function google_tags() {
	return array( 'Google Tag Manager', 'Google Analytics', 'Google Ads', 'Google tag' );
}

/**
 * Writes the addresses that Google has in each country, such as google.it and google.co.uk, as google.com.
 * The same is in assets/guard.js.
 *
 * @param string $text Address or code, in small letters.
 * @return string
 */
function same_google( $text ) {
	return false === strpos( $text, 'google.' ) ? $text : preg_replace( '/(?<![a-z\d-])google\.(?:(?:com?\.)?[a-z]{2}|cat)(?![a-z\d.-])/', 'google.com', $text );
}

/**
 * Services found in a piece of page. An address is one service, a piece of code can start several.
 *
 * @param string $text    Address or code.
 * @param bool   $is_code Whether it is code.
 * @return array Name => purposes separated by spaces: one of them is enough.
 */
function find_services( $text, $is_code = false ) {
	$text  = strtolower( $text );
	$plain = same_google( $text );
	$rules = rules();
	foreach ( $rules['never'] as $piece ) {
		if ( false !== strpos( $text, $piece ) || false !== strpos( $plain, $piece ) ) {
			return array();
		}
	}
	foreach ( $rules['own'] as $rule ) {
		if ( false !== strpos( $text, $rule[0] ) || false !== strpos( $plain, $rule[0] ) ) {
			return array( $rule[2] => $rule[1] );
		}
	}
	$found = array();
	$seen  = '';
	foreach ( $rules['known'] as $rule ) {
		// Seen already: a general address after a more precise one says nothing new.
		if ( isset( $found[ $rule[2] ] ) || false === strpos( $plain, $rule[0] ) || false !== strpos( $seen, $rule[0] ) ) {
			continue;
		}
		$found[ $rule[2] ] = $rule[1];
		$seen             .= $rule[0] . "\n";
		if ( ! $is_code ) {
			break;
		}
	}
	return $found;
}
