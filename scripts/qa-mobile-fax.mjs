import { chromium } from 'playwright-core';
import { transform } from 'esbuild';
import { readFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

const code = await transform(await readFile('resources/js/pages/PBX/Fax/scan.ts', 'utf8'),
  { loader: 'ts', format: 'iife', globalName: 'scan' });
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH });
try {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await page.addScriptTag({ content: code.code });
  const result = await page.evaluate(async () => {
    const pages = [];
    for (const word of ['ONE', 'TWO', 'THREE']) {
      const canvas = document.createElement('canvas');
      canvas.width = 450;
      canvas.height = 600;
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = 'white';
      ctx.fillRect(0,0,450,600);
      ctx.fillStyle = 'black';
      ctx.font = '54px sans-serif';
      ctx.fillText(word,60,230);
      const blob = await new Promise(resolve => canvas.toBlob(resolve));
      pages.push(await scan.scanPhoto(new File([blob], 'test.png', { type: 'image/png' })));
    }
    const file = scan.scanPdf([pages[0], pages[2]]);
    let blocked = 0;
    for (const batch of [[], Array(51).fill(pages[0]), [{ ...pages[0], jpeg: new Blob([new Uint8Array(4194304)]) }]]) {
      try { scan.scanPdf(batch); } catch { blocked++; }
    }
    pages.forEach(p => URL.revokeObjectURL(p.preview));
    return { blocked, pdf: Array.from(new Uint8Array(await file.arrayBuffer())) };
  });
  assert.equal(result.blocked, 3);
  const bytes = Buffer.from(result.pdf);
  const text = bytes.toString('latin1');
  assert.match(text, /\/Count 2 /);
  assert.match(text, /%PDF-1\.4/);
  const start = Number(text.match(/startxref\n(\d+)/)[1]);
  assert.equal(text.slice(start, start+4), 'xref');
  text.slice(start).split('\n').slice(3,11).forEach((entry, i) => {
    assert.ok(text.slice(Number(entry.slice(0,10))).startsWith((i+1)+' 0 obj'));
  });
  console.log('Synthetic phone scan, removal, page bounds, size limit and PDF offsets passed');
} finally { await browser.close(); }
