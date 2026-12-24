import { Browser, check, finish, form, path, php, settingsPages, suite, uninstall, url, wp } from './lib.mjs';
import browser from './browser.mjs';
import more from './more.mjs';
const PAGE = '/wp-admin/admin.php?page=openplug-consent';
const admin = new Browser();
const guest = new Browser();
await admin.login();
php(`global $wpdb;update_option('openplug_consent',array('_setup'=>'done'));delete_option('openplug_consent_found');$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_consent_log");return 1;`);
await settingsPages(admin, PAGE, 'openplug_consent');
await suite(admin, 'openplug-consent');
check('starts turned off', !(await guest.open('/')).text.includes('openplug-consent'));
const head = `<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config', 'G-ABC');</script>
<script type='module' src='/own.js?a=1&amp;b=2'></script><script type="application/ld+json">{"a":"googletagmanager.com/gtm.js"}</script>
<script>window.regular=1;</script><noscript><img src="https://www.facebook.com/tr?id=1"></noscript>
<script src="https://example.test/w.js"></script>`;
const link = php(`wp_mkdir_p(WPMU_PLUGIN_DIR);file_put_contents(WPMU_PLUGIN_DIR.'/h.php','<?php add_action("wp_head",function(){echo base64_decode("${Buffer.from(head).toString('base64')}");});');
  return get_permalink(wp_insert_post(['post_type'=>'page','post_title'=>'Video','post_status'=>'publish','post_content'=>'<!-- wp:html --><iframe title="a &gt; b" width="560" height="315" src="https://www.youtube.com/embed/x"></iframe><iframe src="/inner"></iframe><!-- /wp:html -->[openplug_consent_services][openplug_consent_button]']));`);
await admin.save(`${PAGE}&tab=banner`, 'openplug_consent', { on: 1 });
await admin.save(`${PAGE}&tab=settings`, 'openplug_consent', { statistics: 'example.test/w.js' });
const page = (await guest.open(link)).text;
const has = (s) => page.includes(s);
check('Analytics held back', has('<script type="text/plain" data-openplug-consent="statistics" data-openplug-service="Google Analytics" async src="https://www.googletagmanager.com/gtag/js?id=G-ABC">'), page.match(/<script[^>]*gtag\/js[^>]*>/)?.[0]);
check('inline code held back', /<script type="text\/plain" data-openplug-consent="statistics" data-openplug-service="Google Analytics">window\.dataLayer/.test(page));
check('own rule', /data-openplug-consent="statistics"[^>]* src="https:\/\/example\.test\/w\.js"/.test(page));
check('other scripts stay', has('<script>window.regular=1;</script>') && has("<script type='module' src='/own.js?a=1&amp;b=2'></script>") && has('<script type="application/ld+json">{"a"'));
check('tracking picture gone', !has('facebook.com/tr'));
check('video held back', /<iframe data-openplug-consent="marketing" data-openplug-service="YouTube" title="a &gt; b"[^>]* data-openplug-src="https:\/\/www\.youtube\.com\/embed\/x">/.test(page), page.match(/<iframe[^\n]{0,300}/)?.[0]);
check('own frame stays', has('<iframe src="/inner">'));
check('Google told to wait first', page.indexOf("gtag('consent','default'") > 0 && page.indexOf("gtag('consent','default'") < page.indexOf('gtag/js'));
check('banner', has('id="openplug-consent"') && has('data-openplug-do="reject"') && has('data-openplug-consent-open'));
check('services listed in the policy', /<td>YouTube<\/td>/.test((await guest.open(link)).text));
check('services listed in the settings', (await admin.open(`${PAGE}&tab=services`)).text.includes('<strong>YouTube</strong>'));
check('admin pages untouched', !(await admin.open('/wp-admin/')).text.includes('openplug-consent__'));
await admin.save(`${PAGE}&tab=settings`, 'openplug_consent', { google: 'signals', never: 'youtube.com' });
const second = (await guest.open(link)).text;
check('signals: Google runs', second.includes('<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABC">'));
check('exception', second.includes(' src="https://www.youtube.com/embed/x"'));

// Pages made on purpose, or only unlucky. Each is read by the function that holds back.
const held = (body, head = '') => php(`$h=base64_decode('${Buffer.from(head).toString('base64')}');return OpenPlug\\Consent\\hold_back('<html><head><meta charset="utf-8"></head><body>'.base64_decode('${Buffer.from(body).toString('base64')}').'</body></html>',$h);`).replace(/^.*?<body>|<\/body><\/html>$/g, '');
await admin.save(`${PAGE}&tab=settings`, 'openplug_consent', { google: 'block', never: '' });
const tag = '<script src="https://connect.facebook.net/x.js"></script>';
const waiting = tag.replace('<script', '<script type="text/plain" data-openplug-consent="marketing" data-openplug-service="Meta Pixel"');
const video = 'https://www.youtube.com/embed/x';
const same = (html) => { const r = held(html + tag); return [r === html + waiting, r]; };
check('frame in a string of a script', ...same(`<script>var a="<iframe src='https://a.test/youtube'></iframe>",b='<noscript>';</script><p>Text</p><noscript>x</noscript>`));
check('frame in JSON', ...same(`<script type="application/json">{"h":"<iframe src=\\"${video}\\"></iframe>"}</script>`));
check('import map and rules for the browser', ...same(`<script type="importmap">{"imports":{"a":"${video}"}}</script><script type="speculationrules">{"a":"${video}"}</script>`));
check('script in a comment', ...same('<!-- <script src="old.js"> --><!--> --><textarea><script></textarea><style>/*<script>*/</style>'));
check('data for a script that runs', ...same(`<script id="a-js-extra">var a={"video":"${video}"}</script>`));
check('marks that are not tags', ...same(`<p title="<script>">1 < 2 <3 <a b='>' c=d>x</a></p>`));
check('noscript with other things stays', held(`<noscript><p>Hello</p><iframe src="${video}"></iframe><img src="https://px.ads.linkedin.com/collect/?a=1"><img src="/a.png"></noscript>`) === '<noscript><p>Hello</p><img src="/a.png"></noscript>');
for (const [name, body] of Object.entries({
  'another kind of Google tag': '<script src="https://www.googletagmanager.com/gtag/js?id=GT-ABC"></script>',
  'European servers': '<script src="//js-eu1.hs-scripts.com/1.js"></script>',
  'tracking picture without noscript': '<img src="https://www.facebook.com/tr?id=1">',
  'frame loaded later': `<iframe src="about:blank" data-lazy-src="${video}"></iframe>`,
  'attributes without spaces': `<iframe title="a"src="${video}"></iframe>`,
  'false src in a title': `<iframe title="see src=me" src="${video}"></iframe>`,
  'an embed': '<embed src="https://player.vimeo.com/video/1">',
  'a video': '<video controls src="https://player.vimeo.com/external/1.mp4"></video>',
  'the addresses of a video': '<video><source src="https://player.vimeo.com/1.webm"><source src=https://player.vimeo.com/2.mp4></video>',
  'a map from Italy': '<iframe src="https://www.google.it/maps/embed?pb=1"></iframe>',
  'capitals and new lines': `<SCRIPT\nSRC='https://connect.facebook.net/x.js'\n></SCRIPT\n>`,
})) check(`held: ${name}`, !/<\w+(?:\s[^>]*)?[\s"](?:src|data-lazy-src)=["'][^"']*(?:\/\/)/i.test(held(body).replace(/type="text\/plain"[^>]*>/, '>')) && held(body).includes('data-openplug-consent='), held(body));
check('held: an object', held(`<object type="text/html" data="${video}" width="9"></object>`) === `<object data-openplug-consent="marketing" data-openplug-service="YouTube" type="text/html" data-openplug-src="${video}" width="9"></object>`, held(`<object type="text/html" data="${video}" width="9"></object>`));
check('two services in one script wait for both', held('<script>gtag("config","G-A");fbq("init",1)</script>').startsWith('<script type="text/plain" data-openplug-consent="statistics + marketing"'));
check('hints to the browser', held('<link rel="preload" as="script" href="https://www.googletagmanager.com/gtag/js?id=G-A"><link rel=\'preconnect\' href=\'https://connect.facebook.net\'><link rel="dns-prefetch" href="//www.googletagmanager.com"><link rel="preconnect" href="https://fonts.gstatic.com"><link rel="stylesheet" href="/a.css">') === '<link rel="preconnect" href="https://fonts.gstatic.com"><link rel="stylesheet" href="/a.css">');
const big = php(`$o=array();foreach(array('1','0') as $jit){ini_set('pcre.jit',$jit);$x='';$t=microtime(true);$r=OpenPlug\\Consent\\hold_back('<html><head></head><script>var a="'.str_repeat('xy ',700000).'"</script>'.str_repeat('<div class="a" data-x=\\'{"a":"<b>"}\\'>x</div>',20000).'<img src="data:'.str_repeat('a',1500000).'"><script src="https://connect.facebook.net/x.js"></script></html>',$x);$o[]=strpos($r,'<script type="text/plain"')>0&&strlen($r)>4000000&&microtime(true)-$t<3;}return $o;`);
check('huge page', big.join() === 'true,true', big);
const early = php(`$h='<script>FIRST</script>';return OpenPlug\\Consent\\hold_back('<!doctype html><html><head><!-- <script> --><meta charset="utf-8"><title><script></title><script>var a;</script></head></html>',$h);`);
check('ours comes before the scripts written in the theme', early.includes('<title><script></title><script>FIRST</script><script>var a;'), early);
check('only pages', php(`$f=OpenPlug\\Consent\\buffer();return array($f('{"html":"<iframe src=\\'${video}\\'>"}'),strpos($f('<html><iframe src="${video}">'),'data-openplug')>0,strpos($f('<iframe src="${video}">'),'data-openplug')>0);`).join() === `{"html":"<iframe src='${video}'>"},true,true`);
check('feeds and data untouched', !/data-openplug-(?:src|service|consent=)|openplugConsent/.test((await guest.open('/feed/')).text + (await guest.open('/wp-json/wp/v2/pages')).text + (await guest.open('/wp-sitemap.xml')).text));
check('the same page for everybody', (await guest.open(link)).text === await (async () => { const other = new Browser(); other.cookies.openplug_consent = encodeURIComponent('{"version":1,"choices":{"marketing":true}}'); return (await other.open(link)).text; })());
check('plugins that ask are told that a yes is needed', php(`return array(apply_filters('wp_get_consent_type',''),apply_filters('wp_consent_api_registered_openplug-consent/openplug-consent.php',false));`).join() === 'optin,true');

const uuid = '0f9d2c7e-1111-4222-8333-444455556666';
const tell = (body) => guest.open('/wp-json/openplug-consent/v1/record', { method: 'POST', headers: { 'content-type': 'application/json' }, body: JSON.stringify(body) });
check('choice recorded', (await tell({ visitor: uuid, choices: { statistics: true, evil: true }, version: 1 })).status === 204);
check('bad data refused', (await tell({ visitor: '<b>', choices: {}, version: 1 })).status === 400);
check('a version that does not exist is refused', (await tell({ visitor: uuid, choices: {}, version: 999 })).status === 400);
const row = php(`global $wpdb;return $wpdb->get_row("SELECT * FROM {$wpdb->prefix}openplug_consent_log");`);
check('only what is needed', row.choices === 'preferences:no statistics:yes marketing:no' && row.visitor === uuid && Object.keys(row).join() === 'id,created,visitor,choices,version,services,how,shown', JSON.stringify(row));
check('choices listed', (await admin.open(`${PAGE}&tab=log`)).text.includes(uuid));
let refused = 0;
for (let i = 0; i < 22; i++) refused += (await tell({ visitor: uuid, choices: {}, version: 1 })).status === 429 ? 1 : 0;
check('limited', refused >= 2, refused);
const flood = (server) => php(`$n=0;foreach(${server} as $s){$_SERVER=array_merge($_SERVER,$s);$n+=OpenPlug\\Consent\\is_flood()?1:0;}return $n;`);
check('one IPv6 connection counts as one', flood(`array_map(function($i){return array('REMOTE_ADDR'=>'2001:db8:1:2::'.dechex($i));},range(1,30))`) === 10);
check('visitors behind one proxy are not one', flood(`array_map(function($i){return array('REMOTE_ADDR'=>'192.0.2.9','HTTP_X_FORWARDED_FOR'=>'198.51.100.'.$i.', 10.0.0.1');},range(1,60))`) === 0);
check('an invented header does not open the door', flood(`array_map(function($i){return array('REMOTE_ADDR'=>'192.0.2.10','HTTP_X_FORWARDED_FOR'=>'10.1.'.($i>>8).'.'.($i&255));},range(1,1010))`) === 10);
php(`global $wpdb;$wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '%transient%openplug_consent%'");$wpdb->query("DELETE FROM {$wpdb->prefix}openplug_consent_log");return 1;`);
const together = await Promise.all(Array.from({ length: 40 }, () => tell({ visitor: uuid, choices: {}, version: 1 })));
check('limited also when they arrive together', together.filter((r) => r.status === 204).length === 20 && php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_consent_log");`) === 20, together.map((r) => r.status));
php(`global $wpdb;$wpdb->query("DROP TABLE {$wpdb->prefix}openplug_consent_log");update_option('openplug_consent_db','0.0.1');wp_clear_scheduled_hook('openplug_consent_daily');return 1;`);
await guest.open('/');
check('ready after an automatic update', php(`global $wpdb;return $wpdb->get_var("SHOW TABLES LIKE '%openplug_consent_log'")&&wp_next_scheduled('openplug_consent_daily')?1:0;`) === 1);
await admin.follow(await admin.post('/wp-admin/admin-post.php', form((await admin.open(PAGE)).text, 'openplug_consent_again')));
check('ask again', (await guest.open('/')).text.includes('"version":2'), php(`return get_option('openplug_consent');`).version);
php(`global $wpdb;$wpdb->query("UPDATE {$wpdb->prefix}openplug_consent_log SET created='2020-01-01'");do_action('openplug_consent_daily');return 1;`);
check('old choices deleted', php(`global $wpdb;return (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}openplug_consent_log");`) === 0);
php(`$o=get_option('openplug_consent');$o['version']=1;$o['statistics']=array();update_option('openplug_consent',$o);return 1;`);
await browser((code) => php(`file_put_contents(WPMU_PLUGIN_DIR.'/h.php','<?php add_action("wp_head",function(){echo base64_decode("${Buffer.from(code).toString('base64')}");});');return 1;`));
php(`unlink(WPMU_PLUGIN_DIR.'/h.php');return 1;`);
await more(admin);
if (process.env.KEEP) {
  await admin.save(`${PAGE}&tab=settings`, 'openplug_consent', { google: 'block', never: '' });
  console.log(link);
  finish('consent');
}
const left = uninstall('openplug-consent');
check('nothing left', left.length === 0, left);
finish('consent');
