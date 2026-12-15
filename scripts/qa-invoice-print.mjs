import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { build } from 'esbuild';
import { chromium } from 'playwright-core';

// Exercise the production invoice component with synthetic data, without a server.
const { outputFiles } = await build({
    stdin: { loader: 'tsx', resolveDir: process.cwd(), contents: `
        import { createRoot } from 'react-dom/client';
        import InvoicePrint from './resources/js/pages/Billing/InvoicePrint';
        const ar = document.documentElement.lang === 'ar';
        const invoice = { invoice_number: 'DRAFT-123', status: 'draft', currency: 'GBP',
            period_from: '2026-01-01', period_to: '2026-01-31',
            account: { name: ar ? 'الحساب التجريبي' : 'Synthetic account' },
            subtotal: '12.00', tax: '1.50', total: '13.50' };
        createRoot(document.querySelector('main')).render(
            <InvoicePrint invoice={invoice} ar={ar} status={ar ? 'مسودة' : 'Draft'}
                items={[{ count: 12, amount: '12.00', tax_percent: '12.50' }]} />);
    ` },
    jsx: 'automatic', bundle: true, write: false, outdir: 'out',
});
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH });
try {
    for (const lang of ['ar', 'en']) {
        const page = await browser.newPage();
        await page.setContent(`<html lang="${lang}"><body><nav>PRIVATE-NAV</nav><main></main></body></html>`);
        await page.addStyleTag({ content: outputFiles.find(file => file.path.endsWith('.css')).text });
        await page.addScriptTag({ content: outputFiles.find(file => file.path.endsWith('.js')).text });
        await page.locator('button').waitFor();
        await page.evaluate(() => { window.print = () => { window.printRequested = true; }; });
        await page.locator('button').click();
        assert.ok(await page.evaluate(() => window.printRequested));
        const sheet = page.locator('.nx-invoice-sheet');
        assert.ok(await sheet.isHidden());
        await page.emulateMedia({ media: 'print' });
        assert.ok(await sheet.isVisible());
        assert.equal(await sheet.getAttribute('dir'), lang === 'ar' ? 'rtl' : 'ltr');
        assert.ok((await sheet.innerText()).includes(lang === 'ar' ? 'مسودة' : 'Draft'));
        const pdf = await page.pdf({ format: 'A4' });
        const text = execFileSync('pdftotext', ['-', '-'], { input: pdf, encoding: 'utf8' });
        assert.doesNotMatch(text, /PRIVATE-NAV/);
        for (const value of ['DRAFT-123', '12.00', '1.50', '13.50', 'GBP']) assert.ok(text.includes(value), value);
        assert.match(text, lang === 'ar' ? /\p{Script=Arabic}/u : /No payment is requested/);
        await page.close();
        console.log(lang, 'draft PDF passed');
    }
} finally {
    await browser.close();
}
