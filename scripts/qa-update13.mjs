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
    const gateways=[{id:'lab',name:'Cairo • Loopback',provider:'SIPp',enabled:true,caller_id_number:'+12025550100',
        routes:[{id:'r',name:'Egypt mobile',enabled:true}],policy:{mode:'telnyx',lines:['l'],routes:['r']}}];
    const pages={
        '/dashboard':['Dashboard/Index',{organization_selected:true,stats:{extensions:1,trunks:1,calls_today:0,open_tickets:0,active_calls:0,available_trunks:1,unread_sms:0,today_call_minutes:0},pbx_health:{connected:true},trunks:[],services:{database:true,redis:true,freeswitch:true}}],
        '/pbx/sip-center':['PBX/SipCenter',{organization:org.name,lines:[{id:'l',number:'1001'}],admission:true,gateways}],
        '/pbx/outbound-routes/create':['PBX/Routes/Form',{type:'outbound',canScope:true,trunks:[{...gateways[0],sip_host:'127.0.0.1'}]}],
    };
    await page.route('**/*',async route=>{
        const url=new URL(route.request().url());
        if(url.origin!=='https://qa.test')return route.abort();
        const path=url.pathname;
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
    await page.goto('https://qa.test/dashboard');
    const centers=page.locator('[data-testid="centers"]');
    await centers.locator('a[href="/settings/operations"]').waitFor();
    assert.equal(await page.locator('html').getAttribute('dir'),locale==='ar'?'rtl':'ltr');
    assert.equal(await page.locator('html').getAttribute('data-nx-theme'),theme);
    await shot('dashboard');
    await centers.locator('a[href="/pbx/sip-center"]').click();
    await page.locator('[data-route-panel]').waitFor();
    assert((await page.locator("#app-main").innerText()).includes(org.name));
    assert.equal(await page.locator('dialog[open]').count(),0);
    await shot('sip');
    await page.locator('[data-sip-panel]').click();
    await page.frameLocator('[data-window="/pbx/sip-center"] iframe').locator('article').waitFor();
    await page.locator('[data-window="/pbx/sip-center"] header button').first().click();
    await page.locator('[data-route-panel]').click();
    const panel=page.locator('[data-window="/pbx/outbound-routes/create"]');
    const frame=panel.frameLocator('iframe');
    await frame.locator('#route-name').fill('Egypt mobile');
    await frame.locator('[aria-label="E.164"]').fill('+201000000000');
    await frame.locator('#route-trunk_id').selectOption('lab');
    await frame.locator('[aria-label="Extension"]').fill('1001');
    const title=panel.locator('header strong');
    const original=await panel.boundingBox();
    const box=await title.boundingBox();
    await page.mouse.move(box.x+20,box.y+10);
    await page.mouse.down();
    await page.mouse.move(box.x+105,box.y+40,{steps:5});
    await page.mouse.up();
    await page.waitForFunction(x=>document.querySelector('[data-window*="create"]').getBoundingClientRect().x>x,original.x+30);
    const buttons=panel.locator('header button');
    await buttons.first().click();
    await panel.waitFor({state:'hidden'});
    await page.locator('[data-route-panel]').click();
    assert.equal(await page.locator('[data-window]').count(),2);
    assert.equal(await frame.locator('#route-name').inputValue(),'Egypt mobile');
    await buttons.nth(1).click();
    await page.locator('[data-window-bar] button').first().click();
    await page.waitForTimeout(250);
    await shot('workspace');
    if (locale==='ar' && theme==='day') {
        // Both endpoints live in the same workspace frame. No microphone, TURN or provider.
        const lab=page.frames().find(f=>f!==page.mainFrame() && f.url().endsWith('/pbx/sip-center'));
        await lab.evaluate(async ()=>{
            const ctx=new AudioContext();
            await ctx.resume();
            if(ctx.state!=='running')throw new Error('Audio context inactive');
            const peers=[new RTCPeerConnection({iceServers:[]}),new RTCPeerConnection({iceServers:[]})];
            const [a,b]=peers;
            for (const [i,p] of peers.entries()) {
                p.ontrack=e=>{
                    const audio=document.createElement('audio');
                    audio.autoplay=true;
                    audio.srcObject=e.streams[0];
                    document.body.appendChild(audio);
                };
                const tone=ctx.createOscillator();
                tone.frequency.value=440+110*i;
                const stream=ctx.createMediaStreamDestination();
                tone.connect(stream);
                tone.start();
                p.addTrack(stream.stream.getAudioTracks()[0],stream.stream);
            }
            const describe=async (src,dst,desc)=>{
                await src.setLocalDescription(desc);
                if(src.iceGatheringState!=='complete')await new Promise((resolve,reject)=>{
                    const timer=setTimeout(()=>reject(new Error('Local ICE timeout')),6000);
                    src.onicegatheringstatechange=()=>{if(src.iceGatheringState==='complete'){clearTimeout(timer);resolve()}};
                });
                await dst.setRemoteDescription(src.localDescription);
            };
            await describe(a,b,await a.createOffer());
            await describe(b,a,await b.createAnswer());
            window.readAudio=async()=>Promise.all(peers.map(async p=>{
                const stats=Array.from((await p.getStats()).values()).find(s=>s.type==='inbound-rtp' && s.kind==='audio');
                return p.connectionState==='connected' && stats?.totalAudioEnergy>0 ? stats.packetsReceived : 0;
            }));
            window.finishAudio=()=>{peers.forEach(p=>p.close());return ctx.close()};
        });
        async function samples(old){
            for(let i=0;i<50;i++){
                const next=await lab.evaluate(()=>window.readAudio());
                if(next.length===2 && next.every((n,k)=>n>old[k]+10))return next;
                await page.waitForTimeout(150);
            }
            throw new Error('Missing bidirectional audio');
        }
        const before=await samples([0,0]);
        await page.locator('header.nx-app-header a[href="/dashboard"]').click();
        await centers.waitFor();
        const after=await samples(before);
        console.log('PASS WebRTC packets across navigation',before,after);
        await lab.evaluate(()=>window.finishAudio());
        assert.equal(await frame.locator('#route-name').inputValue(),'Egypt mobile');
    }
    await page.setViewportSize({width:390,height:840});
    await page.waitForFunction(()=>document.querySelectorAll('[data-window-bar] button').length===2);
    assert.equal(await page.locator('[data-window]:visible').count(),1);
    page.once('dialog',d=>d.dismiss());
    await buttons.last().click();
    assert.equal(await page.locator('[data-window]').count(),2);
    page.once('dialog',d=>d.accept());
    await buttons.last().click();
    await panel.waitFor({state:'detached'});
    console.log('PASS',locale,theme);
    await page.close();
}
await browser.close();
