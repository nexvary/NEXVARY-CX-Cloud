import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

// No media or credentials leave the page. Exercise the production bundle against a 15 s synthetic tone.
const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const pcm = Buffer.alloc(8000 * 15 * 2);
for (let i = 0; i < pcm.length / 2; ++i) pcm.writeInt16LE(Math.round(6000 * Math.sin(i * Math.PI / 4)), 2 * i);
const header = Buffer.from('524946460000000057415645666d74201000000001000100401f0000803e0000020010006461746100000000', 'hex');
header.writeUInt32LE(36 + pcm.length, 4);
header.writeUInt32LE(pcm.length, 40);
const wav = Buffer.concat([header, pcm]);
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH, args: ['--mute-audio'] });
try {
  for (const locale of ['ar', 'en']) {
    const ar = locale === 'ar';
    const page = await browser.newPage({ viewport: { width: ar ? 390 : 1440, height: 844 } });
    page.setDefaultTimeout(6000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const props = { locale, auth: { user: { id: 'fixture', name: 'QA' }, roles: ['admin'], tenantAssigned: true, tenantContext: true },
      can_access_media: true, pending_deletions: 0, recording_retention_days: 30, holds: null, recording_consent: null,
      recording_quota: { limit_mib: 1, used_bytes: 980000, status: 'warning' },
      records: { data: ['tone', 'missing'].map(id => ({ id, caller_id_number: '1001', destination_number: '1002',
        duration_seconds: 15, started_at: '2026-01-01 12:00:00' })) } };
    await page.route('**/*', async route => {
      const request = route.request();
      const url = new URL(request.url());
      if (url.origin !== 'https://qa.test' || request.method() !== 'GET') {
        errors.push(url.origin);
        return route.abort();
      }
      if (url.pathname === '/call-center/recordings') {
        const data = JSON.stringify({ component: 'CallCenter/Recordings', url: url.pathname, version: 'qa', props });
        return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html><head>
          <meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${manifest['resources/css/nexvary.css'].file}">
          <script type="module" src="/build/${manifest['resources/js/app.tsx'].file}"></script>
          </head><body><div id="app" data-page='${data}'></div></body></html>` });
      }
      if (url.pathname === '/call-center/recordings/tone/media') {
        const range = /^bytes=(\d+)-(\d*)$/.exec(request.headers().range ?? '');
        if (!range) return route.fulfill({ contentType: 'audio/wav', body: wav });
        const first = Number(range[1]), last = Math.min(Number(range[2] || wav.length - 1), wav.length - 1);
        return route.fulfill({ status: 206, contentType: 'audio/wav', body: wav.subarray(first, last + 1),
          headers: { 'Accept-Ranges': 'bytes', 'Content-Range': `bytes ${first}-${last}/${wav.length}` } });
      }
      if (url.pathname === '/call-center/recordings/missing/media') return route.fulfill({ status: 404 });
      if (/^\/(build\/assets|images\/design)\/[a-zA-Z0-9_.-]+$/.test(url.pathname)) return route.fulfill({ path: 'public' + url.pathname });
      return route.abort();
    });
    await page.goto('https://qa.test/call-center/recordings');
    await page.getByRole('alert').filter({ hasText: ar ? '٩٠٪' : '90%' }).waitFor();
    const play = page.getByRole('button', { name: ar ? 'تشغيل التسجيل' : 'Play recording', exact: true });
    await play.first().click();
    const audio = page.locator('audio');
    await page.waitForFunction(() => document.querySelector('audio')?.currentTime > 0);
    assert.equal(await audio.evaluate(el => { el.pause(); el.currentTime = 0; return el.duration; }), 15);
    const speed = page.getByLabel(ar ? 'سرعة التشغيل' : 'Playback speed');
    for (const rate of [0.5, 1.25, 2]) {
      await speed.selectOption(String(rate));
      assert.equal(await audio.evaluate(el => el.playbackRate), rate);
    }
    const next = page.getByRole('button', { name: ar ? 'تقديم 10 ثوانٍ' : 'Forward 10 seconds' });
    const back = page.getByRole('button', { name: ar ? 'إرجاع 10 ثوانٍ' : 'Back 10 seconds' });
    for (const [button, target] of [[next, 10], [next, 15], [back, 5], [back, 0]]) {
      await button.click();
      await page.waitForFunction(t => {
        const player = document.querySelector('audio');
        return !player.seeking && Math.abs(player.currentTime - t) < 0.01;
      }, target);
    }
    await play.click();
    await page.getByRole('alert').filter({ hasText: ar ? 'تعذر تشغيل' : 'Cannot play' }).waitFor();
    assert.equal(await next.isDisabled(), true);
    assert.equal(await speed.isDisabled(), true);
    assert.deepEqual(errors, []);
    await page.close();
    console.log('PASS', locale, 'quota warning, WAV playback, speed, seeking, bounds and unavailable recording');
  }
} finally { await browser.close(); }
