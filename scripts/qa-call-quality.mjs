import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';
import { assessAudio } from '../resources/js/pages/CallCenter/audioMetrics.ts';

function report(time, received, lost, sent, source = 1) {
  return new Map([
    ['rx', { type: 'inbound-rtp', kind: 'audio', packetsReceived: received, packetsLost: lost, timestamp: time, ssrc: source, jitter: .035 }],
    ['tx', { type: 'outbound-rtp', kind: 'audio', packetsSent: sent, ssrc: 2, transportId: 't' }],
    ['t', { selectedCandidatePairId: 'pair' }], ['pair', { state: 'succeeded', currentRoundTripTime: .19 }],
  ]);
}
const initial = assessAudio(report(1, 500, 4, 300));
assert.equal(initial.quality.loss, undefined);
assert.deepEqual(assessAudio(report(5001, 590, 14, 500), initial.current).quality,
  { rttMs: 190, jitterMs: 35, loss: 10, stalled: false });
assert.equal(assessAudio(report(5001, 500, 4, 500), initial.current).quality.stalled, true);
assert.equal(assessAudio(report(5001, 500, 4, 300), initial.current).quality.stalled, false);
assert.equal(assessAudio(report(5001, 0, 0, 0, 99), initial.current).quality.loss, undefined);
assert.deepEqual(assessAudio(new Map()).quality, {});
console.log('PASS synthetic jitter, round trip, loss, missing stream, silence and stalled reception');

const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH,
  args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] });
try {
  for (const locale of ['ar', 'en']) {
    const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
    page.setDefaultTimeout(10000);
    const errors = [], unexpected = [];
    page.on('pageerror', error => errors.push(error.message));
    const props = { locale, extensions: [{ id: 'fixture', number: '109' }], browserRegistration: true,
      callQuality: true, auth: { user: { id: 'fixture', name: 'QA' }, roles: ['agent'], tenantAssigned: true, tenantContext: true } };
    await page.route('**/*', async route => {
      const request = route.request();
      const url = new URL(request.url());
      if (url.origin !== 'https://qa.test' || request.method() !== 'GET') {
        unexpected.push(url.origin);
        return route.abort();
      }
      if (url.pathname === '/') {
        const data = JSON.stringify({ component: 'CallCenter/BrowserRegistration', url: '/', version: 'qa', props });
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head>
          <meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${manifest['resources/css/nexvary.css'].file}">
          <script type="module" src="/build/${manifest['resources/js/app.tsx'].file}"></script>
          </head><body><div id="app" data-page='${data}'></div></body></html>` });
      }
      if (url.pathname === '/settings/clock') return route.fulfill({ json: { timestampMs: Date.now() } });
      if (/^\/(build\/assets|images\/design)\/[a-zA-Z0-9_.-]+$/.test(url.pathname)) return route.fulfill({ path: 'public' + url.pathname });
      return route.abort();
    });
    await page.goto('https://qa.test/');
    const card = page.getByRole('region', { name: 'Nexvary Call Quality Center' });
    const button = card.getByRole('button');
    await button.click();
    await card.getByText(/تحدّث الآن|Speak now/).waitFor();
    await button.click();
    await button.click();
    await card.getByText(/انتهى التشغيل|Playback ended/).waitFor();
    await card.getByText(/\d+ ms/).waitFor();
    assert.deepEqual(errors, []);
    assert.deepEqual(unexpected, []);
    console.log('PASS', locale, 'synthetic browser mic, cancel, local playback, HTTPS timing');
    await page.close();
  }
} finally { await browser.close(); }
