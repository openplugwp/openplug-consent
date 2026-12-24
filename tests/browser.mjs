// What really leaves the browser, before and after the answer. Needs Chrome: its path in CHROME, or in the usual places.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { createServer } from 'node:http';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { check, php, url } from './lib.mjs';

const chromePath = [process.env.CHROME, '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/usr/bin/google-chrome', '/usr/bin/chromium'].find((p) => p && existsSync(p));
const sleep = (ms) => new Promise((done) => setTimeout(done, ms));

/** Opens Chrome, out of sight and without other sites, and gives what is needed to drive one page. */
export async function open() {
  if (!chromePath) {
    console.log('  no Chrome: what happens in the browser was not tested');
    return null;
  }
  const folder = mkdtempSync(join(tmpdir(), 'openplug-'));
  const chrome = spawn(chromePath, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${folder}`, '--no-first-run', '--window-size=1200,900', `--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE ${new URL(url).hostname} , EXCLUDE 127.0.0.1`, 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
  const port = await new Promise((done) => {
    let text = '';
    chrome.stderr.on('data', (piece) => { text += piece; const found = text.match(/127\.0\.0\.1:(\d+)\/devtools/); if (found) done(found[1]); });
  });
  let target;
  for (let i = 0; i < 40 && !target; i++) {
    target = (await (await fetch(`http://127.0.0.1:${port}/json`, {})).json()).find((t) => t.type === 'page');
    if (!target) await sleep(100);
  }
  const socket = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((done) => { socket.onopen = done; });
  let n = 0;
  const waiting = {};
  const page = { errors: [], asked: [] };
  socket.onmessage = ({ data }) => {
    const message = JSON.parse(data);
    if (message.id) waiting[message.id]?.(message.result ?? message);
    else if (message.method === 'Runtime.exceptionThrown') page.errors.push(message.params.exceptionDetails.exception?.description ?? message.params.exceptionDetails.text);
    else if (message.method === 'Page.javascriptDialogOpening') page.send('Page.handleJavaScriptDialog', { accept: true }); // "Leave the page?"
    else if (message.method === 'Network.requestWillBeSent') page.asked.push(message.params.request.url);
  };
  page.send = (method, params = {}) => new Promise((done) => { waiting[++n] = done; socket.send(JSON.stringify({ id: n, method, params })); });
  page.run = async (expression) => {
    const r = await page.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true, userGesture: true });
    return r.exceptionDetails ? `ERR ${r.exceptionDetails.exception?.description}` : r.result?.value;
  };
  page.go = async (address, more = 500) => {
    page.asked.length = 0;
    await page.send('Page.navigate', { url: new URL(address, url).href });
    for (let i = 0; i < 60; i++) { await sleep(100); if (await page.run(`location.href!=='about:blank'&&document.readyState==='complete'`) === true) break; }
    await sleep(more);
  };
  page.key = async (key, code) => { for (const type of ['keyDown', 'keyUp']) await page.send('Input.dispatchKeyEvent', { type, key, code: key, windowsVirtualKeyCode: code }); await sleep(100); };
  page.press = async (selector, more = 600) => { const r = await page.run(`document.querySelector(${JSON.stringify(selector)}).click()`); await sleep(more); return r; };
  page.close = async () => { chrome.kill(); await sleep(300); rmSync(folder, { recursive: true, force: true, maxRetries: 5 }); };
  for (const domain of ['Page', 'Runtime', 'Network']) await page.send(`${domain}.enable`);
  return page;
}

export default async function test(setHead) {
  const page = await open();
  if (!page) return;
  // The services: a server of ours, with their names in the address.
  const got = [];
  // A script nobody holds back, such as that of a theme, that brings others.
  const loader = () => `addEventListener('DOMContentLoaded',()=>{
let s=document.createElement('script');s.src='${base}/connect.facebook.net/one.js';s.onload=()=>window.told=1;document.head.append(s);
s=document.createElement('script');s.setAttribute('src','${base}/connect.facebook.net/two.js');document.head.append(s);
let f=document.createElement('iframe');f.src='${base}/www.youtube.com/embed/made';f.id='made';document.querySelector('#place').append(f);
document.querySelector('#place').insertAdjacentHTML('beforeend','<iframe id="written" src="${base}/www.youtube.com/embed/written"></iframe>');
document.querySelector('#place').append(Object.assign(document.createElement('div'),{innerHTML:'<b>x</b><iframe id="inner" src="${base}/www.youtube.com/embed/inner"></iframe>'}));
});`;
  let base = '';
  const server = createServer((request, response) => {
    got.push(request.url);
    response.setHeader('Content-Type', request.url.includes('.js') ? 'text/javascript' : 'text/html');
    response.end(request.url === '/fine.js' ? loader() : request.url.includes('.js') ? `(window.ran=window.ran||[]).push(${JSON.stringify(request.url.split('/').pop())});document.cookie='_fbp=1;path=/';` : 'x');
  });
  await new Promise((done) => server.listen(0, '127.0.0.1', done));
  base = `http://127.0.0.1:${server.address().port}`;
  try {
    setHead(`<link rel="preload" as="script" href="${base}/connect.facebook.net/preload.js"><script src="${base}/connect.facebook.net/page.js"></script><script>fbq=1;window.after=(window.ran||[]).length;//fbq(</script>
<script src="${base}/fine.js"></script>`);
    const link = php(`return get_permalink(wp_insert_post(['post_type'=>'page','post_title'=>'Browser','post_status'=>'publish','post_content'=>'<!-- wp:html --><a id="link" href="#">x</a><iframe id="first" width="560" height="315" src="${base}/www.youtube.com/embed/first"></iframe><div id="tab" style="display:none"><iframe id="hidden" src="${base}/www.youtube.com/embed/hidden"></iframe></div><div id="place"></div><iframe id="covered" width="560" height="315" srcdoc="Cover" src="${base}/www.youtube.com/embed/covered"></iframe><!-- /wp:html -->']));`);
    const services = () => got.filter((address) => /facebook|youtube/.test(address));
    await page.go(link);
    check('browser: nothing before the answer', services().length === 0 && got.includes('/fine.js'), got);
    check('browser: banner open', await page.run(`document.querySelector('#openplug-consent').open`) === true);
    check('browser: a notice for each frame that is seen', await page.run(`['first','made','written','inner','hidden'].map(i=>!!document.getElementById(i).previousElementSibling?.matches('.openplug-consent-blocked')).join()`) === 'true,true,true,true,false');
    await page.run(`document.querySelector('#tab').style.display='block';1`);
    await sleep(200);
    check('browser: a notice when a closed tab opens', await page.run(`!!document.querySelector('#tab .openplug-consent-blocked')`) === true);
    check('browser: yes and no look the same', await page.run(`['background-color','color','font-size','padding','border','font-weight','min-height'].every(p=>{const [a,b]=['accept','reject'].map(n=>getComputedStyle(document.querySelector('[data-openplug-do='+n+']')).getPropertyValue(p));return a===b})`) === true, await page.run(`JSON.stringify(['accept','reject'].map(n=>{const s=getComputedStyle(document.querySelector('[data-openplug-do='+n+']'));return ['background-color','color','font-size','padding','border','font-weight','min-height'].map(p=>s.getPropertyValue(p))}))`));
    await page.key('Tab', 9);
    check('browser: the keyboard finds the banner first', await page.run(`document.activeElement.closest('#openplug-consent')!==null`) === true, await page.run(`document.activeElement.outerHTML.slice(0,200)`));
    await page.key('Escape', 27);
    check('browser: Escape is not an answer', await page.run(`document.querySelector('#openplug-consent').open&&!document.cookie.includes('openplug_consent')`) === true);
    await page.press('#first ~ x, .openplug-consent-blocked button');
    check('browser: showing one video is not a yes to the rest', services().join() === '/www.youtube.com/embed/first' && await page.run(`!document.cookie.includes('openplug_consent')`) === true, services());
    got.length = 0;
    await page.press('[data-openplug-do=close]');
    check('browser: no after closing with the X', services().length === 0 && await page.run(`document.cookie.includes('openplug_consent')&&!document.querySelector('#openplug-consent').open`) === true, services());
    await page.run(`document.querySelector('.openplug-consent-reopen').focus();document.querySelector('.openplug-consent-reopen').click();1`);
    const reopened = await page.run(`document.querySelector('#openplug-consent').open`);
    await page.key('Escape', 27);
    check('browser: opened again, Escape closes it and gives the focus back', reopened === true && await page.run(`!document.querySelector('#openplug-consent').open&&document.activeElement.matches('.openplug-consent-reopen')`) === true, await page.run('document.activeElement.outerHTML.slice(0,200)'));
    await page.press('.openplug-consent-reopen', 100);
    const label = await page.run(`document.querySelector('[data-openplug-do=close]').getAttribute('aria-label')`);
    const answer = await page.run('document.cookie');
    await page.press('[data-openplug-do=close]', 100);
    check('browser: opened again, the X changes nothing and says so', label === 'Close without changes' && answer === await page.run(`document.querySelector('#openplug-consent').open?'open':document.cookie`), label);
    await page.go(link);
    check('browser: the no is remembered', services().length === 0 && await page.run(`document.querySelector('#openplug-consent').open`) === false, services());
    await page.press('.openplug-consent-reopen', 100);
    await page.press('[data-openplug-do=accept]', 1000);
    check('browser: after a yes everything runs', ['page.js', 'one.js', 'two.js'].every((f) => got.some((a) => a.endsWith(f))) && ['first', 'made', 'written', 'inner', 'hidden'].every((f) => got.some((a) => a.endsWith(f))), services());
    check('browser: in order, and the page is told', await page.run('window.ran.indexOf("page.js")<window.after&&window.told===1') === true, await page.run('JSON.stringify([window.after,window.told,window.ran])'));
    check('browser: a frame with a cover of its own does not ask for the address behind it', !got.some((a) => a.endsWith('covered')) && await page.run(`document.querySelector('#covered').contentDocument.body.innerText`) === 'Cover', services());
    check('browser: no notice left', await page.run(`document.querySelectorAll('.openplug-consent-blocked').length`) === 0);
    got.length = 0;
    await page.go(link, 800);
    check('browser: the yes is remembered', services().length >= 8, services());
    const before = await page.run(`document.cookie.includes('_fbp')`);
    got.length = 0;
    await page.press('.openplug-consent-reopen', 100);
    await page.press('[data-openplug-do=reject]', 1800);
    check('browser: taken back, its cookies go and nothing runs', before === true && services().length === 0 && await page.run(`!document.cookie.includes('_fbp')&&!window.told`) === true, [before, services(), await page.run('document.cookie')]);
    // A yes given when the purpose was still asked for.
    await page.press('.openplug-consent-reopen', 100);
    await page.press('[data-openplug-do=accept]', 800);
    php(`OpenPlug\\Consent\\settings()->update(array('categories'=>array('statistics')));return 1;`);
    got.length = 0;
    await page.go(link);
    check('browser: a yes stays a yes after the X', await (async () => { await page.press('.openplug-consent-reopen', 100); await page.press('[data-openplug-do=close]', 300); return page.run(`/statistics%22%3Atrue/.test(document.cookie)`); })() === true, await page.run('document.cookie'));
    check('browser: a purpose turned off never runs', services().length === 0 && await page.run(`document.querySelectorAll('.openplug-consent-blocked button').length`) === 0, services());
    php(`OpenPlug\\Consent\\settings()->update(array('categories'=>array('preferences','statistics','marketing')));return 1;`);
    check('browser: no errors', page.errors.length === 0, page.errors.join('\n'));
  } finally {
    await page.close();
    server.close();
  }
}
