import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { appendFile, mkdir, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { currentTotp } from './qa-totp.mjs';

const { QA_BASE_URL: base, QA_SETUP_TOKEN: setupKey, QA_DB_PASSWORD: databasePassword,
    QA_ADMIN_PASSWORD: password, QA_LOCALE: locale, QA_VIEW: view,
    QA_ESL_EXPECTED, QA_CHROMIUM_PATH, GITHUB_SHA, QA_COMMIT } = process.env;

assert(base && setupKey && databasePassword && password && (locale === 'ar' || locale === 'en'));
const viewport = view === 'mobile' ? { width: 390, height: 844 } : { width: 1440, height: 900 };
const dir = join('visual-evidence', `${locale}-${view}`);
await mkdir(dir, { recursive: true });
const browser = await chromium.launch(QA_CHROMIUM_PATH ? {
    executablePath: QA_CHROMIUM_PATH,
    args: ['--no-sandbox', '--no-zygote', '--single-process', '--disable-breakpad', '--disable-software-rasterizer'],
} : {});

const page = await browser.newPage({ viewport, reducedMotion: 'reduce', colorScheme: 'dark' });
page.setDefaultTimeout(15_000);
const errors = [];
page.on('pageerror', error => errors.push(error.message));

const record = async (name, result = 'pass') => {
    await page.locator('h1').waitFor();
    await page.locator('#nprogress').waitFor({ state: 'hidden' });
    assert.equal(await page.locator('html').getAttribute('dir'), locale === 'ar' ? 'rtl' : 'ltr');
    assert(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `Horizontal overflow at ${name}`);
    const filename = `${name}.png`;
    await page.screenshot({ path: join(dir, filename), animations: 'disabled' });
    await appendFile(join(dir, 'index.tsv'), [
        filename, name, process.env.RUNNER_OS ?? 'Debian local', `Chromium ${browser.version()}`,
        `${viewport.width}×${viewport.height}`, locale, QA_COMMIT ?? GITHUB_SHA ?? 'working tree', result,
    ].join('\t') + '\n');
};

const checkDashboardCards = async () => {
    await page.getByRole('heading', { name: locale === 'ar' ? 'منصة الاتصالات المتكاملة' : 'Integrated Communications Platform', exact: true }).waitFor();
    const modules = page.getByTestId('dashboard-modules');
    const ownerDestinations = [
        '/admin/extensions', '/admin/sms', '/admin/contacts', '/admin/billing', '/admin/voice', '/settings/server',
    ];
    const icons = modules.locator('[data-product-icon]');
    await icons.last().waitFor();
    assert.deepEqual(await modules.getByRole('link').evaluateAll(links => links.map(link => link.getAttribute('href'))), ownerDestinations);
    assert.equal(await icons.count(), ownerDestinations.length);
    const invalidIcons = await icons.evaluateAll(async icons => {
        const invalid = await Promise.all(icons.map(async icon => {
            const visible = icon.getBoundingClientRect().width > 0;
            if (icon instanceof HTMLImageElement) {
                try {
                    await icon.decode();
                    return visible && icon.naturalWidth > 0 && icon.width === 24 && icon.alt === ''
                        ? null : icon.dataset.productIcon;
                } catch {
                    return icon.dataset.productIcon;
                }
            }
            return icon instanceof SVGSVGElement && visible && icon.getAttribute('aria-hidden') === 'true'
                && icon.getAttribute('width') === '24' && icon.viewBox.baseVal.width === 24
                && icon.querySelector('path') !== null ? null : icon.getAttribute('data-product-icon');
        }));
        return invalid.filter(name => name !== null);
    });
    assert.deepEqual(invalidIcons, [], 'Dashboard module icons must load and be decorative');
    const headings = modules.getByRole('heading', { level: 2 });
    assert.equal(await headings.count(), ownerDestinations.length, 'Dashboard module titles are missing');
    const clipped = await headings.evaluateAll(items => items.filter(heading => {
        const description = heading.nextElementSibling;
        return heading.clientWidth === 0 || heading.scrollWidth > heading.clientWidth + 1
            || !description || description.scrollWidth > description.clientWidth + 1;
    }).map(heading => heading.textContent));
    assert.deepEqual(clipped, [], 'Dashboard module text is clipped');
};

const submit = () => page.locator('form button[type=submit]').click();
const field = (name, value) => page.locator(`form [name="${name}"]`).fill(value);
const waitForResult = ok => page.locator(`[data-testid="result"][data-ok="${ok}"]`).waitFor();
const path = () => new URL(page.url()).pathname;
const clickNext = () => page.getByRole('button', { name: locale === 'ar' ? 'التالي' : 'Next', exact: true }).click();

try {
    await writeFile(join(dir, 'index.tsv'), 'file\tscreen\tenvironment\tbrowser\tviewport\tlanguage\tcommit\tresult\n');
    const response = await page.goto(base + '/setup');
    assert.equal(response.status(), 200);
    await page.locator('#setup-locale').selectOption(locale);
    await page.locator(`html[lang="${locale}"]`).waitFor();
    await record('01-welcome');
    const csrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const unauthorized = await page.request.post(base + '/setup/complete', { headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, data: {} });
    assert.equal(unauthorized.status(), 403);
    const payloadWithWrongToken = await page.request.post(base + '/setup/readiness', { headers: { 'X-Setup-Token': setupKey, Accept: 'application/json' }, data: {} });
    assert.equal(payloadWithWrongToken.status(), 419);

    await field('token', setupKey);
    await submit();
    await page.locator('[role=progressbar][aria-valuenow="2"]').waitFor();
    await page.getByRole('button', { name: locale === 'ar' ? 'التالي' : 'Next', exact: true }).waitFor();
    await record('02-system-readiness');
    await clickNext();

    await record('03-postgresql-configuration');
    await field('password', 'deliberately-incorrect-for-isolated-test');
    await submit();
    await waitForResult(false);
    await record('04-postgresql-rejected-credentials', 'expected failure');
    await field('password', databasePassword);
    await submit();
    await waitForResult(true);
    await record('05-postgresql-recovered');
    await clickNext();

    await record('06-redis-configuration');
    const redisPort = await page.locator('input[name="port"]').inputValue();
    await field('port', '1');
    await submit();
    await waitForResult(false);
    await record('07-redis-connection-failed', 'expected failure');
    await field('port', redisPort);
    await submit();
    await waitForResult(true);
    await record('08-redis-recovered');
    await clickNext();

    await record('09-freeswitch-configuration');
    await submit();
    const esl = QA_ESL_EXPECTED === 'true';
    await waitForResult(esl);
    await record('10-freeswitch-check', esl ? 'authenticated status verified' : 'service unavailable; installer continues');
    await page.getByRole('button', {
        name: esl ? (locale === 'ar' ? 'التالي' : 'Next') : (locale === 'ar' ? 'المتابعة دون الاتصالات الهاتفية' : 'Continue without telephony'),
        exact: true,
    }).click();

    await record('11-initial-administrator');
    await field('name', 'QA Administrator');
    await field('email', 'admin@example.test');
    await field('password', password);
    await field('password_confirmation', 'different-test-password');
    await submit();
    await waitForResult(false);
    await record('12-administrator-validation', 'expected failure');
    await field('password_confirmation', password);
    await submit();
    await page.locator('[role=progressbar][aria-valuenow="7"]').waitFor();
    await record('13-review-and-validation');

    const complete = page.waitForResponse(response => new URL(response.url()).pathname === '/setup/complete');
    await submit();
    await page.getByTestId('working').waitFor({ timeout: 4000 });
    await record('14-installation-progress');
    const installed = await complete;
    assert.equal(installed.status(), 200, 'Installation request failed');
    await page.locator('[role=progressbar][aria-valuenow="8"]').waitFor();
    await record('15-installation-success');
    assert.equal((await page.request.get(base + '/setup')).status(), 404);
    await page.locator('a[href="/login"]').click();
    await page.waitForURL('**/login');
    const installedCsrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const repeated = await page.request.post(base + '/setup/complete', {
        headers: { 'X-CSRF-TOKEN': installedCsrf, 'X-Setup-Token': setupKey, Accept: 'application/json' }, data: {},
    });
    assert.equal(repeated.status(), 404);
    await record('16-login');
    await field('email', 'admin@example.test');
    await field('password', 'deliberately-wrong-admin-password');
    await submit();
    await page.locator('[role=alert]').waitFor();
    assert.equal(path(), '/login');
    await record('17-login-rejected', 'expected failure');
    await field('password', password);
    await submit();
    await page.waitForURL('**/settings/mfa/enroll');
    await page.reload();
    const enrollment = JSON.parse(await page.locator('#app').getAttribute('data-page'));
    assert(enrollment.props.secret && process.env.QA_ADMIN_TOTP_FILE);
    await writeFile(process.env.QA_ADMIN_TOTP_FILE, enrollment.props.secret, { mode: 0o600 });
    await page.locator('form input[autocomplete=one-time-code]').fill(currentTotp(enrollment.props.secret));
    await submit();
    await page.waitForURL('**/settings/mfa/recovery');
    await page.goto(base + '/dashboard');
    await page.waitForURL('**/dashboard');
    const switchToDay = page.getByRole('button', { name: locale === 'ar' ? 'التبديل إلى المظهر النهاري' : 'Switch to day theme', exact: true });
    const switchToNight = page.getByRole('button', { name: locale === 'ar' ? 'التبديل إلى المظهر الليلي' : 'Switch to night theme', exact: true });
    await page.locator('html[data-nx-theme="night"]').waitFor();
    await checkDashboardCards();
    await record('18-authenticated-dashboard');
    await switchToDay.click();
    await page.locator('html[data-nx-theme="day"]').waitFor();
    await page.reload();
    await page.locator('html[data-nx-theme="day"]').waitFor();
    assert.equal(path(), '/dashboard', 'Session was lost after reload');
    await checkDashboardCards();
    await record('18-authenticated-dashboard-day');
    await switchToNight.click();
    await page.locator('html[data-nx-theme="night"]').waitFor();

    if (view === 'mobile') {
        await page.locator('button[aria-controls="app-navigation"]').click();
        await record('19-mobile-navigation');
    }
    await page.locator('#app-navigation [data-section="settings"]').click();

    await page.waitForURL('**/admin');
    await record('20-administration-guide');
    for (const module of ['trunks', 'extensions', 'inbound', 'outbound', 'ivr', 'queues', 'sms', 'contacts', 'billing', 'voice', 'security', 'maintenance']) {
        await page.locator(`main a[href="/admin/${module}"]`).click();
        await page.waitForURL(`**/admin/${module}`);
        if (module === 'extensions') {
            await field('number', '1001');
            await field('description', 'QA Reception');
            await page.locator('main form button').click();
            await page.getByText('QA Reception', { exact: true }).waitFor();
        }
        if (module === 'contacts') {
            await field('first_name', 'Test');
            await field('last_name', 'Customer');
            await field('email', 'customer@example.test');
            await page.locator('main form button').click();
            await page.getByText('customer@example.test', { exact: true }).waitFor();
        }
        await record(`21-admin-${module}`);
        await page.locator('main a[href="/admin"]').first().click();
        await page.waitForURL('**/admin');
    }
    await page.goto(base + '/settings/integrations');
    const catalog = page.getByRole('region', {
        name: locale === 'ar' ? 'كتالوج مزوّدي SIP (25)' : 'SIP provider catalog (25)',
    });
    await catalog.waitFor();
    const providerLinks = await catalog.locator('a[target="_blank"]').evaluateAll(links => links.map(link => link.href));
    assert.equal(providerLinks.length, 24);
    assert.equal(await catalog.getByText('Localphone', { exact: true }).count(), 1);
    assert.equal(await catalog.locator('a[target="_blank"][aria-label*="Localphone"]').count(), 0);
    assert.ok(providerLinks.every(url => new URL(url).protocol === 'https:'));
    for (const provider of ['Telnyx', 'Sinch']) {
        const label = locale === 'ar' ? `وثائق ${provider}` : `${provider} documentation`;
        await catalog.getByRole('link', { name: label, exact: true }).waitFor();
    }
    await record('22-sip-provider-catalog');

    const telnyxPresetLink = catalog.locator('a[href="/pbx/trunks/create?preset=telnyx"]');
    const telnyxPresetLinkCount = await telnyxPresetLink.count();
    if (telnyxPresetLinkCount === 1) {
        await telnyxPresetLink.click();
        await page.waitForURL('**/pbx/trunks/create?preset=telnyx');
        const providerPicker = page.locator('#gateway-provider');
        assert.equal(await providerPicker.inputValue(), 'telnyx');
        assert.equal(await page.locator('input[placeholder="sip.example.com"]').inputValue(), 'sip.telnyx.com');
        await page.locator('#provider-search').fill('twilio');
        assert.deepEqual(await providerPicker.locator('option').evaluateAll(options => options.map(option => option.value)),
            ['', 'telnyx', 'twilio']);
        await providerPicker.selectOption('twilio');
        assert.equal(await page.locator('main input[type=number]').inputValue(), '5061');
        assert.equal(await page.locator('input[placeholder="sip.example.com"]').inputValue(), '');
        await record('22-sip-provider-picker');
        await providerPicker.selectOption('generic');
        const ipAuthentication = locale === 'ar' ? 'المصادقة بعنوان IP' : 'IP authentication';
        await page.getByRole('button', { name: ipAuthentication, exact: true }).click();
        await page.getByPlaceholder('e.g. Telnyx-Primary').fill('Synthetic gateway from catalog');
        await page.getByPlaceholder('sip.example.com').fill('gateway.example.test');
        await page.locator('form button[type=submit]').click();
        await page.waitForURL('**/pbx/trunks');
        await page.getByText('Synthetic gateway from catalog', { exact: true }).first().waitFor();
    } else {
        assert.equal(telnyxPresetLinkCount, 0, 'The Telnyx preset action must not be duplicated.');
        const gatewayStatus = await catalog.getByRole('status').innerText();
        const validUnavailableState = locale === 'ar'
            ? /اختر مؤسسة نشطة قبل إنشاء بوابة SIP|خدمة إدارة بوابات SIP غير متاحة على هذا الخادم/.test(gatewayStatus)
            : /Select an active organization before creating a SIP gateway|SIP gateway management is unavailable on this server/.test(gatewayStatus);
        assert.ok(validUnavailableState, `The catalog should explain why gateway actions are unavailable: ${gatewayStatus}`);
        assert.equal(await catalog.locator('a[href^="/pbx/trunks/create"]').count(), 0);
        await record('22-sip-provider-picker', 'not applicable: gateway creation is unavailable');
    }

    await page.goto(base + '/profile');
    const profileDetails = page.locator('form').filter({ has: page.getByRole('heading', {
        name: locale === 'ar' ? 'بيانات الحساب' : 'Account details',
    }) });
    await profileDetails.getByRole('textbox').fill('QA Updated Administrator');
    await profileDetails.getByLabel(locale === 'ar' ? 'المنطقة الزمنية' : 'Time zone').selectOption('Africa/Cairo');
    const savedProfile = page.waitForResponse(response => new URL(response.url()).pathname === '/profile'
        && response.request().method() === 'PATCH');
    await profileDetails.getByRole('button', { name: locale === 'ar' ? 'حفظ' : 'Save', exact: true }).click();
    await savedProfile;
    await page.getByRole('heading', { name: 'QA Updated Administrator', exact: true }).waitFor();
    await page.reload();
    assert.equal(await profileDetails.getByLabel(locale === 'ar' ? 'المنطقة الزمنية' : 'Time zone').inputValue(), 'Africa/Cairo');
    await page.locator('main input[type=file]').setInputFiles({
        name: 'avatar.png',
        mimeType: 'image/png',
        buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGNgCJoDAAFEAO88F7G4AAAAAElFTkSuQmCC', 'base64'),
    });
    await page.getByRole('button', { name: locale === 'ar' ? 'رفع الصورة' : 'Upload picture', exact: true }).click();
    const avatar = page.locator('main img[src^="/profile/avatar"]');
    await avatar.waitFor();
    await avatar.evaluate(image => image.decode());
    await record('22-profile');

    const openInformation = async (slug) => {
        if (!path().startsWith('/info/')) {
            if (view === 'mobile') {
                const toggle = page.locator('button[aria-controls="app-navigation"]');
                if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click();
            }
            const navigation = page.locator('#app-navigation');
            await navigation.waitFor({ state: 'visible' });
            await navigation.locator('[data-section="info"]').click();
            await page.waitForURL('**/info/about');
        }
        if (slug !== 'about') {
            await page.locator('nav ol button[aria-expanded]').click();
            await page.locator(`[data-tool-search] a[data-tool="/info/${slug}"]`).click();
        }
        await page.waitForURL(`**/info/${slug}`);
    };

    await openInformation('about');
    const searchGuide = page.getByRole('textbox', { name: locale === 'ar' ? 'ابحث في الدليل' : 'Search the guide' });
    const systemQuestion = page.getByRole('button', {
        name: locale === 'ar' ? 'ما متطلبات الخادم؟' : 'What are the server requirements?',
    });
    await searchGuide.fill(locale === 'ar' ? 'متطلبات الخادم' : 'server requirements');
    await systemQuestion.focus();
    await systemQuestion.press('Enter');
    assert.equal(await systemQuestion.getAttribute('aria-expanded'), 'true');
    await page.getByText(/Debian 13.*Ubuntu 24.04/).waitFor();
    const language = page.locator('header select').filter({ has: page.locator('option[value="ar"]') });
    const otherLocale = locale === 'ar' ? 'en' : 'ar';
    const savePreference = (languageCode) => Promise.all([
        page.waitForResponse(response => response.url().endsWith('/settings/preferences/locale') && response.ok()),
        language.selectOption(languageCode),
    ]);
    await savePreference(otherLocale);
    await page.locator(`html[lang="${otherLocale}"]`).waitFor();
    assert.equal(await searchGuide.inputValue(), locale === 'ar' ? 'متطلبات الخادم' : 'server requirements');
    await savePreference(locale);
    await page.locator(`html[lang="${locale}"]`).waitFor();
    await record('23-about-system-night');
    await switchToDay.click();
    await record('23-about-system-day');

    await openInformation('developer');
    await page.getByRole('heading', { name: locale === 'ar' ? 'حول المطور' : 'About the Developer' }).waitFor();
    await page.getByText(locale === 'ar' ? 'ملكية خاصة' : 'Proprietary', { exact: true }).waitFor();
    assert.equal(await page.getByRole('link', { name: 'nexvary.com', exact: true }).getAttribute('href'), 'https://nexvary.com');
    await record('24-about-developer-day');
    await switchToNight.click();
    await record('24-about-developer-night');

    await openInformation('contact-developer');
    await page.getByRole('heading', { name: locale === 'ar' ? 'التواصل مع المطور' : 'Contact Developer' }).waitFor();
    const website = page.getByRole('link', { name: locale === 'ar' ? 'موقع NEXVARY الرسمي' : 'Official NEXVARY website' });
    assert.equal(await website.getAttribute('href'), 'https://nexvary.com');
    await page.getByText(locale === 'ar' ? 'لم يُضبط بريد دعم لهذا التثبيت.' : 'Support email has not been configured for this installation.').waitFor();
    if (locale === 'ar') {
        const families = await page.evaluate(async () => {
            const regular = await document.fonts.load('400 16px Amiri', 'التواصل');
            const bold = await document.fonts.load('700 16px Amiri', 'المطور');
            return [getComputedStyle(document.documentElement).fontFamily, regular.length, bold.length];
        });
        assert.match(families[0], /^Amiri\b/);
        assert.ok(families[1] > 0 && families[2] > 0, 'Regular and bold Amiri must both load');
    }
    await record('25-contact-developer');
    await page.getByRole('link', { name: locale === 'ar' ? 'الرجوع إلى صفحة المطور' : 'Back to About Developer' }).click();
    await page.waitForURL('**/info/developer');

    if (view === 'mobile') {
        const toggle = page.locator('button[aria-controls="app-navigation"]');
        if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click();
    }
    await page.locator('#app-navigation [data-action="logout"]').click();
    await page.waitForURL('**/login');
    const protectedPage = await page.request.get(base + '/dashboard', { maxRedirects: 0 });
    assert.equal(protectedPage.status(), 302);
    assert.match(protectedPage.headers().location, /\/login$/);
    assert.deepEqual(errors, []);
    console.log(`Browser scenario passed for ${locale} / ${view} (${viewport.width}×${viewport.height})`);
} catch (error) {
    if (errors.length) console.error(errors);
    throw error;
} finally {
    await browser.close();
}
