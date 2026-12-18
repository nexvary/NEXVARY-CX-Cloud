import { strict as assert } from 'node:assert';
import { build } from 'esbuild';
import { chromium } from 'playwright-core';
import { execFileSync } from 'node:child_process';
import { readFile } from 'node:fs/promises';

const { outputFiles } = await build({ stdin: { loader: 'tsx', resolveDir: process.cwd(), contents: `
    import {createRoot} from 'react-dom/client';
    import QueueHistory from './resources/js/pages/PBX/Queues/QueueHistory';
    createRoot(document.querySelector('main')).render(<QueueHistory base="/pbx/queues/lab" ar={document.dir==='rtl'}/>);
` }, jsx: 'automatic', bundle: true, write: false });
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH || '/usr/bin/chromium', args: ['--no-sandbox'] });
try {
    for (const ar of [false, true]) {
        const page = await browser.newPage();
        await page.route('https://queue.test/**', route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/') return route.fulfill({ contentType: 'text/html', body: '<html dir="'+(ar?'rtl':'ltr')+'"><main></main></html>' });
            const day = url.searchParams.get('interval') === 'day';
            return route.fulfill({ json: Array.from({ length: day ? 31 : 12 }, (_, i) => ({
                period: (day?'2026-01-':'2026-')+String(i+1).padStart(2,'0'), answered: 7, missed: 3, asa: 12.5, sla: 70, destination: '555123456'
            })) });
        });
        await page.goto('https://queue.test/');
        await page.addScriptTag({ content: outputFiles[0].text });
        for (const i of [0,1]) {
            await page.locator('button').nth(i).click();
            await page.locator('tbody tr').nth(i?11:30).waitFor();
            const [file] = await Promise.all([page.waitForEvent('download'), page.getByText('CSV').click()]);
            const csv = await readFile(await file.path(),'utf8');
            assert.equal(csv.split('\r\n').length,i?13:32);
            assert.ok(csv.includes(',7,3,12.5,70') && !csv.includes('555123456'));
            const [popup] = await Promise.all([page.waitForEvent('popup'),page.getByText(/PDF/).click()]);
            const pdf = await popup.pdf();
            const data = execFileSync('pdftotext',['-','-'],{input:pdf}).toString();
            assert.ok(data.includes('12.5') && !data.includes('555123456'));
            await popup.close();
        }
        await page.close();
    }
    console.log('PASS daily and monthly CSV and print PDF in Arabic and English');
} finally { await browser.close(); }
