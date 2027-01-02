import { chromium } from 'playwright-core';
import { transform } from 'esbuild';
import { readFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

const code = await transform(await readFile('resources/js/pages/PBX/Fax/follow.ts', 'utf8'),
  { loader: 'ts', format: 'iife', globalName: 'watcher' });
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH });
try {
  const page = await browser.newPage();
  const requests = [];
  const states = ['submitted', 'delivered'];
  const id = '8203f750-1000-4000-8000-000000000010';
  const confirmed = '2026-01-01T01:02:03Z';
  await page.route('**/*', route => {
    const req = route.request();
    if (req.isNavigationRequest()) return route.fulfill({ contentType: 'text/html', body: '<output></output>' });
    requests.push([req.method(), req.headers()['x-fax-watch']]);
    const state = states.shift();
    return route.fulfill({ headers: {'X-Inertia': 'true'}, json: {
      component: 'PBX/Fax/Outbox', props: {watchScope: 'lab', jobs: {data: [
        {id, state, confirmed_at: state === 'delivered' ? confirmed : null, pages: 2},
      ]}},
    }});
  });
  await page.goto('https://fax.invalid/pbx/fax/outbox');
  await page.addScriptTag({content: code.code});
  await page.evaluate(id => {
    window.stopWatching = watcher.follow([{id, state:'queued'}], 'lab', rows => {
      document.querySelector('output').textContent = JSON.stringify(rows[0]);
    }, stale => { document.body.dataset.stale = String(stale); });
    window.dispatchEvent(new Event('online'));
  }, id);
  await page.waitForFunction(() => document.querySelector('output').textContent.includes('submitted'));
  await page.context().setOffline(true);
  await page.waitForFunction(() => document.body.dataset.stale === 'true');
  await page.context().setOffline(false);
  await page.waitForFunction(() => document.querySelector('output').textContent.includes('delivered'));
  assert.deepEqual(JSON.parse(await page.locator('output').textContent()), {id, state:'delivered', confirmed_at:confirmed, pages:2});
  await page.evaluate(() => { window.dispatchEvent(new Event('online')); window.stopWatching(); });
  assert.deepEqual(requests, [['GET', id], ['GET', id]]);
  console.log('PASS Chromium reconnect, two status reads, no replay');
} finally { await browser.close(); }
