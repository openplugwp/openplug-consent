=== OPConsent ===
Contributors: openplugwp
Tags: cookie banner, consent, gdpr
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Cookie banner that holds back scripts, videos and maps until visitors agree.

== Description ==

The banner asks. Until the visitor agrees, scripts that need consent don't run.

= Features =

* Recognizes more than 100 services, such as Google Analytics, Meta Pixel, YouTube and Google Maps, and holds them back until the yes.
* Scans your pages as a visitor sees them, lists what they use, and asks you about what it does not know: one click each.
* Holds back what another script adds to the page too, as page builders and themes do with videos and counters.
* Reject and Accept look the same, and the X in the corner is a no.
* Six ready looks, or your own colors, shown over your home page while you choose. The text can always be read.
* Ready words in 28 languages, in the language of each page. You can change every one.
* A page with the list of your services, their cookies and how long they last, always up to date.
* Looks at your site every week and says what is wrong, with the button that solves it.
* The rules that follow from the country you are based in, in plain words.
* Names the purposes before the choice. Inside each, visitors can choose service by service: YouTube yes, advertising no.
* In place of a video or a map that waits: its picture or a drawing, its title, and two buttons, to show only that one or that service always.
* Google Consent Mode v2 and the WP Consent API.
* Shows how many accept, refuse or choose, day by day and for each purpose.
* Keeps proof of the choices: a random number, the choice, the time, and the exact words the banner had. To search, to print, to download.
* Lets visitors change their mind. A no deletes the known cookies, also those from before the banner was there.
* Can follow the "do not sell or share" signal of the browser (GPC).
* Works with page caches: the choice is applied in the browser.

= In your policy page =

* `[openplug_consent_services]` lists the services your site uses, with their cookies.
* `[openplug_consent_button]` opens the banner again.

= What it leaves out =

* It does not write your privacy or cookie policy. The list of services is a part of it, not all.
* It recognizes services by their address. One it does not know starts at once until you say what it is for.
* A scan reads up to 60 pages. What is on the others is recognized when people open them.
* Not everything a script does can be stopped. One that is not held back can still send data by itself (with `fetch` or `sendBeacon`), or add things in ways we do not see, such as inside a web component. When you open the page of the plugin, your browser looks for it on your home page and says it: hold back that script, or turn it off.
* What only a browser can see is checked only when you open the page of the plugin, not by the weekly check, and only on the home page. An ad blocker in your browser can hide it.
* A scan can't say what is gone from a site with more pages than it reads. A service not seen for long is marked, and you take it off the list with a button.
* Some browsers forget the choice after a few days, and ask again sooner.
* Cookies set by your server are listed, not stopped.
* The cookies of a service are those we know, and a service can change them: beside it there is the link to what its company says.
* It asks everybody in the same way: it does not find out where a visitor is.
* Forms, bookings, captchas and counters without cookies are not held back by themselves, because it depends on the site: it asks you.
* The ready words were written by us, and not all were read by who speaks the language: a correction is welcome.
* It is a tool, not legal advice, and a banner alone does not make a site compliant: check with who takes care of your privacy that the texts and purposes fit your site.

= For developers =

* `openplug_consent_services` filters the known services.
* `openplug_consent_cookies` filters the cookies deleted when consent is taken back.
* `openplug_text` filters each text for visitors, with its name and its language.
* `openplug_languages` and `openplug_current_language` say which languages the site has, if no plugin we know does.
* `openplug_consent_clear_caches` runs when the pages kept by a cache are old: clear yours there.
* `openplug_visitor_pause` filters the seconds between two pages of the scan.
* In the browser, the event `openplug-consent` tells the choice: `detail.choices` for the purposes, `detail.services` for the services chosen alone.
* To hold back a script by hand: `<script type="text/plain" data-openplug-consent="statistics">`. Two purposes separated by a space: one of them is enough. Separated by ` + `: both are needed.

== Frequently Asked Questions ==

= Does it contact other servers? =

Only if you ask for the pictures of the videos: see External services. The choices are saved on your site, and the scan opens only the pages of your own site.

= I turned it on and see nothing =

Open OpenPlugWP → Cookie consent: it looks at your site and says what is wrong. If you already answered, the banner stays closed: use the Cookies button, or a private window.

== External services ==

None, unless you turn on “Show the picture of each YouTube and Vimeo video”. Then your server, never your visitors, asks once for each picture:

* YouTube (i.ytimg.com), of Google. It receives the ID of the video and the address of your server. [Terms](https://www.youtube.com/t/terms), [privacy](https://policies.google.com/privacy).
* Vimeo (vimeo.com and i.vimeocdn.com). It receives the same. [Terms](https://vimeo.com/terms), [privacy](https://vimeo.com/privacy).

== Changelog ==

= 1.1.0 =
* From openplugwp.com: new versions show in Dashboard, Updates, and install with a click. Each one is signed, and one that is not ours is refused.

= 1.0.1 =
* Ready for the WordPress.org directory: the actions for AI tools are offered only where WordPress knows them.

= 1.0.0 =
* First public version.
