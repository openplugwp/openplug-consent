# OPConsent

**Cookie banner that blocks scripts until visitors agree.**

The banner asks. Until the visitor agrees, scripts that need consent don't run.

Requires WordPress 6.4 and PHP 7.4, or newer. Tested up to WordPress 7.2. Part of OpenPlugWP: open source WordPress plugins, written from scratch.

![The banner on a page, with Reject and Accept looking the same](.github/screenshot.png)

## What it does

- Recognizes more than 100 services, such as Google Analytics, Meta Pixel, YouTube and Google Maps, and holds them back until the yes.
- Scans your pages as a visitor sees them, lists what they use, and asks you about what it does not know: one click each.
- Holds back what another script adds to the page too, as page builders and themes do with videos and counters.
- Reject and Accept look the same, and the X in the corner is a no.
- Six ready looks, or your own colors, shown over your home page while you choose. The text can always be read.
- Ready words in 28 languages, in the language of each page. You can change every one.
- A page with the list of your services, their cookies and how long they last, always up to date.
- Looks at your site every week and says what is wrong, with the button that solves it.
- The rules that follow from the country you are based in, in plain words.
- Names the purposes before the choice. Inside each, visitors can choose service by service: YouTube yes, advertising no.
- In place of a video or a map that waits: its picture or a drawing, its title, and two buttons, to show only that one or that service always.
- Google Consent Mode v2 and the WP Consent API.
- Shows how many accept, refuse or choose, day by day and for each purpose.
- Keeps proof of the choices: a random number, the choice, the time, and the exact words the banner had. To search, to print, to download.
- Lets visitors change their mind. A no deletes the known cookies, also those from before the banner was there.
- Can follow the "do not sell or share" signal of the browser (GPC).
- Works with page caches: the choice is applied in the browser.

## In your policy page

- `[openplug_consent_services]` lists the services your site uses, with their cookies.
- `[openplug_consent_button]` opens the banner again.

## Install

Clone the repository into the plugins folder of your site, then activate OPConsent from the Plugins page:

```
git clone https://github.com/openplugwp/openplug-consent.git wp-content/plugins/openplug-consent
```

Without git: **Code → Download ZIP**, unzip it, rename the folder to `openplug-consent` and copy it to `wp-content/plugins`.

## First steps

1. Go to **OpenPlugWP → Cookie consent** and press **Scan my site**.
2. Choose how the banner looks, over your own home page.
3. Let it make the cookie page, or choose yours.
4. Say where your business is based and switch the banner on. It opens your site as a new visitor, from the server and with your browser, and checks that nothing it knows starts before the yes.

## Your data

- For each choice: a random number, the choice, the services chosen alone, how it was given (which button), the time and which banner was shown. No name and no IP address. Deleted after 365 days, or the time you set.
- To stop floods, choices are counted for one hour under a scrambled form of the visitor's address. It is never saved with the choice.
- Anybody can send a choice, as with every banner: the list shows what browsers said, not who was using them.
- In the browser of the visitor: one cookie, `openplug_consent`, with the choice.
- The words of each banner that was shown, as long as a choice speaks of it.
- What the last scan and the last check found: services, addresses and names of cookies, never their content.
- Two database tables and nine options.
- For its work it contacts no other server, unless you ask for the pictures of the videos: then your server asks YouTube (i.ytimg.com) or Vimeo (vimeo.com, i.vimeocdn.com) for each one, once, and keeps it in `uploads/openplug-consent`. They learn the address of your server and which video it is. The scan and the weekly check open only the pages of your own site.
- Deleting the plugin removes all of this. The cookie page is yours and stays: delete it, or take the two codes out of it.
- The copy from openplugwp.com asks our site for the list of the new versions, when WordPress looks for its own. The list is the same for everybody: the question does not say which site asks, nor which plugins it has. `add_filter( 'openplug_updates', '__return_false' );` turns it off.

## What it leaves out

- It does not write your privacy or cookie policy. The list of services is a part of it, not all.
- It recognizes services by their address. One it does not know starts at once until you say what it is for.
- A scan reads up to 60 pages. What is on the others is recognized when people open them.
- Not everything a script does can be stopped. One that is not held back can still send data by itself (with `fetch` or `sendBeacon`), or add things in ways we do not see, such as inside a web component. When you open the page of the plugin, your browser looks for it on your home page and says it: hold back that script, or turn it off.
- What only a browser can see is checked only when you open the page of the plugin, not by the weekly check, and only on the home page. An ad blocker in your browser can hide it.
- A scan can't say what is gone from a site with more pages than it reads. A service not seen for long is marked, and you take it off the list with a button.
- Some browsers forget the choice after a few days, and ask again sooner.
- Cookies set by your server are listed, not stopped.
- The cookies of a service are those we know, and a service can change them: beside it there is the link to what its company says.
- It asks everybody in the same way: it does not find out where a visitor is.
- Forms, bookings, captchas and counters without cookies are not held back by themselves, because it depends on the site: it asks you.
- The ready words were written by us, and not all were read by who speaks the language: a correction is welcome.
- It is a tool, not legal advice, and a banner alone does not make a site compliant: check with who takes care of your privacy that the texts and purposes fit your site.

## For developers

- What the plugin can do is described for programs and AI too: `GET /wp-json/openplug/v1/actions` lists every action with what it needs, `POST /wp-json/openplug/v1/actions/openplug-consent/{action}` does it. With WP-CLI: `wp openplug actions --user=<login>`. From WordPress 6.9 they are also abilities. Always with the permissions of who is signed in.
- `openplug_consent_services` filters the known services.
- `openplug_consent_cookies` filters the cookies deleted when consent is taken back.
- `openplug_text` filters each text for visitors, with its name and its language.
- `openplug_languages` and `openplug_current_language` say which languages the site has, if no plugin we know does.
- `openplug_consent_clear_caches` runs when the pages kept by a cache are old: clear yours there.
- `openplug_visitor_pause` filters the seconds between two pages of the scan.
- In the browser, the event `openplug-consent` tells the choice: `detail.choices` for the purposes, `detail.services` for the services chosen alone.
- To hold back a script by hand: `<script type="text/plain" data-openplug-consent="statistics">`. Two purposes separated by a space: one of them is enough. Separated by ` + `: both are needed. With `data-openplug-service="Name"`, a yes to that service alone is enough too, if the site uses it.

## Tests

They need Node 22, WP-CLI and a throwaway WordPress with only this plugin active, user and password `admin`. **Never run them on a real site**: they change content, and at the end they delete the plugin.

```
SITE_URL=http://localhost:8080 SITE_PATH=/path/to/wordpress WP=wp node tests/test.mjs
```

With Chrome installed, `tests/browser.mjs` also checks what really leaves the browser before and after the answer. Its path can be given in `CHROME`.

## Contributing

Issues and pull requests are welcome, in English. For a new feature, open an issue first: every plugin does one job, and stays small on purpose.

Some files are the same in every OpenPlugWP plugin and are not changed here: `includes/suite.php`, `includes/actions.php`, `includes/settings.php`, `includes/settings.css`, `includes/settings.js`, `includes/language.php`, `includes/visitor.php`, `includes/visitor.js`, `includes/leave.php`, `includes/table.php`, `includes/progress.js` (where present) and `tests/lib.mjs`.

What changed in each version is in the changelog of [readme.txt](readme.txt).

## License

[GPL-2.0-or-later](LICENSE)
