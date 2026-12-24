// What an independent look found before the release: things that got through, and words that said too much.
import { createServer } from 'node:http';
import { Browser, check, form, php, url } from './lib.mjs';
import { open } from './browser.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-consent';
const POST = '/wp-admin/admin-post.php';
const NS = 'OpenPlug\\Consent\\';
const PROVEN = 'The banner is on, and nothing we know starts before the yes';
const SERVER = 'The banner is on, and the pages your server sends are fine';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const names = () => php(`return wp_list_pluck(${NS}problems(),'name');`);
const title = () => php(`return ${NS}overview()['title'];`);

export default async function test(admin, { set, get, mode, b64, NEW, SCAN }) {
  const guest = new Browser();
  const page = (title, content) => php(`return wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'${title}','post_content'=>base64_decode('${b64(content)}')));`);
  const raw = (html) => `<!-- wp:html -->${html}<!-- /wp:html -->`;
  const fresh = (values = {}) => { php(`${NEW}return 1;`); set({ _setup: 'done', on: 1, ...values }); };
  const fix = async (what) => {
    const { text } = await admin.open(PAGE);
    const link = [...text.matchAll(/href="([^"]*openplug_consent_fix[^"]*)"/g)].map((m) => m[1]).find((l) => l.includes(`what=${what}&`) || l.includes(`what=${what}&#038;`));
    return link ? (await admin.follow(await admin.open(link))).text : `no link: ${what}`;
  };
  const made = [];
  mode();
  fresh();
  made.push(php(`return ${NS}make_page();`));

  // Addresses of Google in each country.
  const maps = php(`return array_map(function($a){return key(${NS}find_services($a));},array('https://www.google.it/maps/embed?pb=1','https://www.google.co.uk/maps/embed','https://www.google.com.au/maps?q=x','//google.de/maps/d/embed','https://maps.google.fr/maps?q=x','https://www.google.com/maps/embed','https://mygoogle.it/maps','https://www.google.it/search','https://google.it.evil.test/maps'));`);
  check('Google Maps from every country', maps.join() === [...Array(6).fill('Google Maps'), '', '', ''].join(), JSON.stringify(maps));
  check('Google Forms and Calendar too', php(`return array(${NS}recognize('https://docs.google.it/forms/d/1')[0],${NS}recognize('https://calendar.google.co.uk/calendar/embed')[0]);`).join() === 'Google Forms,Google Calendar');

  // Tags that OPTags starts in the browser: there is no script to hold back, but they are in the list and can be chosen.
  const tagsAsData = (free) => `<script type="application/json" id="openplug-tags">${JSON.stringify({ tags: [{ service: 'TikTok', purpose: 'marketing' }, { service: 'Our chat', purpose: 'preferences' }, { service: 'Mark', purpose: 'none' }, { service: 5, purpose: ['x'] }], free })}</script>`;
  fresh({ each: 1 });
  mode({ foot: b64(tagsAsData(false)) });
  await guest.open('/');
  const listed = php(`return array(${NS}found(),array_keys(${NS}choosable()));`);
  check('services that OPTags starts are listed, and chosen one by one', listed[0].TikTok === 'marketing' && listed[0]['Our chat'] === 'preferences' && !listed[0].Mark && listed[1].includes('TikTok') && listed[1].includes('Our chat'), JSON.stringify(listed));
  const waiting = php(SCAN);
  mode({ foot: b64(tagsAsData(true)) });
  const early = php(SCAN);
  check('the scan knows whether they wait', waiting.services.TikTok?.[0] === 'marketing' && !waiting.early.TikTok && Boolean(early.early.TikTok), JSON.stringify([waiting.early, early.early]));
  mode();
  fresh();
  // The pages a cache keeps have the banner of before: a new service clears them, once.
  const cleared = php(`${NS}note_services(array('Hotjar'=>'statistics'));$a=has_action('shutdown','OpenPlug\\Consent\\clear_caches');remove_action('shutdown','OpenPlug\\Consent\\clear_caches',99);${NS}note_services(array('Hotjar'=>'marketing'));return array($a,has_action('shutdown','OpenPlug\\Consent\\clear_caches'));`);
  check('a new service clears the pages kept by a cache, a known one does not', cleared.join() === '99,false', JSON.stringify(cleared));
  fresh();

  // Another banner: not a link that speaks of cookies.
  const other = (foot) => { mode({ foot: b64(foot) }); php(`${NS}run_check();return 1;`); return names().some((n) => n.includes('another cookie banner')); };
  const wrong = ['', `<a href="${url}/cookie-notice/">Cookie notice</a>`, '<a href="https://www.iubenda.com/privacy-policy/123" class="iubenda-white iubenda-embed">Privacy</a><script src="https://cdn.iubenda.com/iubenda.js"></script>', '<a href="/blog/what-is-cookieconsent/">x</a><article id="cookie-notice" class="tag-cookiebot category-onetrust">x</article>'].filter(other);
  check('another banner: links and names of pages are not one', !wrong.length, wrong);
  const right = ['<script src="https://cdn.iubenda.com/cs/iubenda_cs.js"></script>', '<script src="/wp-content/plugins/complianz-gdpr/a.js"></script>', '<script src=\'https://consent.cookiebot.com/uc.js\'></script>', '<div class="x cky-consent-container"></div>', '<div id="onetrust-consent-sdk"></div>', '<script src="/js/cookieconsent.umd.js"></script>'].filter((h) => !other(h));
  check('another banner: a real one is', !right.length, right);
  other('<div id="didomi-host"></div>');
  const told = (await admin.open(PAGE)).text;
  check('another banner: it shows what it saw', told.includes('id="openplug-consent-other"') && told.includes('<code>didomi-host</code>') && told.includes('This is not a banner'));
  await fix('other');
  check('another banner: the owner can say that it is not one', !names().some((n) => n.includes('another')) && get('ignored').join() === 'banner didomi-host', names());
  check('another banner: a different one is told again', other('<div id="klaro"></div><div id="usercentrics-root"></div>'));
  mode();

  // A page of the owner without the list.
  const mine = page('Mine too', '<!-- wp:paragraph --><p>My "words" \\ here</p><!-- /wp:paragraph -->');
  made.push(mine);
  const visit = async (id) => (await guest.follow(await guest.open(`/?page_id=${id}`))).text;
  set({ policy: mine });
  php(`${NS}run_check();return 1;`);
  check('page without the list: it is said, as a small thing', names().join() === 'Your page does not show the list of services' && php(`return ${NS}overview()['state'];`) === 'good', names());
  check('page without the list: asked first, with the code to copy', /data-openplug-confirm="Add the list at the end of “Mine too”\?/.test((await admin.open(PAGE)).text));
  mode({ builder: 1 });
  const kept = php(`return get_post(${mine})->post_content;`);
  const failed = await fix('list');
  check('page without the list: a page builder does not show it, so nothing changes', failed.includes('your page is as it was') && php(`return get_post(${mine})->post_content;`) === kept, failed.match(/notice[^>]*>[\s\S]{0,300}/)?.[0]);
  mode();
  const added = await fix('list');
  check('page without the list: one button adds it, and the rest stays', added.includes('The list is at the end of “Mine too”') && php(`return get_post(${mine})->post_content;`).startsWith(kept) && (await visit(mine)).includes('openplug-consent-table') && !names().length, names());
  php(`wp_update_post(array('ID'=>${mine},'post_content'=>'x'));${NS}run_check();return 1;`);
  await fix('nolist');
  check('page without the list: the owner can leave it so', !names().length, names());
  set({ policy: made[0], ignored: [] });

  // A service with more than one address is asked once.
  const unsure = `$m=array('services'=>array(),'needed'=>array(),'unsure'=>array(),'cookies'=>array(),'early'=>array());foreach(array('https://www.google.com/recaptcha/api.js'=>'script','https://www.gstatic.com/recaptcha/releases/a/recaptcha__en.js'=>'browser') as $a=>$k)$m=${NS}note($m,$a,$k,home_url('/'),false);$s=${NS}scan();$s['time']=time();$s['unsure']=$m['unsure'];update_option('openplug_consent_scan',$s);`;
  const asked = php(`${unsure}return array(count($m['unsure']),${NS}unsure_count());`);
  php(`${NS}settle('place','google.com/recaptcha','necessary');return 1;`);
  check('one service, one question', asked.join() === '2,1' && php(`return ${NS}unsure_count();`) === 0, [asked, get('needed')]);
  const rows = (await admin.open(PAGE)).text.match(/<strong>Google reCAPTCHA<\/strong>/g)?.length;
  php(`${NS}settle('place','google.com/recaptcha','again');return 1;`);
  check('one service: one row, and it can be taken back', rows === 1 && get('needed').length === 0 && php(`return ${NS}unsure_count();`) === 1, [rows, get('needed')]);
  php(`delete_option('openplug_consent_scan');return 1;`);

  // More than 60 pages, on a site with older data: a scan that did not read them all can't say what is gone.
  const old = php(`global $wpdb;$i=wp_insert_post(array('post_type'=>'post','post_title'=>'Old film','post_status'=>'publish','post_content'=>'${raw('<iframe src="https://player.vimeo.com/video/1"></iframe>')}'));$wpdb->update($wpdb->posts,array('post_modified'=>'2019-01-01 10:00:00','post_modified_gmt'=>'2019-01-01 10:00:00'),array('ID'=>$i));$a=array($i);for($k=0;$k<75;$k++)$a[]=wp_insert_post(array('post_type'=>'post','post_title'=>'P'.$k,'post_status'=>'publish','post_content'=>'x'));clean_post_cache($i);update_option('openplug_consent_found',array('Vimeo'=>'marketing'));delete_option('openplug_consent_when');return $a;`);
  const list = async () => (await visit(made[0])).includes('<td>Vimeo</td>');
  const partial = php(SCAN);
  check('many pages: what the scan did not reach stays in the cookie page', partial.read === 60 && partial.all > 60 && partial.whole === false && await list(), [partial.read, partial.all, partial.whole]);
  php(`$w=get_option('openplug_consent_when');$w['Vimeo']=time()-90*DAY_IN_SECONDS;update_option('openplug_consent_when',$w);return 1;`);
  php(SCAN);
  let html = (await admin.open(PAGE)).text;
  check('many pages: not seen for long, it says so and does not take it off by itself', html.includes('Not seen lately') && html.includes('Take it off the list') && await list());
  const forms = [...html.matchAll(/<form[^>]*openplug-consent-settle[\s\S]*?<\/form>/g)].map((m) => m[0]).find((f) => f.includes('Take it off the list')) ?? '<form></form>';
  html = (await admin.follow(await admin.post(POST, [...form(forms, ''), ['verdict', 'again']]))).text;
  check('many pages: the owner can', html.includes('Vimeo is off the list') && !(await list()));
  await (async () => guest.open(`/?p=${old[0]}`).then((r) => guest.follow(r)))();
  check('many pages: and it comes back if it is still there', await list());
  php(`foreach(json_decode('${JSON.stringify(old)}') as $i)wp_delete_post($i,true);return 1;`);

  // First steps.
  fresh();
  const tags = '<script src="https://widget.example.net/chat.js"></script><script src="https://www.google.com/recaptcha/api.js"></script>';
  mode({ head: b64(tags) });
  php(SCAN);
  php(`${NS}settings()->update(array('_setup'=>'scan','on'=>0,'place'=>''));update_option('timezone_string','');return 1;`);
  html = (await admin.open(`${PAGE}&setup=scan`)).text;
  check('steps: who must decide has the usual answer, the page, the address and what the answers mean', html.includes('>Needed (usual)</option>') && html.includes('<code>https://widget.example.net/chat.js</code>') && html.includes('>Home page</a>') && html.includes('What the four answers mean') && !/<option[^>]*selected/.test(html.match(/name="unsure\[[\s\S]*?<\/select>/)?.[0] ?? 'selected'));
  html = (await admin.open(`${PAGE}&setup=on`)).text;
  check('steps: a country we can’t guess is not chosen in advance', /<select id="openplug-place"[^>]*required><option value="">— Choose your country —/.test(html) && !/<option[^>]*selected/.test(html.match(/<select id="openplug-place"[\s\S]*?<\/select>/)[0]), html.match(/<select id="openplug-place"[\s\S]{0,300}/)?.[0]);
  html = (await admin.follow(await admin.post(POST, form(html, 'openplug-consent-setup')))).text;
  check('steps: and without it the banner stays off', html.includes('Choose where your business is based.') && get('on') === 0);
  check('steps: a city we know is still a guess', php(`$o=array();foreach(array('Europe/Rome','Asia/Tokyo','UTC','') as $z){update_option('timezone_string',$z);$o[]=${NS}guess_place();}return $o;`).join() === 'it,other,,');
  html = (await admin.open(`${PAGE}&setup=look`)).text;
  check('steps: words ready, no fields for them', html.includes('The words are ready in the language of your site') && !html.includes('openplug_consent[word_accept]'));
  mode({ locale: 'ar' });
  html = (await admin.open(`${PAGE}&setup=look`)).text;
  check('steps: a language without words is said at once, with the fields to write them', html.includes('We have no ready words in this language') && !html.includes('The words are ready') && ['title', 'message', 'word_accept', 'word_reject', 'word_choose'].every((k) => html.includes(`name="openplug_consent[${k}]"`)), html.match(/class="openplug-lead">[^<]*/)?.[0]);
  mode();
  fresh({ policy: made[0] });
  check('banner: the purposes can be read before choosing', /<p class="openplug-consent__purposes">Purposes: Preferences, Statistics, Marketing<\/p>/.test((await guest.open('/')).text));

  await inBrowser(admin, { set, mode, b64, page, raw, made, fresh });
  php(`foreach(json_decode('${JSON.stringify(made)}') as $i)wp_delete_post($i,true);@unlink(WP_CONTENT_DIR.'/ours.js');return 1;`);
  mode();
}

async function inBrowser(admin, { set, mode, b64, page: write, raw, made, fresh }) {
  const page = await open();
  if (!page) return;
  const got = [];
  const server = createServer((request, response) => {
    got.push(request.url);
    response.setHeader('Access-Control-Allow-Origin', '*');
    response.setHeader('Content-Type', request.url.includes('.js') ? 'text/javascript' : request.url.includes('/tr') ? 'image/gif' : 'text/html');
    response.end(request.url.includes('.js') ? `(window.ran=window.ran||[]).push('${request.url.split('/').pop()}')` : 'x');
  });
  await new Promise((done) => server.listen(0, '127.0.0.1', done));
  const base = `http://127.0.0.1:${server.address().port}`;
  const [fb, yt, vimeo] = ['connect.facebook.net', 'www.youtube.com/embed', 'player.vimeo.com'].map((name) => `${base}/${name}`);
  const ours = (code) => php(`file_put_contents(WP_CONTENT_DIR.'/ours.js',base64_decode('${b64(code)}'));return 1;`);
  const last = () => got.map((a) => a.split('/').pop());
  const login = async () => { for (const [name, value] of Object.entries(admin.cookies)) await page.send('Network.setCookie', { name, value, url }); };
  const status = () => page.run(`document.querySelector('.openplug-status h2')?.textContent`);
  const loads = () => page.asked.filter((a) => a.includes('page=openplug-consent')).length;
  try {
    // Every element that loads something, written in the page.
    const elements = `<embed id="embed" width="400" height="200" src="${vimeo}/embed"><object id="object" width="400" height="200" data="${yt}/object"></object><video id="video" src="${vimeo}/video.mp4"></video><video id="film" controls><source src="${vimeo}/one.webm"><source src="${vimeo}/two.mp4"></video><audio id="audio" controls src="${vimeo}/audio.mp3"></audio><video id="own" src="/own.mp4"></video><img src="${base}/photo.png">`;
    const link = php(`return get_permalink(${made[made.push(write('Elements', raw(elements))) - 1]});`);
    await page.go(link, 1000);
    const services = () => got.filter((a) => /facebook|youtube|vimeo/.test(a));
    check('elements: nothing starts before the answer', services().length === 0 && got.includes('/photo.png'), got);
    check('elements: a notice in the place of each', await page.run(`['embed','object','video','film','audio'].map(i=>{const e=document.getElementById(i),n=e.previousElementSibling;return !!n?.matches('.openplug-consent-blocked')&&getComputedStyle(e).display==='none'&&n.offsetHeight>50}).join()+(document.getElementById('own').previousElementSibling?.matches('.openplug-consent-blocked')?' own':'')`) === 'true,true,true,true,true', await page.run(`['embed','object','video','film','audio'].map(i=>document.getElementById(i).previousElementSibling?.outerHTML.slice(0,60)).join('|')`));
    await page.run(`document.getElementById('film').previousElementSibling.querySelector('button').click()`);
    await sleep(700);
    check('elements: showing one film loads that one only', services().length > 0 && services().every((a) => /one\.webm|two\.mp4/.test(a)), services());
    got.length = 0;
    await page.press('[data-openplug-do=reject]', 700);
    await page.go(link, 1000);
    check('elements: nor after a no', services().length === 0, services());
    await page.press('.openplug-consent-reopen', 100);
    await page.press('[data-openplug-do=accept]', 1500);
    check('elements: after a yes each one loads', ['embed', 'object', 'video.mp4', 'audio.mp3'].every((n) => last().includes(n)) && (last().includes('one.webm') || last().includes('two.mp4')) && await page.run(`document.querySelectorAll('.openplug-consent-blocked').length`) === 0, services());
    check('elements: no errors', !page.errors.length, page.errors.splice(0).join('\n'));
    check('elements: the scan sees them', php(`$m=${NS}read_page(${NS}Visitor::open('${link}'),array());ksort($m['services']);return array(array_keys($m['services']),$m['early']);`).flat().join() === 'Vimeo,YouTube', JSON.stringify(php(`$m=${NS}read_page(${NS}Visitor::open('${link}'),array());return $m;`)));

    // Every way a script has to write in the page.
    const end = '<\\/script>';
    ours(`document.write('<div id="around"><b title="a > b">','<script src="${fb}/write.js">${end}<iframe title=it\\'s src="${yt}/write"></iframe>');document.write('<i id="within"></i></b></div>');
document.write('<!-- <iframe src="${yt}/comment"></iframe> --><script>window.text=\\'<iframe src="${yt}/string"></iframe>\\'${end}');
addEventListener('DOMContentLoaded',()=>{const add=(e)=>document.body.append(e);
const o=document.createElement('p');add(o);o.outerHTML='<iframe src="${yt}/outer"></iframe>';
add(document.createRange().createContextualFragment('<iframe src="${yt}/fragment"></iframe><script src="${fb}/fragment.js">${end}'));
add(document.adoptNode(new DOMParser().parseFromString('<iframe src="${yt}/parser"></iframe>','text/html').body.firstChild));
const d=document.createElement('div');d.innerHTML='<embed src="${vimeo}/inner"><video><source src="${vimeo}/inner.mp4"></video><img src="${base}/www.facebook.com/tr?inner"><script src="${fb}/dead.js">${end}<p>kept</p>';d.id='inner';add(d);
const e=document.createElement('embed');e.src='${yt}/embedjs';add(e);
const j=document.createElement('object');j.setAttribute('data','${yt}/objectjs');add(j);
const v=document.createElement('video');v.src='${vimeo}/videojs.mp4';add(v);
new Image().src='${base}/www.facebook.com/tr?image';new Image().src='${base}/own-photo.png';
});`);
    mode({ foot: b64(`<script src="/wp-content/ours.js"></script>`) });
    await page.send('Network.clearBrowserCookies');
    got.length = 0;
    await page.go('/', 1500);
    check('written by a script: nothing starts before the answer', services().length === 0 && got.includes('/own-photo.png'), services());
    check('written by a script: the rest of what it writes is as it was', await page.run(`!!document.querySelector('#around > b[title="a > b"] > #within')&&window.text.includes('<iframe src="${yt}/string">')&&[...document.querySelectorAll('#inner > p')].some(p=>p.textContent==='kept')&&!document.querySelector('#inner script').hasAttribute('data-openplug-consent')`) === true, await page.run(`document.querySelector('#around')?.outerHTML+window.text`));
    got.length = 0;
    await page.press('[data-openplug-do=accept]', 2000);
    const wanted = ['write.js', 'write', 'outer', 'fragment', 'fragment.js', 'parser', 'inner', 'inner.mp4', 'tr?inner', 'embedjs', 'objectjs', 'videojs.mp4', 'tr?image'];
    check('written by a script: after a yes everything loads, once', wanted.every((n) => last().includes(n)) && ['write.js', 'fragment.js', 'tr?image'].every((n) => last().filter((a) => a === n).length === 1) && !last().some((n) => ['dead.js', 'comment', 'string'].includes(n)), [wanted.filter((n) => !last().includes(n)), last()]);
    check('written by a script: no errors', !page.errors.length, page.errors.splice(0).join('\n'));

    // What was in the browser before the banner.
    mode();
    await page.send('Network.clearBrowserCookies');
    await page.go('/');
    await page.run(`document.cookie='_ga=GA1.1.1;path=/;max-age=99999';document.cookie='_fbp=1;path=/;max-age=99999';document.cookie='mine=1;path=/;max-age=99999';1`);
    await page.go('/');
    await page.press('.openplug-consent__link', 100);
    check('banner: the line with the purposes makes room for the choices', await page.run(`document.querySelector('.openplug-consent__purposes').hidden&&!document.querySelector('.openplug-consent__choices').hidden`) === true);
    await page.run(`document.querySelector('[name=statistics]').click();1`);
    await page.press('[data-openplug-do=save]', 500);
    check('a first answer deletes the cookies of what was refused, and only those', await page.run(`document.cookie.includes('_ga=')&&!document.cookie.includes('_fbp')&&document.cookie.includes('mine=1')`) === true, await page.run('document.cookie'));
    await page.press('.openplug-consent-reopen', 100);
    await page.press('[data-openplug-do=reject]', 1500);
    check('and a no deletes them all', await page.run(`!document.cookie.includes('_ga=')&&document.cookie.includes('mine=1')`) === true, await page.run('document.cookie'));

    // What only the browser sees: a script that sends by itself, which nothing can hold back.
    await page.send('Network.clearBrowserCookies');
    await login();
    ours(`addEventListener('DOMContentLoaded',()=>{fetch('${base}/www.facebook.com/tr?fetch',{mode:'no-cors'})});`);
    mode({ foot: b64(`<script src="/wp-content/ours.js"></script>`) });
    // Something new to say, or there is no summary at all.
    php(`${NS}run_check();$s=${NS}scan();$s['new']=array('Something'=>time());update_option('openplug_consent_scan',$s);return 1;`);
    const claims = () => php(`$w=${NS}weekly(array())['openplug-consent']['lines'];return array(${NS}overview()['title'],implode(' ',$w),${NS}health_test()['label'],${NS}health_test()['status']);`);
    const before = claims();
    check('only the server has looked: it says that, and no more', before[0] === SERVER && before[2] === SERVER && before[1].includes('pages your server sends'), JSON.stringify(before));
    await page.send('Page.navigate', { url: 'about:blank' });
    await page.go(PAGE, 7000);
    const found = 'It starts before the yes: Meta Pixel';
    check('the browser finds what a script sends by itself', await status() === found && php(`return ${NS}last_check()['early']['Meta Pixel']['from'];`) === 'browser', await status());
    check('and says that a script does it', php(`return ${NS}problems()[0]['text'];`).startsWith('A script of your site calls it by itself'));
    // "Check again", and the job of every week: the server can't see it, so it is not gone.
    const { text } = await admin.open(PAGE);
    const again = text.match(/href="([^"]*openplug_consent_fix[^"]*what=check[^"]*)"/)?.[1];
    const after = (await admin.follow(await admin.open(again))).text;
    check('"Check again" does not wipe it', after.includes(found) && !/all is well|nothing we know start/.test(after), after.match(/notice[^>]*>[\s\S]{0,200}/)?.[0]);
    php(`do_action('openplug_consent_recheck');return 1;`);
    const week = claims();
    check('nor the check of every week, on Home, in the summary and in Site Health', week[0] === found && week[1].includes(found) && !week[1].includes('nothing we know') && week[2] === found && week[3] === 'critical', JSON.stringify(week));
    mode();
    php(`${NS}run_check();return 1;`);
    check('the server alone does not say that it is solved', title() === found, title());
    await page.go(PAGE, 7000);
    check('the browser does', await status() === PROVEN && title() === PROVEN && claims()[1].includes('We looked at your site as a visitor'), [await status(), title(), claims()]);
    await page.go(PAGE, 5000);
    check('and does not look again without a reason', loads() === 1, page.asked);

    // The page must not load again without end.
    const counted = async (values) => { mode(values); php(`${NS}run_check();return 1;`); await page.go(PAGE, 14000); return loads(); };
    for (const [name, values] of [['a theme without the end of the page', { nofooter: 1 }], ['a page that says "coming soon"', { soon: 1 }], ['a site that can’t be shown inside a page', { csp: 1 }]]) {
      const count = await counted(values);
      check(`the page of the plugin loads twice at most: ${name}`, count === 1 || count === 2, count);
    }
    check('and says that the browser could not look', title() === SERVER && await page.run(`document.querySelector('.openplug-status').textContent.includes('look at your site in a private window')`) === true, await page.run(`document.querySelector('.openplug-status').textContent`));

    // The preview, when the site does not let itself be shown.
    const lost = async (values) => { mode(values); await page.go(`${PAGE}&tab=banner`, 9500); return page.run(`[...document.querySelectorAll('[data-openplug-preview-lost]')].filter(p=>p.offsetHeight).map(p=>p.dataset.openplugPreviewLost).join()+' '+(document.querySelector('.openplug-consent-screen').offsetHeight>0)`); };
    const shown = [await lost({ csp: 1 }), await lost({ soon: 1 }), await lost({})];
    check('preview: words in place of an empty box, and only when it is lost', shown.join('|') === 'closed false|empty false| true', shown.join('|'));
    check('page of the plugin: no errors', !page.errors.length, page.errors.splice(0).join('\n'));
  } finally {
    await page.close();
    server.close();
  }
}
