import assert from 'node:assert/strict';
import { mkdirSync, readFileSync } from 'node:fs';
import { chromium } from 'playwright-core';

// Render the real production bundle with synthetic Inertia data and no upstream requests.
const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
const script = manifest['resources/js/app.tsx'];
const css = manifest['resources/css/nexvary.css'].file;
const browser = await chromium.launch({ executablePath: process.env.QA_CHROMIUM_PATH });
const evidence = process.env.QA_SCREENSHOTS;
if (evidence) mkdirSync(evidence, { recursive: true });
for (const [locale, theme] of [['ar','day'],['en','night'],['en','day'],['ar','night']]) {
    const page = await browser.newPage({viewport:{width:1600,height:1050}});
    page.setDefaultTimeout(9000);
    page.on('pageerror',err=>console.error(err.message));
    await page.addInitScript(value=>localStorage.setItem('nx-theme',value),theme);
    const org = {id:'lab',name:locale==='ar'?'مختبر القاهرة':'Cairo Lab'};
    const props = {locale,auth:{user:{id:'demo',name:'QA'},systemOwner:true,roles:['superadmin'],tenantAssigned:false,
        tenantContext:true,organization:{id:org.id,switchable:true,choices:[org]}},pbxStatus:{connected:true,active_calls:0}};
    const gateways=[{id:'lab',review:'a'.repeat(64),name:'Cairo • Loopback',provider:'SIPp',enabled:true,caller_id_number:'+12025550100',
        routes:[{id:'r',name:'Egypt mobile',enabled:true}],policy:{}}];
    const pages={
        '/dashboard':['Dashboard/Index',{organization_selected:true,stats:{extensions:1,trunks:1,calls_today:0,open_tickets:0,active_calls:0,available_trunks:1,unread_sms:0,today_call_minutes:0},pbx_health:{connected:true},trunks:[],services:{database:true,redis:true,freeswitch:true}}],
        '/pbx/sip-center':['PBX/SipCenter',{organization:org.name,lines:[{id:'l',number:'1001'}],admission:false,organizationId:org.id,checks:{endpoint:true,credential:true,cdr:true,mod_lua:true,mod_curl:true,mod_xml_cdr:true,callback:false},gateways}],
        '/pbx/outbound-routes/create':['PBX/Routes/Form',{type:'outbound',canScope:true,trunks:[{...gateways[0],sip_host:'127.0.0.1'}]}],
    };
    await page.route('**/*',async route=>{
        const url=new URL(route.request().url());
        if(url.origin!=='https://qa.test')return route.abort();
        const path=url.pathname;
        const center=pages['/pbx/sip-center'][1];
        if(path==='/pbx/sip-center/admission'){
            const data=route.request().postDataJSON();
            assert.equal(data.organization,'lab');
            assert.equal(data.maximum_seconds,90);
            assert(data.reserve_spending && data.confirmed && center.checks.callback);
            center.limits=data;
            center.admission=true;
            return route.fulfill({json:{saved:true}});
        }
        if(path==='/pbx/sip-center/lab/policy'){
            const data=route.request().postDataJSON();
            assert.equal(data.review,gateways[0].review);
            assert.deepEqual(data.lines,['l']);
            assert.deepEqual(data.routes,['r']);
            assert(data.confirmed && data.mode==='telnyx' && center.admission);
            gateways[0].policy=data;
            return route.fulfill({json:{saved:true}});
        }
        if(pages[path]){
            const [component,view]=pages[path];
            const data={component,props:{...props,...view},url:path,version:'test'};
            if(route.request().headers()['x-inertia'])return route.fulfill({headers:{'X-Inertia':'true'},json:data});
            return route.fulfill({contentType:'text/html',body:`<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${css}"><script type="module" src="/build/${script.file}"></script></head><body><div id="app" data-page='${JSON.stringify(data)}'></div></body></html>`});
        }
        if(path==='/settings/clock')return route.fulfill({json:{timestampMs:Date.now(),timeZone:'UTC'}});
        if(/^\/(build\/assets|images\/design)\/[a-zA-Z0-9_.-]+$/.test(path))return route.fulfill({path:'public'+path});
        return route.abort();
    });
    const shot=async name=>{
        await page.evaluate(()=>document.fonts.ready);
        if(evidence)await page.screenshot({path:evidence+'/'+name+'-'+locale+'-'+theme+'.jpg',quality:84});
    };
    await page.goto('https://qa.test/pbx/sip-center');
    const form=page.locator('[data-admission] form');
    await form.locator('[name=seconds]').fill('90');
    await form.locator('[name=confirm]').check();
    assert(await form.locator('button').isDisabled());
    pages['/pbx/sip-center'][1].checks.callback=true;
    await page.locator('[data-admission] button').first().click();
    await page.waitForFunction(()=>!document.querySelector('[data-admission] button[type=submit]').disabled);
    await shot('admission');
    await form.locator('button').click();
    await form.waitFor({state:'detached'});
    await page.locator('article summary').click();
    await page.locator('select[aria-label="Caller ID"]').selectOption('telnyx');
    const info=page.locator('article details');
    for(const input of await info.locator('input').all())await input.check();
    page.on('dialog',d=>d.accept());
    await info.locator('button').click();
    await page.locator('article summary').filter({hasText:'Telnyx CLIR'}).waitFor();
    await info.scrollIntoViewIfNeeded();
    await shot('privacy');
    console.log('PASS readiness, activation, private grants',locale,theme);
    await page.close();
}
await browser.close();
