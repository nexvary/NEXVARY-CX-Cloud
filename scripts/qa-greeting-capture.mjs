import { chromium } from 'playwright-core';
import { transform } from 'esbuild';
import { readFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

const code = await transform(await readFile('resources/js/pages/PBX/Announcements/capture.ts', 'utf8'),
  { loader: 'ts', format: 'iife', globalName: 'greeting' });
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH,
  args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] });
try {
  const page = await browser.newPage();
  await page.route('**/*', route => route.fulfill({ contentType:'text/html', body:'<audio controls></audio>' }));
  await page.goto('https://greeting.invalid');
  await page.addScriptTag({content:code.code});
  const result = await page.evaluate(async () => {
    const raw = await greeting.capture(new AbortController().signal, end => setTimeout(end, 1800));
    const file = greeting.wave(raw, 0, 16000);
    const audio = document.querySelector('audio');
    audio.src = URL.createObjectURL(file);
    await new Promise((resolve, reject) => { audio.onloadedmetadata = resolve; audio.onerror = reject; });
    return [raw.length > 16000, file.size, audio.duration, raw.some(v => Math.abs(v) > 0.001)];
  });
  assert.deepEqual(result, [true, 32044, 1, true]);
  console.log('PASS synthetic microphone, mono PCM, trim, one-second browser preview');
} finally { await browser.close(); }
