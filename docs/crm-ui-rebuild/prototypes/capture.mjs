#!/usr/bin/env node
// Static, dependency-free browser checks. Only file:// prototype resources are loaded.
import { spawn } from 'node:child_process';
import { mkdtemp, mkdir, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, resolve, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const root = resolve(here, '../../..');
const chrome = process.env.CHROME_PATH || join(root, '.runtime/browsers/153.0.8010.52/chrome-headless-shell-mac-arm64/chrome-headless-shell');
const profile = await mkdtemp(join(tmpdir(), 'marketcrm-prototype-'));
const out = join(here, 'captures');
await mkdir(out, { recursive: true });
const child = spawn(chrome, ['--headless', '--no-sandbox', '--disable-gpu', '--remote-debugging-port=0', `--user-data-dir=${profile}`, 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'] });
let socket;
try {
  const endpoint = await new Promise((yes, no) => {
    let log = '';
    const deadline = setTimeout(() => no(new Error('Chrome did not expose CDP within 15 s')), 15000);
    child.on('error', no);
    child.stderr.on('data', chunk => {
      log += chunk;
      const match = log.match(/DevTools listening on (ws:\/\/[^\s]+)/);
      if (match) { clearTimeout(deadline); yes(match[1]); }
    });
    child.on('exit', code => no(new Error(`Chrome exited ${code}: ${log.slice(-500)}`)));
  });
  socket = new WebSocket(endpoint);
  await new Promise((yes, no) => { socket.addEventListener('open', yes, { once: true }); socket.addEventListener('error', no, { once: true }); });
  let sequence = 0;
  const jobs = new Map();
  const events = new Map();
  const errors = [];
  const requests = new Set();
  socket.addEventListener('message', event => {
    const message = JSON.parse(event.data);
    if (message.id) {
      const job = jobs.get(message.id);
      if (job) { jobs.delete(message.id); message.error ? job.no(new Error(JSON.stringify(message.error))) : job.yes(message.result); }
    } else {
      if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
      if (message.method === 'Network.requestWillBeSent') requests.add(message.params.request.url);
      for (const listener of events.get(message.method) || []) listener(message);
    }
  });
  const send = (method, params = {}, sessionId) => new Promise((yes, no) => {
    const id = ++sequence;
    jobs.set(id, { yes, no });
    socket.send(JSON.stringify({ id, method, params, ...(sessionId ? { sessionId } : {}) }));
  });
  const { targetId } = await send('Target.createTarget', { url: 'about:blank' });
  const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
  const cdp = (method, params) => send(method, params, sessionId);
  const evaluate = async expression => {
    const result = await cdp('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
    return result.result.value;
  };
  await cdp('Page.enable');
  await cdp('Runtime.enable');
  await cdp('Network.enable');
  await cdp('Page.bringToFront');
  await cdp('Emulation.setFocusEmulationEnabled', { enabled: true });
  const screens = ['overview', 'stock', 'receipt', 'purchase', 'approval'];
  const sizes = [{ name: 'desktop', width: 1440, height: 900 }, { name: 'tablet', width: 768, height: 1024 }, { name: 'mobile', width: 390, height: 844 }];
  const checks = [];
  async function navigate(screen, state, theme, size, preference = 'light') {
    await cdp('Emulation.setDeviceMetricsOverride', { width: size.width, height: size.height, deviceScaleFactor: 1, mobile: false });
    await cdp('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: preference }, { name: 'prefers-reduced-motion', value: 'reduce' }] });
    const url = new URL(pathToFileURL(join(here, 'index.html')));
    url.search = new URLSearchParams({ screen, state, theme }).toString();
    const loaded = new Promise(yes => {
      const listener = message => {
        if (message.sessionId !== sessionId) return;
        events.get('Page.loadEventFired').delete(listener); yes();
      };
      if (!events.has('Page.loadEventFired')) events.set('Page.loadEventFired', new Set());
      events.get('Page.loadEventFired').add(listener);
    });
    await cdp('Page.navigate', { url: url.href });
    await loaded;
    await evaluate('document.fonts.ready.then(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))');
    return evaluate(`(() => {
      const main = document.querySelector('main');
      const visible = el => el.getClientRects().length > 0;
      const unnamed = [...document.querySelectorAll('input:not([type=hidden]),select,textarea')].filter(visible).filter(el => !el.labels?.length && !el.getAttribute('aria-label')).map(el => el.outerHTML);
      const clippedMetrics = [...main.querySelectorAll('.metrics dd')].filter(el => el.scrollWidth > el.clientWidth + 2).map(el => el.textContent);
      return {
        screen: document.body.dataset.screen, state: document.body.dataset.state,
        theme: document.documentElement.dataset.theme, viewport: [innerWidth,innerHeight],
        h1Count: main.querySelectorAll('h1').length,
        bodyOverflow: document.body.scrollWidth > innerWidth,
        mainOverflow: main.getBoundingClientRect().right > innerWidth + 1,
        unnamedControls: unnamed, clippedMetrics,
        tableCount: main.querySelectorAll('table').length,
        captions: [...main.querySelectorAll('table')].every(el => el.caption),
        horizontalRegions: [...main.querySelectorAll('.table-scroll')].filter(el => el.scrollWidth > el.clientWidth + 1).length,
        canvas: getComputedStyle(document.documentElement).getPropertyValue('--canvas').trim(),
        font: getComputedStyle(document.body).fontFamily,
        height: document.documentElement.scrollHeight
      };
    })()`);
  }
  async function capture(name, full = false) {
    const size = await evaluate('({ width: innerWidth, height: document.documentElement.scrollHeight })');
    const result = await cdp('Page.captureScreenshot', { format: 'png', captureBeyondViewport: full, ...(full ? { clip: { x: 0, y: 0, width: size.width, height: size.height, scale: 1 } } : {}) });
    await writeFile(join(out, `${name}.png`), Buffer.from(result.data, 'base64'));
  }
  for (const size of sizes) {
    for (const screen of screens) {
      const states = ['full', 'loading', 'empty', 'error', 'restricted', ...(['purchase', 'approval'].includes(screen) ? ['pending', 'stale'] : [])];
      for (const state of states) {
        const result = await navigate(screen, state, 'light', size);
        checks.push({ ...result, size: size.name, preference: 'light' });
        if (state === 'full') await capture(`${screen}-${size.name}-light`, size.name !== 'desktop');
        if (screen === 'approval' && size.name === 'desktop' && ['pending', 'stale'].includes(state)) await capture(`${screen}-${state}-desktop-light`);
        if (size.name === 'desktop' && ((screen === 'purchase' && state === 'loading') || (screen === 'stock' && state === 'empty') || (screen === 'receipt' && state === 'error'))) await capture(`${screen}-${state}-desktop-light`);
      }
    }
  }
  for (const screen of screens) {
    const result = await navigate(screen, 'full', 'dark', sizes[0], 'light');
    checks.push({ ...result, size: 'desktop', preference: 'light' });
    if (['overview', 'approval'].includes(screen)) await capture(`${screen}-desktop-dark`);
  }
  const systemDark = await navigate('stock', 'full', 'system', sizes[2], 'dark');
  const systemLight = await navigate('stock', 'full', 'system', sizes[2], 'light');
  const longLayout = await navigate('stock', 'full', 'light', { width: 2560, height: 1440 });
  const compactLayout = await navigate('overview', 'full', 'light', { width: 1280, height: 800 });
  checks.push({ ...systemDark, size: 'mobile', preference: 'dark' }, { ...systemLight, size: 'mobile', preference: 'light' }, { ...longLayout, size: 'wide', preference: 'light' }, { ...compactLayout, size: 'laptop', preference: 'light' });

  await navigate('stock', 'full', 'light', sizes[0]);
  await evaluate('document.querySelector("[data-lot-detail]").focus(); document.querySelector("[data-lot-detail]").click()');
  const stockDetail = await evaluate('({ open: document.getElementById("lot-detail").open, activeInDialog: document.getElementById("lot-detail").contains(document.activeElement), rows: document.querySelectorAll("#lot-detail tbody tr").length })');
  await capture('stock-lot-detail-desktop-light');
  await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
  await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
  await new Promise(yes => setTimeout(yes, 80));
  stockDetail.escapeClosed = await evaluate('!document.getElementById("lot-detail").open');
  stockDetail.focusReturned = await evaluate('document.activeElement.hasAttribute("data-lot-detail")');
  await navigate('stock', 'full', 'light', sizes[2]);
  await evaluate('document.getElementById("menu-open").focus(); document.getElementById("menu-open").click()');
  const mobileMenu = await evaluate('({ open: document.getElementById("mobile-nav").open, activeInDialog: document.getElementById("mobile-nav").contains(document.activeElement) })');
  await cdp('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
  await cdp('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
  await new Promise(yes => setTimeout(yes, 80));
  mobileMenu.escapeClosed = await evaluate('!document.getElementById("mobile-nav").open');
  mobileMenu.focusReturned = await evaluate('document.activeElement.id === "menu-open"');
  await navigate('purchase', 'full', 'light', sizes[0]);
  await evaluate('document.getElementById("purchase-note").value = "Ghi chú được giữ nguyên khi chưa rõ kết quả"');
  await evaluate('document.querySelector("[data-command-form]").requestSubmit()');
  const pending = await evaluate('({ state: document.body.dataset.state, formLocked: document.querySelector("fieldset").disabled, buttonLocked: document.querySelector("button[type=submit]").disabled, notePreserved: document.getElementById("purchase-note").value === "Ghi chú được giữ nguyên khi chưa rõ kết quả", text: document.querySelector("[role=status]")?.textContent })');
  await navigate('overview', 'full', 'light', sizes[0]);
  await cdp('Emulation.setScriptExecutionDisabled', { value: true });
  await cdp('Page.reload');
  await new Promise(yes => setTimeout(yes, 300));
  const withoutScript = await evaluate('({ h1: document.querySelector("main h1")?.textContent, rows: document.querySelectorAll("main tbody tr").length })');
  await cdp('Emulation.setScriptExecutionDisabled', { value: false });
  const failures = checks.filter(check => check.h1Count !== 1 || check.bodyOverflow || check.mainOverflow || check.unnamedControls.length || check.clippedMetrics.length || !check.captions);
  const interactionFailures = [];
  if (!stockDetail.open || !stockDetail.activeInDialog || !stockDetail.escapeClosed || !stockDetail.focusReturned || stockDetail.rows !== 2) interactionFailures.push('stock detail');
  if (!mobileMenu.open || !mobileMenu.activeInDialog || !mobileMenu.escapeClosed || !mobileMenu.focusReturned) interactionFailures.push('mobile menu');
  if (pending.state !== 'pending' || !pending.formLocked || !pending.buttonLocked || !pending.notePreserved) interactionFailures.push('command pending');
  if (withoutScript.rows !== 3 || !withoutScript.h1) interactionFailures.push('noscript');
  const report = { browser: chrome, date: new Date().toISOString(), fixturesOnly: true, matrixChecks: checks.length, checks, stockDetail, mobileMenu, pending, withoutScript, runtimeErrors: errors, nonFileRequests: [...requests].filter(url => !url.startsWith('file:') && !url.startsWith('data:')), failures, interactionFailures };
  await writeFile(join(out, 'validation.json'), JSON.stringify(report, null, 2) + '\n');
  console.log(JSON.stringify({ matrixChecks: checks.length, failures, interactionFailures, stockDetail, mobileMenu, pending, withoutScript, runtimeErrors: errors, nonFileRequests: report.nonFileRequests, out }, null, 2));
  process.exitCode = failures.length || interactionFailures.length || errors.length ? 1 : 0;
} finally {
  if (socket) socket.close();
  child.kill('SIGTERM');
  await new Promise(yes => child.once('exit', yes));
  await rm(profile, { recursive: true, force: true });
}
