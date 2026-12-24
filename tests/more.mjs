// The scan, the first steps, the words, the looks and the weekly check.
import { createServer } from 'node:http';
import { Browser, check, form, php, url } from './lib.mjs';
import { open } from './browser.mjs';
import slips from './slips.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-consent';
const POST = '/wp-admin/admin-post.php';
const NS = 'OpenPlug\\Consent\\';
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
const set = (values) => php(`${NS}settings()->update(json_decode('${JSON.stringify(values).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}',true));return 1;`);
const get = (name) => php(`return ${NS}settings()->get('${name}');`);
const mode = (values = {}) => php(`update_option('tests_mode',json_decode('${JSON.stringify(values)}',true));return 1;`);
const NEW = `foreach(array('','_found','_when','_scan','_check','_look') as $n)delete_option('openplug_consent'.$n);`;
const SCAN = `${NS}visitor()->start();for($i=0;$i<90;$i++){if('running'!==${NS}visitor()->step()['state'])break;}return ${NS}scan();`;

export default async function test(admin) {
  const guest = new Browser();
  // One plugin of the tests, told what to do by an option: what it says is true at once.
  php(`wp_mkdir_p(WPMU_PLUGIN_DIR);file_put_contents(WPMU_PLUGIN_DIR.'/m.php','<?php
$m=(array)get_option("tests_mode");
if(isset($m["head"]))add_action("wp_head",function()use($m){echo base64_decode($m["head"]);});
if(isset($m["cookie"]))add_action("init",function()use($m){if(!is_admin()&&!headers_sent())setcookie($m["cookie"],"1",time()+30*86400,"/");});
if(isset($m["languages"]))add_filter("openplug_languages",function()use($m){return $m["languages"];});
if(isset($m["languages"]))add_filter("openplug_current_language",function(){return isset($_GET["lang"])?$_GET["lang"]:"en";});
if(isset($m["answer"]))add_filter("pre_http_request",function($r,$a,$u)use($m){return isset($m["fresh"])&&strpos($u,"openplug-look")?$r:array("headers"=>array("content-type"=>"text/html"),"body"=>base64_decode($m["answer"][1]),"response"=>array("code"=>$m["answer"][0],"message"=>""),"cookies"=>array(),"filename"=>null);},10,3);
if(isset($m["foot"]))add_action("wp_footer",function()use($m){echo base64_decode($m["foot"]);});
if(isset($m["nofooter"]))add_action("template_redirect",function(){remove_all_actions("wp_footer");});
if(isset($m["soon"]))add_action("template_redirect",function(){if(!is_user_logged_in()){echo "<!doctype html><html><head><title>Soon</title></head><body>Coming soon</body></html>";exit;}},5);
if(isset($m["csp"]))add_action("send_headers",function(){header("Content-Security-Policy: frame-ancestors \\x27none\\x27");});
if(isset($m["locale"]))add_filter("locale",function()use($m){return $m["locale"];});
if(isset($m["builder"]))add_filter("the_content",function(){return "built";},99);
if(isset($m["closed"]))add_filter("rest_authentication_errors",function($e){return is_user_logged_in()?$e:new WP_Error("no","no",array("status"=>401));});
if(isset($m["away"]))add_action("template_redirect",function(){if(isset($_GET["away"])){wp_redirect($_GET["away"]);exit;}});
add_filter("openplug_visitor_pause","__return_zero");');return 1;`);
  await sleep(2500);
  const b64 = (text) => Buffer.from(text).toString('base64');

  // Only this site, whatever the address looks like.
  const host = new URL(url).host;
  const ours = php(`return array_map(array('${NS.replaceAll('\\', '\\\\')}Visitor','is_ours'),json_decode(base64_decode('${b64(JSON.stringify([`${url}/`, `${url}/a?b=1`, `http://${host.toUpperCase()}/`, 'http://127.0.0.1/', `http://${host}@evil.test/`, `http://user:x@${host}/`, `http://${host}.evil.test/`, `http://${host}:22/`, `//${host}/`, `file:///etc/passwd`, `http://evil.test\\@${host}/`, `http://${host}\n.evil.test/`, 'http://169.254.169.254/', '']))}')));`);
  check('visitor: only this site', ours.join() === [true, true, true, ...Array(11).fill(false)].join(), ours);
  mode({ away: 1 });
  const away = php(`$f=function($u){$p=${NS}Visitor::open($u);return array($p['problem'],$p['html']!=='');};return array($f(home_url('/?away='.rawurlencode('http://127.0.0.1:1/x'))),$f(home_url('/?away='.rawurlencode('http://169.254.169.254/latest'))),$f(home_url('/?away='.rawurlencode(home_url('/?ok')))),$f('http://example.org/'));`);
  check('visitor: a page that leads elsewhere is not followed', JSON.stringify(away) === '[["elsewhere",false],["elsewhere",false],["",true],["elsewhere",false]]', JSON.stringify(away));
  mode();
  check('visitor: not for everybody', (await guest.post('/wp-admin/admin-ajax.php', { action: 'openplug_consent_look', what: 'start' })).status !== 200 && (await admin.post('/wp-admin/admin-ajax.php', { action: 'openplug_consent_look', what: 'start' })).status === 403);

  // First steps, on a new site.
  php(`${NEW}${NS}settings()->begin();return 1;`);
  const head = '<script async src="https://www.googletagmanager.com/gtag/js?id=G-A"></script><script src="https://widget.example.net/chat.js"></script><script src="https://www.google.com/recaptcha/api.js"></script><script>(function(){var s=document.createElement("script");s.src="https://late.example.org/t.js?x=1"})()</script><script src="https://js.stripe.com/v3/"></script>';
  mode({ head: b64(head), cookie: 'mystery_box' });
  const video = php(`return wp_insert_post(array('post_type'=>'page','post_title'=>'A video','post_status'=>'publish','post_content'=>'<!-- wp:html --><iframe src="https://www.youtube.com/embed/x"></iframe><!-- /wp:html -->'));`);
  let page = (await admin.open(PAGE)).text;
  check('steps: a new site starts from the scan', page.includes('Scan my site') && page.includes('openplug-steps'));
  const ajax = (page, action, more) => { const data = JSON.parse(page.match(/data-openplug-visitor="([^"]+)"/)[1].replace(/&quot;/g, '"')); return admin.post('/wp-admin/admin-ajax.php', { action: data.action, _ajax_nonce: data.nonce, what: action, ...more }); };
  const started = JSON.parse((await ajax(page, 'start')).text).data;
  check('scan: says how far it is', started.state === 'running' && started.total > 2 && /^Page 1 of \d+: \/$/.test(started.message), started.message);
  const kept = php(`return get_option('openplug_consent_look');`);
  check('scan: goes on without who started it', php(`return (bool)wp_next_scheduled('openplug_consent_look');`) === true && kept.left.length === started.total);
  let now = started;
  for (let i = 0; i < 80 && now.state === 'running'; i++) now = JSON.parse((await ajax(page, 'step')).text).data;
  const scan = php(`return ${NS}scan();`);
  check('scan: reads every page', now.state === 'done' && scan.whole === true && scan.read === started.total, JSON.stringify([now, scan.read, scan.all]));
  check('scan: finds the services and where', scan.services['Google Analytics']?.[0] === 'statistics' && scan.services.YouTube?.[0] === 'marketing' && scan.needed.Stripe !== undefined, JSON.stringify([scan.services, scan.needed]));
  check('scan: what is not known is asked', ['widget.example.net', 'late.example.org'].every((h) => scan.unsure[h]) && Object.keys(scan.unsure).some((h) => h.includes('recaptcha')), Object.keys(scan.unsure));
  check('scan: cookies of the server, with how long they last', scan.cookies.mystery_box?.days === 30, JSON.stringify(scan.cookies));
  check('scan: this plugin and this site are not in it', !JSON.stringify([Object.keys(scan.unsure), Object.values(scan.unsure).map((i) => i.example)]).includes(host), JSON.stringify(scan.unsure));

  const step = async (id, answers = {}) => {
    const { text } = await admin.open(`${PAGE}&setup=${id}`);
    const fields = form(text, 'openplug-consent-setup').filter(([k]) => !(k in answers));
    return admin.follow(await admin.post(POST, [...fields, ...Object.entries(answers)]));
  };
  page = (await step('scan', { 'unsure[widget.example.net]': 'marketing' })).text;
  check('steps: the answers of the scan are kept', get('marketing').includes('widget.example.net') && page.includes('How should the banner look?'));
  page = (await step('look', { 'openplug_consent[look]': 'dark', 'openplug_consent[position]': 'box' })).text;
  check('steps: look', get('look') === 'dark' && get('position') === 'box' && page.includes('Where can visitors read more?'));
  check('steps: nothing is on yet', !(await guest.open('/')).text.includes('openplug-consent'));
  page = (await step('page')).text;
  check('steps: a page is made only if asked', page.includes('Choose one of the answers') && !get('policy'));
  check('steps: a page that has the list already is offered', page.includes('Use “Video”, which has the list already'));
  php(`foreach(get_posts(array('post_type'=>'page','numberposts'=>-1)) as $p)if(strpos($p->post_content,'[openplug_consent_services]')!==false)wp_delete_post($p->ID,true);return 1;`);
  page = (await step('page', { cookie_page: 'make' })).text;
  const policy = get('policy');
  const pages = () => php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM $wpdb->posts WHERE post_status='publish' AND post_content LIKE '%[openplug\\_consent\\_services]%' AND post_title='Cookies'");`);
  check('steps: cookie page', policy > 0 && pages() === 1 && page.includes('Where is your business based?'), [policy, pages(), page.match(/<h2>[^<]*/)?.[0]]);
  page = (await step('on', { 'openplug_consent[place]': 'it' })).text;
  check('steps: on, and checked at once', get('on') === 1 && get('place') === 'it' && /The banner is on\. The pages your server sends are fine/.test(page) && php(`return ${NS}is_checked();`) === true, page.match(/<div[^>]*notice[^>]*>[\s\S]{0,300}/)?.[0]);
  check('steps: they do not come back', !(await admin.open(PAGE)).text.includes('openplug-steps'));
  const home = (await guest.open('/')).text;
  check('banner: the look chosen', /class="openplug-consent is-box has-back has-button has-round"/.test(home) && home.includes('--opc-back:#16181d;--opc-ink:#ffffff'), home.match(/<dialog[^>]*>/)?.[0]);
  check('banner: marks of the preview only there', !home.includes('data-openplug-word') && !home.includes('trial.js'));
  const list = (await guest.open(`/?page_id=${policy}`));
  const table = (await guest.follow(list)).text.match(/<figure class="wp-block-table openplug[\s\S]*?<\/figure>/)?.[0] ?? '';
  check('cookie page: company, purpose, cookies and time', /<td>Google Analytics<\/td><td data-label="Company"><a href="https:[^"]+"[^>]*>Google[^<]*<\/a><\/td><td data-label="Purpose">Statistics<\/td><td data-label="Cookies"><code>_ga/.test(table) && table.includes('2 years') && table.includes('<td>widget.example.net</td>') && table.includes('<code>openplug_consent</code> 180 days'), table);
  check('cookie page: what is not decided is not in it', !table.includes('mystery_box') && !table.includes('late.example.org'));

  // One click.
  const settle = async (name, verdict, what = 'place') => {
    const { text } = await admin.open(PAGE);
    const fields = [...text.matchAll(/<form[^>]*openplug-consent-settle[\s\S]*?<\/form>/g)].map((m) => m[0]).find((f) => f.includes(`value="${name}"`) && f.includes(`value="${verdict}"`));
    if (!fields) return 'no form';
    return (await admin.follow(await admin.post(POST, [...form(fields, name), ['verdict', verdict]]))).text;
  };
  check('decide: marketing waits from now on', /waits for a yes/.test(await settle('late.example.org', 'marketing')) && (await guest.open('/')).text.match(/<script type="text\/plain" data-openplug-consent="marketing"[^>]*>\(function\(\)\{var s=document/) !== null);
  await settle('late.example.org', 'again');
  check('decide: taken back', !get('marketing').includes('late.example.org') && (await guest.open('/')).text.includes('<script>(function(){var s=document'));
  await settle('late.example.org', 'necessary');
  check('decide: needed is not asked again, and starts', get('needed').includes('late.example.org') && !php(`return array_keys(${NS}unsure()['places']);`).includes('late.example.org') && (await guest.open('/')).text.includes('<script>(function(){var s=document'));
  await settle('mystery_box', 'statistics', 'cookie');
  check('decide: a cookie goes in the page and among those to delete', (await guest.follow(await guest.open(`/?page_id=${policy}`))).text.includes('<code>mystery_box</code> 30 days') && (await guest.open('/')).text.includes('"exact":{"statistics":["mystery_box"]}'));
  const nonce = (await admin.open(PAGE)).text.match(/name="action" value="openplug_consent_settle">[\s\S]*?_wpnonce" value="(\w+)"/)?.[1];
  await admin.post(POST, { action: 'openplug_consent_settle', what: 'place', name: 'invented.test', verdict: 'marketing', _wpnonce: nonce });
  check('decide: only what is in the list', !get('marketing').includes('invented.test'));

  // Stop, and a hosting that does not allow it.
  page = (await admin.open(PAGE)).text;
  await ajax(page, 'start'); await ajax(page, 'step'); await ajax(page, 'stop');
  check('scan: stopped, it keeps what it knows', php(`$s=${NS}scan();return array($s['state'],$s['whole'],isset(${NS}found()['YouTube']));`).join() === 'stopped,false,true');
  mode({ answer: [403, ''] });
  const blocked = php(SCAN);
  check('scan: refused, it says so and what to do', blocked.state === 'blocked' && blocked.why.includes('403') && blocked.why.includes('hosting') && Object.keys(blocked.services).length > 0 && (await admin.open(PAGE)).text.includes('The last scan could not go on'), JSON.stringify(blocked).slice(0, 300));
  check('check: refused, it does not say that all is well', php(`${NS}run_check();$o=${NS}overview();return array($o['state'],$o['title']);`).join() === 'warning,We could not look at your site');

  // The check finds each problem, and its button solves it.
  mode({ head: b64(head) });
  const clean = php(`${NS}settings()->update(array('needed'=>array('late.example.org','google.com/recaptcha','gstatic.com/recaptcha','recaptcha'),'cookies'=>array('mystery_box'=>'necessary')));${NS}run_check();return ${NS}overview();`);
  check('check: all is well', clean.state === 'good' && clean.title === 'The banner is on, and the pages your server sends are fine' && !clean.todo.length, JSON.stringify(clean));
  const first = () => php(`${NS}run_check();$p=${NS}problems();return $p?array($p[0]['name'],$p[0]['type'],$p[0]['url']):array('');`);
  const press = async (link) => (await admin.follow(await admin.open(link.replace(/_wpnonce=\w+/, `_wpnonce=${(fix ||= '')}`)))).text;
  let fix = '';
  const nonceOf = async () => { fix = (await admin.open(PAGE)).text.match(/openplug_consent_fix[^"]*_wpnonce=(\w+)/)?.[1]; };
  await nonceOf();
  const wrong = async (name, values, expected, solved) => {
    set(values);
    const found = first();
    check(`check: ${name}`, found[0].includes(expected), JSON.stringify(found));
    await press(found[2] ?? '');
    check(`check: ${name}, solved with its button`, solved() && !first()[0].includes(expected), JSON.stringify(first()));
  };
  await wrong('a purpose that is not held back', { known: 0 }, 'It starts before the yes: Google Analytics', () => get('known') === 1);
  await wrong('an exception', { never: ['googletagmanager.com/gtag/js'] }, 'because you said so', () => get('never').length === 0);
  set({ policy: php(`return wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Mine','post_content'=>'x'));`) });
  php(`$p=get_post(${policy});wp_update_post(array('ID'=>${policy},'post_status'=>'draft'));return 1;`);
  set({ reopen: 0 });
  check('check: nowhere to change one’s mind', first()[0] === 'Visitors can’t change their mind', first());
  await press(first()[2]);
  check('check: nowhere to change one’s mind, solved', get('reopen') === 1);
  await wrong('too soon for Italy', { days: 30, place: 'it' }, 'asked again too soon', () => get('days') === 180);
  await wrong('the signal in the USA', { gpc: 0, place: 'us' }, 'signal of the browser', () => get('gpc') === 1);
  set({ policy: 0 });
  php(`update_option('wp_page_for_privacy_policy',0);return 1;`);
  check('check: no page to read', first()[0] === 'There is no page to read before choosing', first());
  await press(first()[2]);
  check('check: no page to read, solved', get('policy') > 0 && first()[0] === '', first());
  mode({ head: b64(head), closed: 1 });
  check('check: the choices can’t be written down', first()[0] === 'The choices are not written down', first());
  const plain = '<html><head></head><body><p>old</p></body></html>';
  mode({ answer: [200, b64(plain)], fresh: 1 });
  check('check: a cache without the banner', first()[0] === 'Visitors get pages without the banner', first());
  check('check: a cache that does not listen is said', (await press(first()[2])).includes('still gives the old pages'));
  mode({ answer: [200, b64((await guest.open('/')).text.replace(/data-sign="\w+"/, 'data-sign="00000000"'))], fresh: 1 });
  check('check: a cache with the old banner', first()[0] === 'Visitors still see the banner as it was before', first());
  mode({ answer: [200, b64(plain)] });
  check('check: a theme without the end of the page', first()[0] === 'The banner does not appear on your home page', first());
  check('it is told on the Dashboard', (await admin.open('/wp-admin/')).text.includes('The banner does not appear on your home page'));
  mode({ head: b64(`${head}<div id="cookie-law-info-bar"></div>`) });
  check('check: another banner', first()[0] === 'There seems to be another cookie banner on your site', first());
  mode({ head: b64(head) });
  first();
  check('and goes away by itself', !(await admin.open('/wp-admin/')).text.includes('home page</strong>'));
  check('Site Health', php(`return ${NS}health_test()['status'];`) === 'good');
  check('fixes are not for everybody', (await guest.open(`${POST}?action=openplug_consent_fix&what=known`)).status !== 200 && (await admin.open(`${POST}?action=openplug_consent_fix&what=known`)).status === 403);

  // Every week.
  php(`$s=get_option('openplug_consent_scan');$s['time']=time()-WEEK_IN_SECONDS;update_option('openplug_consent_scan',$s);do_action('openplug_consent_daily');return 1;`);
  const week = php(`return ${NS}visitor()->work();`);
  check('week: it looks again by itself', week.state === 'running' && week.by === 'week', JSON.stringify(week).slice(0, 200));
  mode({ head: b64(`${head}<script src="https://static.hotjar.com/c/hotjar-1.js"></script>`) });
  php(`$n='openplug_consent_look';for($i=0;$i<90&&'running'===${NS}visitor()->work()['state'];$i++)${NS}visitor()->step();return 1;`);
  const lines = php(`$p=apply_filters('openplug_weekly',array());return $p['openplug-consent']['lines'];`);
  check('week: what is new is in the summary', lines.some((l) => l.startsWith('New on your site: Hotjar')) && lines.at(-1).includes('nothing we know starts'), JSON.stringify(lines));
  mode({ head: b64(head) });
  php(`$w=get_option('openplug_consent_when');$w['Hotjar']=time()-40*DAY_IN_SECONDS;update_option('openplug_consent_when',$w);return 1;`);
  php(SCAN);
  check('a service that is gone leaves the list', php(`return isset(${NS}found()['Hotjar']);`) === false);

  // Words.
  const words = php(`$o=array();$en=${NS}default_words();foreach(glob(WP_PLUGIN_DIR.'/openplug-consent/includes/words/*.php') as $f){$w=include $f;if(array_keys($w)!==array_keys($en)||in_array('',$w,true)||substr_count($w['blocked'],'%s')!==1)$o[]=basename($f);}return array(count(glob(WP_PLUGIN_DIR.'/openplug-consent/includes/words/*.php')),$o);`);
  check('words: complete in every language', words[0] === 27 && !words[1].length, words);
  check('words: names of languages', php(`return array_map('${NS.replaceAll('\\', '\\\\')}ready_language',array('it_IT','de_DE_formal','pt_BR','pt-br','pt_PT','nn_NO','xx','en_GB','../it'));`).join() === 'it,de,pt-br,pt-br,pt,nb,,en,');
  mode({ languages: { en: 'English', it: 'Italiano', de: 'Deutsch', xx: 'Xx' } });
  const it = (await guest.open('/?lang=it')).text;
  check('words: in the language of the page', it.includes('lang="it"') && it.includes('>Rifiuta</button>') && it.includes('>La tua scelta sui cookie</h2>') && (await guest.open('/?lang=de')).text.includes('>Ablehnen</button>') && (await guest.open('/')).text.includes('>Reject</button>'), it.match(/<dialog[\s\S]{0,400}/)?.[0]);
  await admin.save(`${PAGE}&tab=banner`, 'openplug_consent', { '_lang][it][word_reject': 'No grazie', title: 'Biscuits' });
  check('words: written by the owner, for that language only', (await guest.open('/?lang=it')).text.includes('>No grazie</button>') && (await guest.open('/?lang=it')).text.includes('>La tua scelta sui cookie</h2>') && (await guest.open('/?lang=de')).text.includes('>Ablehnen</button>') && (await guest.open('/')).text.includes('>Biscuits</h2>'));
  check('words: a language without any is said', php(`return wp_list_pluck(${NS}problems(),'name');`).some((n) => n.includes('no words in this language: Xx')));
  check('words: they leave with the settings', php(`require_once WP_PLUGIN_DIR.'/openplug-consent/includes/setup.php';require_once WP_PLUGIN_DIR.'/openplug-consent/includes/admin.php';return ${NS}settings()->export();`)._lang?.it?.word_reject === 'No grazie');
  check('words: time in the language of the site', php(`return array(${NS}duration('2y'),${NS}duration('1d'),${NS}duration('s'));`).join() === '2 years,1 day,until the browser closes');
  mode({ head: b64(head) });
  set({ title: '', _lang: {} });

  // Seen by the owner as somebody new.
  const trial = php(`return ${NS}trial_url('look');`);
  const key = (await admin.open(`${PAGE}&tab=banner`)).text.match(/openplug_consent_trial=look[^"]*key=(\w+)/)?.[1];
  const address = trial.replace(/key=\w+/, `key=${key}`);
  set({ on: 0 });
  const shown = await admin.open(address);
  check('preview: there before it is on, never kept, not for search engines', shown.text.includes('id="openplug-consent"') && shown.text.includes('trial.js') && /no-cache|no-store/.test(shown.headers.get('cache-control')) && shown.headers.get('x-robots-tag') === 'noindex' && shown.headers.get('x-frame-options') === 'SAMEORIGIN' && !shown.text.includes('wpadminbar'), JSON.stringify([...shown.headers]));
  check('preview: not for others', !(await guest.open(address)).text.includes('openplug-consent') && !(await admin.open(address.replace(/key=\w+/, 'key=abc'))).text.includes('openplug-consent'));
  set({ on: 1 });

  await inBrowser(admin, guest, b64);
  await slips(admin, { set, get, mode, b64, NEW, SCAN });
  php(`unlink(WPMU_PLUGIN_DIR.'/m.php');delete_option('tests_mode');${NEW}wp_delete_post(${video},true);foreach(get_posts(array('post_type'=>'page','post_status'=>'any','numberposts'=>-1)) as $p)if(in_array($p->post_title,array('Cookies','Mine'),true))wp_delete_post($p->ID,true);return 1;`);
  await sleep(2500);
}

async function inBrowser(admin, guest, b64) {
  const page = await open();
  if (!page) return;
  const got = [];
  let base = '';
  const server = createServer((request, response) => {
    got.push(request.url);
    response.setHeader('Content-Type', 'text/javascript');
    response.setHeader('Access-Control-Allow-Origin', '*');
    response.end(request.url.includes('loader') ? `document.head.append(Object.assign(document.createElement('script'),{src:'${base}/unknown/late.js'}));` : 'window.ran=(window.ran||0)+1;');
  });
  await new Promise((done) => server.listen(0, '127.0.0.1', done));
  base = `http://127.0.0.1:${server.address().port}`;
  const errors = () => page.errors.splice(0).join('\n');
  const inside = (code) => page.run(`(()=>{const w=document.querySelector('.openplug-consent-screen iframe').contentWindow,d=w.document;${code}})()`);
  try {
    for (const [name, value] of Object.entries(admin.cookies)) await page.send('Network.setCookie', { name, value, url });
    set({ on: 1, look: 'theme', back: '', button: '', position: 'bar' });
    mode({ head: b64(`<script src="${base}/connect.facebook.net/pixel.js"></script>`) });
    await page.go(`${PAGE}&tab=banner`, 2500);
    check('preview: the real banner on the home page', await inside(`return d.querySelector('#openplug-consent').hasAttribute('open')&&d.querySelector('#openplug-consent').getBoundingClientRect().height>40`) === true, await inside(`const x=d.querySelector('#openplug-consent');return location.href+' '+w.location.href+' '+d.readyState+' '+JSON.stringify([!!w.openplugConsent,!!w.openplugConsentGuard,[...d.scripts].filter(x=>/openplug-consent/.test(x.outerHTML)).map(x=>x.outerHTML.slice(0,160))])+(x?x.outerHTML.slice(0,200)+x.getBoundingClientRect().height:'no banner')`));
    check('preview: nothing optional runs in it', !got.some((a) => a.includes('facebook')), got);
    check('preview: it does not take the focus', await page.run(`document.activeElement===document.body`) === true, await page.run('document.activeElement.outerHTML.slice(0,200)'));
    // The colors worked out in the browser are those worked out by PHP.
    const wrong = [];
    for (const [look, back, button] of [['theme', '', ''], ['light', '', ''], ['dark', '', ''], ['warm', '', ''], ['green', '', ''], ['blue', '', ''], ['theme', '#777777', '#7a7a7a'], ['dark', '#ffee00', ''], ['blue', '', '#fafafa'], ['theme', '#abc', '#08f']]) {
      await page.run(`(()=>{const f=document.querySelector('form.openplug-settings');f.querySelector('[name="openplug_consent[look]"][value="${look}"]').checked=true;f.querySelector('[name="openplug_consent[back]"]').value='${back}';f.querySelector('[name="openplug_consent[button]"]').value='${button}';f.dispatchEvent(new Event('input',{bubbles:true}));return 1})()`);
      await sleep(150);
      const live = await inside(`return d.querySelector('#openplug-consent').getAttribute('style')??''`);
      const real = php(`${NS}settings()->update(array('look'=>'${look}','back'=>'${back}','button'=>'${button}'));$l=${NS}look();$c=array();if(preg_match('/--opc-back:(#\\w+);--opc-ink:(#\\w+)/',$l[1],$m))$c[]=${NS}contrast($m[1],$m[2]);if(preg_match('/--opc-button:(#\\w+);--opc-button-ink:(#\\w+)/',$l[1],$m))$c[]=${NS}contrast($m[1],$m[2]);return array($l[1],$c?min($c):21);`);
      if (live.replace(/;$/, '').replaceAll(' ', '') !== real[0].replace(/;$/, '') || real[1] < 4.5) wrong.push([look, back, button, live, ...real]);
    }
    check('preview: the same colors as on the site, always readable', !wrong.length, JSON.stringify(wrong));
    await page.run(`(()=>{const f=document.querySelector('form.openplug-settings');f.querySelector('[name="openplug_consent[position]"][value=center]').checked=true;f.querySelector('[name="openplug_consent[title]"]').value='Hello <b>';f.querySelector('[name="openplug_consent[message]"]').value='A <strong>b</strong><img src=x onerror="parent.bad=1"><a href="javascript:1">c</a>';f.dispatchEvent(new Event('input',{bubbles:true}));return 1})()`);
    await sleep(300);
    check('preview: position and words, without running anything', await inside(`const x=d.querySelector('#openplug-consent');return x.matches('.is-center:not(.is-bar)')&&x.querySelector('h2').textContent.startsWith('Hello')&&x.querySelector('p strong').textContent==='b'&&!x.querySelector('img')&&!window.bad&&!/javascript/.test(x.innerHTML)`) === true, await inside(`return d.querySelector('#openplug-consent').outerHTML.slice(0,700)`));
    const count = php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_consent_log");`);
    await inside(`d.querySelector('[data-openplug-do=accept]').click();return 1`);
    await sleep(500);
    check('preview: its buttons decide nothing', await page.run(`!document.cookie.includes('openplug_consent')`) === true && !got.some((a) => a.includes('facebook')) && count === php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_consent_log");`) && await inside(`return !d.querySelector('#openplug-consent').open`) === true);
    check('preview: no errors', !page.errors.length, errors());

    // The browser of the owner sees what a script brings by itself.
    set({ look: 'theme', back: '', button: '', position: 'bar' });
    php(`${NS}run_check();return 1;`);
    mode({ head: b64(`<script src="/wp-includes/js/underscore.min.js"></script><script>const s=document.createElement('script');s.src='${base}/loader.js';document.head.append(s);</script>`) });
    await page.send('Page.navigate', { url: 'about:blank' });
    await sleep(300);
    await page.go(PAGE, 6000);
    check('check in the browser: what comes late is asked', php(`$u=${NS}scan()['unsure'];return isset($u['127.0.0.1'])?$u['127.0.0.1']['kind']:array_keys($u);`) === 'browser' && php(`return ${NS}last_check()['browser'];`) > 0, php(`return ${NS}scan()['unsure'];`));
    check('check in the browser: no errors', !page.errors.length, errors());

    // One click in the browser.
    await page.go(PAGE, 800);
    const before = php(`return ${NS}unsure_count();`);
    await page.press('.openplug-consent-unsure button[value=marketing]', 900);
    check('decide in the browser: at once, and said', before > 0 && php(`return ${NS}unsure_count();`) === before - 1 && await page.run(`document.querySelector('.openplug-toast')?.textContent.includes('waits for a yes')||document.querySelectorAll('.openplug-consent-unsure li').length===0`) === true);
    got.length = 0;
    await page.send('Network.clearBrowserCookies');
    await page.go('/', 1200);
    check('and from then on it waits', !got.some((a) => a.includes('late.js')), got);
    await page.press('[data-openplug-do=accept]', 1200);
    check('until the yes', got.some((a) => a.includes('late.js')), JSON.stringify([got, page.errors, await page.run(`document.cookie+' '+[...document.scripts].filter(s=>s.type==='text/plain'||/late|loader/.test(s.outerHTML)).map(s=>s.outerHTML.slice(0,220)).join(' | ')`)]));

    // The first steps with a real scan.
    php(`${NEW}${NS}settings()->begin();return 1;`);
    for (const [name, value] of Object.entries(admin.cookies)) await page.send('Network.setCookie', { name, value, url });
    await page.go(PAGE, 500);
    await page.press('.openplug-step .button-hero', 1500);
    const works = await page.run(`!document.querySelector('.openplug-visitor-progress').hidden&&getComputedStyle(document.querySelector('.button-hero')).display==='none'||/What your site uses/.test(document.body.textContent)`);
    let done = false;
    for (let i = 0; i < 60 && !done; i++) { await sleep(500); done = await page.run(`/What your site uses/.test(document.body.textContent)`) === true; }
    check('steps in the browser: one button scans and shows what it found', works === true && done, await page.run('document.querySelector(".openplug-setup")?.textContent.slice(0,400)'));
    check('steps in the browser: no errors', !page.errors.length, errors());

    // An update: what the owner and the visitors chose before stays.
    mode({ head: b64(`<script src="${base}/connect.facebook.net/pixel.js"></script>`) });
    php(`${NEW}update_option('openplug_consent',array('on'=>1,'position'=>'box','title'=>'Mine','message'=>'My <b>words</b>','policy'=>0,'categories'=>array('statistics','marketing'),'days'=>90,'reopen'=>1,'gpc'=>0,'known'=>1,'google'=>'signals','preferences'=>array(),'statistics'=>array('own.test/a.js'),'marketing'=>array(),'never'=>array(),'version'=>3,'record'=>1,'keep'=>100));update_option('openplug_consent_db','1.1.0');update_option('openplug_consent_found',array('Own'=>'statistics'));return 1;`);
    const old = (await guest.open('/')).text;
    check('update: settings and words as before', old.includes('>Mine</h2>') && old.includes('My <b>words</b>') && old.includes('is-box"') && old.includes('"days":90') && !old.includes('--opc-') && JSON.stringify(get('statistics')) === '["own.test/a.js"]' && get('days') === 90);
    check('update: no first steps', !(await admin.open(PAGE)).text.includes('openplug-steps'));
    const answered = (choices) => page.send('Network.setCookie', { name: 'openplug_consent', value: encodeURIComponent(JSON.stringify({ version: 3, visitor: '0f9d2c7e-1111-4222-8333-444455556666', choices })), url });
    await page.send('Network.clearBrowserCookies');
    await answered({ statistics: true, marketing: true });
    got.length = 0;
    await page.go('/', 900);
    check('update: a yes given before is still a yes', got.some((a) => a.includes('facebook')) && await page.run(`document.querySelector('#openplug-consent').open`) === false, got);
    await answered({ statistics: false, marketing: false });
    got.length = 0;
    await page.go('/', 900);
    check('update: a no given before is still a no', !got.some((a) => a.includes('facebook')) && await page.run(`document.querySelector('#openplug-consent').open`) === false, got);

    // A page kept by a cache since before an update: its banner, with the new script.
    const kept = php(`$d=wp_get_upload_dir();$h='<!doctype html><html><head><title>x</title></head><body><script type="text/plain" data-openplug-consent="marketing" src="${base}/connect.facebook.net/kept.js"></script><dialog class="openplug-consent is-bar" id="openplug-consent"><form method="dialog"><fieldset class="openplug-consent__choices" hidden><input type="checkbox" name="marketing"></fieldset><button type="button" data-openplug-do="reject">Reject</button><button type="button" data-openplug-do="accept">Accept</button><button type="button" data-openplug-do="choose">Choose</button><button type="button" data-openplug-do="save" hidden>Save</button></form></dialog><script>window.openplugConsent={name:"openplug_consent",version:3,days:90,path:"/",gpc:false,categories:["marketing"],cookies:{marketing:["_fbp"]},record:"",modal:false,blocked:"%s",show:"Show"}</script><script src="'.plugins_url('assets/consent.js',WP_PLUGIN_DIR.'/openplug-consent/x.php').'"></script></body></html>';file_put_contents($d['basedir'].'/openplug-kept.html',$h);return $d['baseurl'].'/openplug-kept.html';`);
    await page.send('Network.clearBrowserCookies');
    got.length = 0;
    await page.go(kept, 700);
    const quiet = !got.length && await page.run(`document.querySelector('#openplug-consent').open`) === true;
    await page.press('[data-openplug-do=accept]', 900);
    check('page kept since before: it still asks, and still works', quiet && got.some((a) => a.includes('kept.js')) && !page.errors.length, [got, errors()]);
    php(`unlink(wp_get_upload_dir()['basedir'].'/openplug-kept.html');return 1;`);
  } finally {
    await page.close();
    server.close();
  }
}
