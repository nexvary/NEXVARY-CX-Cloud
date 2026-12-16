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
    const page = await browser.newPage({viewport:{width:1480,height:960}});
    page.setDefaultTimeout(9000);
    page.on('pageerror',err=>console.error(err.message));
    await page.addInitScript(value=>localStorage.setItem('nx-theme',value),theme);
    const org = {id:'lab',name:locale==='ar'?'مختبر القاهرة':'Cairo Lab'};
    const props = {locale,auth:{user:{id:'demo',name:'QA'},systemOwner:true,roles:['superadmin'],tenantAssigned:false,
        tenantContext:true,organization:{id:org.id,switchable:true,choices:[org]}},pbxStatus:{connected:true,active_calls:0}};
    const gateways=[{id:'lab',name:'Cairo • Loopback',provider:'SIPp',enabled:true,caller_id_number:'+12025550100',
        routes:[{id:'r',name:'Egypt mobile',enabled:true}],policy:{}}];
    const pages={
        '/pbx/v1/identities':['PBX/IdentityCenter',{name:org.name,organization:org.id,revision:1,owner:true,privacy:'disabled',required:false,
          lines:[{id:'l',number:'109'}],paths:[{id:'r',trunk_id:'lab',name:'Egypt mobile',enabled:true}],gateways:[{...gateways[0],preset_key:'telnyx'}],
          pool:[{id:'n',number:'+12025550123',kind:'company',state:'pending',label:locale==='ar'?'رقم الاختبار':'Lab number',expires:1800000000,lines:['l'],routes:['r'],gateways:['lab']}],
          profiles:{Telnyx:{enabled:true,identity:'PAI'},Twilio:{identity:'owned-or-verified'},'VoIP.ms':{},Vonage:{},DIDWW:{},Bandwidth:{},Flowroute:{},Wavix:{},QuestBlue:{},Sinch:{},'Generic SIP':{}},
          rules:[],audit:{current_page:1,data:[]},decisions:{current_page:1,data:[{line:'l',gateway:'lab',identity:'n',requested:'company',correlation:'lab-only',call_id:'lab-only',privacy:true,provider:'SIPp',destination:'••••000',
            admitted_at:1797292800,verification:{display:'DIFFERENT_NUMBER_DISPLAYED',events:[
                {at:1797292800,source:'admission',state:'PRIVACY_REQUESTED'},{at:1797292800,source:'admission',state:'POLICY_APPROVED'},
                {at:1797292810,source:'recipient',state:'DIFFERENT_NUMBER_DISPLAYED'}]},
            carrier:{status:'EXACT_MATCH',cost:'0.01',currency:'USD',differences:['seconds']}},
            {line:'l',gateway:'lab',identity:'n',requested:'company',correlation:'no-trace',call_id:'missing',privacy:true,provider:'SIPp'}]}}],
        '/dashboard':['Dashboard/Index',{organization_selected:true,stats:{extensions:1,trunks:1,calls_today:0,open_tickets:0,active_calls:0,available_trunks:1,unread_sms:0,today_call_minutes:0},pbx_health:{connected:true},trunks:[],services:{database:true,redis:true,freeswitch:true}}],
        '/pbx/sip-center':['PBX/SipCenter',{organization:org.name,lines:[{id:'l',number:'1001'}],admission:false,organizationId:org.id,checks:{endpoint:true,credential:true,cdr:true,mod_lua:true,mod_curl:true,mod_xml_cdr:true,callback:false},gateways}],
        '/pbx/outbound-routes/create':['PBX/Routes/Form',{type:'outbound',canScope:true,trunks:[{...gateways[0],sip_host:'127.0.0.1'}]}],
    };
    // Replay only the five sanitized CID-B messages from GitHub job 152970353031.
    // Keep the capture separate from the synthetic recipient and carrier fixtures.
    pages['/pbx/v1/identities'][1].decisions.data.push({
        call_id:'CID-B replay',provider:'SIPp',gateway:'lab',line:'l',identity:'n',requested:'company',
        correlation:'job-152970353031',privacy:true,ladder:[{"time":"2026-12-15 22:38:21.973376","out":true,"message":"INVITE"},{"time":"2026-12-15 22:38:21.973485","out":false,"message":"200"},{"time":"2026-12-15 22:38:21.973878","out":true,"message":"ACK"},{"time":"2026-12-15 22:38:24.634754","out":true,"message":"BYE"},{"time":"2026-12-15 22:38:24.634807","out":false,"message":"200"}]
    });
    await page.route('**/*',async route=>{
        const url=new URL(route.request().url());
        if(url.origin!=='https://qa.test')return route.abort();
        const path=url.pathname;
        if(path==='/pbx/v1/identities/history'){
            const data=route.request().postDataJSON();
            assert.equal(data.refresh,false);
            assert.equal(data.day,'2026-12-15');
            return route.fulfill({json:{more:false,items:[{
                call_id:'00000000-0000-4000-8000-000000000001',started:Date.parse('2026-12-15T19:39:42Z')/1000,
                duration:26,billable:0,cause:'NORMAL_CLEARING',destination:'••••100',masked:true,
                gateway:null,privacy:null,carrier:{status:'SCOPE_REQUIRED'}
            }]}});
        }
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
        if(evidence){
            await page.evaluate(()=>{
                if(document.querySelector('#fixture-label'))return;
                const badge=document.createElement('span');
                badge.id='fixture-label';
                badge.textContent='QA · SYNTHETIC / بيانات اصطناعية';
                badge.style.cssText='position:fixed;bottom:4px;right:4px;z-index:9999;background:#173454;color:white;padding:4px';
                document.body.append(badge);
            });
            await page.screenshot({path:evidence+'/'+name+'-'+locale+'-'+theme+'.jpg',quality:84,fullPage:true});
        }
    };
    await page.goto('https://qa.test/pbx/v1/identities');
    const tab=i=>page.locator('[data-cid-tab="'+i+'"]').click();
    await page.locator('[data-cid]').waitFor();
    assert.equal(await page.locator('[data-cid-tab]').count(),16);
    await shot('overview');
    await tab(9);
    const history=page.locator('details[data-history]');
    await history.locator('summary').click();
    await history.locator('[name=day]').fill('2026-12-15');
    await history.locator('form button').click();
    await history.getByText('NO_PRIVATE_ADMISSION_EVIDENCE').waitFor();
    if(process.env.QA_HISTORY) await history.screenshot({path:process.env.QA_HISTORY+'/'+locale+'-'+theme+'.png'});
    await history.locator('summary').click();
    await page.locator('article details summary').first().click();
    await page.locator('article').last().locator('details summary').last().click();
    assert.equal(await page.locator('article table tbody tr').count(),5);
    await shot('diagnostics');
    for(const [i,name] of [[12,'identity-diagnostics'],[13,'carrier-records'],[14,'field-plan'],[15,'support']]){
        await tab(i);
        await shot(name);
    }
    await tab(8);
    await shot('providers');
    await tab(3);
    await page.locator('select[name=scope]').selectOption('queue');
    await shot('queue');
    await page.locator('select[name=scope]').selectOption('countryGroup');
    await shot('international');
    await tab(10);
    await shot('security');
    await tab(7);
    await shot('privacy');
    await tab(1);
    await shot('pool');
    await page.getByRole('button',{name:/Permanently revoke|إلغاء اعتماد الرقم للمؤسسة/}).click();
    await shot('revocation');
    await page.locator('dialog button[type=button]').click();
    await page.locator('[type=search]').fill('50123');
    assert.equal(await page.locator('[data-cid] article').count(),1);
    await page.locator('[type=search]').fill('99999');
    await page.locator('[data-cid] article').waitFor({state:'hidden'});
    await page.locator('[type=search]').fill('');
    await page.setViewportSize({width:390,height:844});
    await page.reload();
    await tab(1);
    await page.locator('[data-cid] article').waitFor();
    await shot('mobile');
    await tab(7);
    await page.locator('[data-cid] form button').click();
    await page.locator('dialog[open] input[name=code]').waitFor();
    console.log('PASS identity center',locale,theme);
    await page.close();
}
await browser.close();
