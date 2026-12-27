import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { openPanel } from '@/layouts/Workspace';
import AppLayout from '@/layouts/AppLayout';
import { ProductIcon } from '@/components/icons/ProductIcon';

type Line = { id:string; number:string };
type Gateway = { id:string; review:string; name:string; provider:string; private_capable:boolean; enabled:boolean; register:boolean; caller_id_number?:string;
    failure?:string; changed:boolean; routes:{id:string; name:string; enabled:boolean}[];
    policy:{mode?:string; routes?:string[]; lines?:string[]} };
type Props = { organizationId:string;checks:Record<string,boolean>;limits?:Limits|null; organization:string; admission:boolean; gateways:Gateway[]; lines:Line[] };
type Limits = {allowed_prefixes:string[];denied_prefixes:string[];maximum_seconds:number;concurrent_limit?:number;reserve_spending:boolean};
function Admission({checks,limits,organizationId,ar}:{checks:Record<string,boolean>;limits?:Limits|null;organizationId:string;ar:boolean}) {
    const t=(a:string,b:string)=>ar?a:b;
    const [pending,setPending]=useState(false);
    const [error,setError]=useState('');
    const [confirm,setConfirm]=useState(false);
    const [allow,setAllow]=useState('');
    const [deny,setDeny]=useState('');
    const [seconds,setSeconds]=useState('');
    const [slots,setSlots]=useState('');
    const [reserve,setReserve]=useState(true);
    const labels:Record<string,string>={
        endpoint:t('عنوان القبول · راجع عنوان HTTPS الموثوق','Admission URL · verify the trusted HTTPS origin'),
        credential:t('اعتماد القبول · راجع تهيئة التوقيع المحلي','Admission credential · check protected native configuration'),
        cdr:t('اعتماد سجل المكالمات · راجع تهيئة CDR','CDR credential · check CDR provisioning'),
        callback:t('وصول FreeSWITCH · راجع DNS وشهادة TLS ومسار الاستدعاء','Switch callback · check DNS, TLS trust and callback routing'),
    };
    const ready=Object.keys(checks).length===7&&Object.values(checks).every(Boolean);
    const split=(s:string)=>s.trim()?s.trim().split(/[،,\s]+/):[];
    async function activate(){
        setPending(true);setError('');
        try{
            const {data}=await axios.post('/pbx/sip-center/admission',{organization:organizationId,confirmed:confirm,enabled:true,
                allowed_prefixes:split(allow),denied_prefixes:split(deny),maximum_seconds:Number(seconds),
                concurrent_limit:slots?Number(slots):null,reserve_spending:reserve});
            if(data.saved!==true)throw new Error();
            router.reload({only:['admission','checks','limits','gateways']});
        }catch(e){
            const status=axios.isAxiosError(e)?e.response?.status:0;
            setError(status===409?t('تغيرت المؤسسة أو السياسة. أعد التحميل.','Organization or policy changed. Reload.'):
                status===422?t('راجع البادئات الرقمية والحدود.','Check numeric prefixes and limits.'):
                status===403?t('لا تملك صلاحية التفعيل','Activation not permitted'):t('تعذر التفعيل. أعد الفحص وراجع خدمة الاتصال.','Activation failed. Recheck switch readiness.'));
        }finally{setPending(false)}
    }
    return <section data-admission className="nx-card p-5 space-y-4">
        <div className="flex flex-wrap justify-between gap-2"><h2 className="font-bold">{t('قبول المكالمات الصادرة','Outbound admission')} · {limits?t('مفعّل','Enabled'):t('غير مفعّل','Inactive')}</h2>
          <button className="nx-btn-secondary" onClick={()=>router.reload()}>{t('إعادة الفحص','Recheck')}</button></div>
        <ul className="grid gap-2 md:grid-cols-2 text-sm">{Object.entries(checks).map(([key,ok])=>
            <li key={key}>{ok?'✓ ':'✗ '}{ok?(labels[key]?.split(' · ')[0]??key):(labels[key]??key+t(' · راجع اتصال ESL وتحميل الوحدة',' · check ESL and load this module'))}</li>)}</ul>
        {limits?<div className="text-sm space-y-2">
            <p>{t('المدة بالثواني','Maximum seconds')} {limits.maximum_seconds} · {t('التزامن','Concurrent')} {limits.concurrent_limit??'—'} · {t('حجز الرصيد','Reserve funds')} {limits.reserve_spending?'✓':'—'}</p>
            <p>{t('مسموح','Allow')} {limits.allowed_prefixes?.join(', ')||'—'} · {t('محظور','Deny')} {limits.denied_prefixes?.join(', ')||'—'}</p>
        </div>:<form className="space-y-3" onSubmit={e=>{e.preventDefault();void activate()}}>
            <p>{t('تشمل السياسة كل المسارات الصادرة للمؤسسة. البادئات الفارغة لا تضيف قيودًا. راجع الأرقام الضرورية والطوارئ قبل التأكيد.','Applies to all outbound routes in this organization. Empty prefix lists add no restriction. Review essential and emergency destinations first.')}</p>
            <div className="grid gap-3 sm:grid-cols-2">
                <label>{t('بادئات مسموحة','Allowed prefixes')}<input className="nx-input w-full" dir="ltr" value={allow} onChange={e=>setAllow(e.target.value)}/></label>
                <label>{t('بادئات محظورة','Denied prefixes')}<input className="nx-input w-full" dir="ltr" value={deny} onChange={e=>setDeny(e.target.value)}/></label>
                <label>{t('أقصى مدة بالثواني','Maximum seconds')}<input name="seconds" className="nx-input w-full" type="number" min={1} max={86400} required value={seconds} onChange={e=>setSeconds(e.target.value)}/></label>
                <label>{t('الحد المتزامن الاختياري','Optional concurrency limit')}<input className="nx-input w-full" type="number" min={1} max={1000} value={slots} onChange={e=>setSlots(e.target.value)}/></label>
            </div>
            <label className="block"><input type="checkbox" checked={reserve} onChange={e=>setReserve(e.target.checked)}/> {t('حجز الرصيد يتطلب حسابًا ممولًا وتعرفة لكل خط','Reserve spending requires a funded account and rate for every line')}</label>
            <label className="block"><input name="confirm" type="checkbox" checked={confirm} onChange={e=>setConfirm(e.target.checked)}/> {t('راجعت حدود المؤسسة والفوترة','I reviewed organization limits and billing')}</label>
            <button type="submit" className="nx-btn-primary" disabled={!ready||pending||!confirm||!seconds}>{t('تفعيل سياسة القبول','Enable admission')}</button>
            {error&&<p role="alert">{error}</p>}
        </form>}
    </section>
}
function GatewayCard({g,lines,ar,admission}:{g:Gateway;lines:Line[];ar:boolean;admission:boolean}) {
    const t = (a:string,b:string) => ar?a:b;
    const [mode,setMode] = useState(g.policy.mode ?? 'legacy');
    const [allowed,setAllowed] = useState(g.policy.lines ?? []);
    const [routes,setRoutes] = useState(g.policy.routes ?? []);
    const [health,setHealth] = useState('');
    const [pending,setPending] = useState(false);
    const [confirmed,setConfirmed] = useState(false);
    const path = '/pbx/trunks/'+g.id;
    async function run(action:string) {
        if (action!=='health' && !window.confirm(t('تأكيد تغيير إعدادات البوابة؟','Confirm gateway change?'))) return;
        setPending(true);
        try {
            if(action==='health') {
                const {data}=await axios.get(path+'/health');
                setHealth([data.status,data.reachability].filter(Boolean).join(' · '));
            } else {
                if(action==='policy') {
                    const {data}=await axios.patch('/pbx/sip-center/'+g.id+'/policy',
                    {mode,review:g.review,number:g.caller_id_number,confirmed,lines:mode==='telnyx'?allowed:[],routes:mode==='telnyx'?routes:[]},
                    {headers:{Accept:'application/json'}});
                    if(data.saved!==true) throw new Error();
                } else await axios.post(path+'/'+action);
                setConfirmed(false);
                setHealth(t('تم الحفظ','Saved'));
                router.reload({only:['gateways','admission','checks','limits','lines']});
            }
        } catch (error) {
            setConfirmed(false);
            const status=axios.isAxiosError(error)?error.response?.status:0;
            setHealth(status===409?t('تغيّرت البوابة أو سياسة القبول. أعد الفحص قبل التأكيد.','Gateway or admission changed. Recheck before confirming.'):
                status===503?t('راجع متطلبات القبول وأعد الفحص.','Review admission requirements and recheck.'):
                t('تعذر تنفيذ الطلب. راجع الصلاحيات والإعدادات.','Request failed. Check access and configuration.'));
        }
        finally { setPending(false); }
    }
    const toggle=(ids:string[],id:string)=>ids.includes(id)?ids.filter(v=>v!==id):[...ids,id];
    return <article className="nx-card p-5 space-y-4 min-w-0">
        <div className="flex items-start justify-between gap-3 flex-wrap">
            <div><Link className="font-bold text-lg break-all" href={path}>{g.name}</Link><p className="text-sm text-nx-secondary">{g.provider} · <bdi>{g.caller_id_number||'—'}</bdi></p></div>
            <span className="nx-badge">{g.enabled?t('مفعّلة','Enabled'):t('معطلة','Disabled')}</span>
        </div>
        <p>{t('المسارات','Routes')} · {g.routes.map(r=>r.name).join(' / ')||'—'}</p>
        <p>{t('امتدادات الإخفاء','Privacy extensions')} · {lines.filter(l=>g.policy.lines?.includes(l.id)).map(l=>l.number).join(', ')||'—'}</p>
        <p>{t('التسجيل والاتصال','Registration & reachability')} · <span role="status">{health||t('لم يُفحص','Not checked')}</span></p>
        {g.failure && <p>{t('آخر فشل','Last failure')} · {g.failure}</p>}
        <div className="flex gap-2 flex-wrap">
            <button className="nx-btn-secondary" disabled={pending} onClick={()=>run('health')}>{t('اختبار','Test')}</button>
            <Link className="nx-btn-secondary" href={path+'/edit'}>{t('تعديل','Edit')}</Link>
            <button className="nx-btn-ghost" disabled={pending} onClick={()=>run(g.enabled?'deactivate':'activate')}>{g.enabled?t('تعطيل','Disable'):t('تفعيل','Enable')}</button>
        </div>
        <details className="border-t border-nx pt-3">
            <summary className="cursor-pointer font-semibold">{t('هوية المتصل والخصوصية','Caller ID & privacy')} · {g.changed?t('تعارض','Conflict'):g.policy.mode==='telnyx'&&admission?'Telnyx CLIR':g.policy.mode==='public'&&admission?t('رقم البوابة المعتمد','Verified gateway number'):t('غير مفعّلة','Off')}</summary>
            <div className="space-y-3 pt-3">
                <select className="nx-input w-full" aria-label="Caller ID" value={mode} onChange={e=>{setMode(e.target.value);setConfirmed(false)}}>
                    <option value="legacy">{t('السلوك الحالي دون إخفاء','Existing routing, no CLIR')}</option>
                    <option value="public">{t('رقم البوابة المعتمد','Verified gateway number')}</option>
                    <option disabled={!g.private_capable} value="telnyx">{t('إخفاء اختياري · محمول مصر فقط','Optional CLIR · Egypt mobile only')}</option>
                </select>
                {!admission && <p>{t('راجع حالة القبول والمتطلبات أعلاه.','Check admission readiness above.')}</p>}
                {mode==='telnyx' && <>
                    <fieldset><legend>{t('مسارات الإخفاء','CLIR routes')}</legend>{g.routes.map(r=><label key={r.id} className="block"><input type="checkbox" checked={routes.includes(r.id)} onChange={()=>{setRoutes(toggle(routes,r.id));setConfirmed(false)}}/> {r.name}</label>)}</fieldset>
                    <fieldset><legend>{t('الخطوط المصرّح لها','Authorized lines')}</legend>{lines.map(l=><label key={l.id} className="me-3"><input type="checkbox" checked={allowed.includes(l.id)} onChange={()=>{setAllowed(toggle(allowed,l.id));setConfirmed(false)}}/> {l.number}</label>)}</fieldset>
                </>}
                <label className="block"><input type="checkbox" checked={confirmed} onChange={e=>setConfirmed(e.target.checked)}/> {t('أقر بصلاحية استخدام الرقم لدى المزود ومراجعة سياسة الإخفاء وعدم تعارض التجاوزات.','I verified number authorization, provider privacy support and absence of conflicting overrides.')}</label>
                <button className="nx-btn-primary" disabled={!confirmed||pending||(mode==='telnyx'&&!g.private_capable)||(mode!=='legacy'&&(!admission||!/^\+[1-9]\d{6,14}$/.test(g.caller_id_number??'')))||(mode==='telnyx'&&(!allowed.length||!routes.length))} onClick={()=>run('policy')}>{t('حفظ السياسة','Save policy')}</button>
            </div>
        </details>
    </article>
}
export default function SipCenter({organization,admission,gateways,lines,checks,limits,organizationId}:Props) {
    const ar=usePage().props.locale==='ar';
    const tools=[['trunks','البوابات والجذوع','Gateways & trunks'],['sip-profiles','ملفات SIP','SIP profiles'],['extensions','الامتدادات والتسجيل','Extensions & registration'],['inbound-routes','المسارات الواردة','Inbound routes'],['outbound-routes','المسارات الصادرة','Outbound routes'],['number-translations','تحويل الأرقام','Number translation']];
    const title=ar?'مركز إدارة SIP':'SIP CENTER';
    return <AppLayout title={title}><div className="space-y-6 p-5 md:p-8">
        <div className="flex items-center justify-between flex-wrap gap-4">
            <div><h1 className="text-2xl font-bold">{title}</h1><p className="text-nx-secondary">{organization} · {gateways.length} {ar?'بوابات':'gateways'}</p></div>
            <Link href="/pbx/trunks/create" className="nx-btn-primary">+ {ar?'إضافة بوابة':'Add gateway'}</Link>
        </div>
        {window.top===window && <div className="flex flex-wrap gap-3">
            <button className="nx-btn-secondary" data-sip-panel onClick={()=>openPanel('/pbx/sip-center',title)}>{ar?'فتح المركز في نافذة':'Open center in workspace'}</button>
            <button className="nx-btn-secondary" data-route-panel onClick={()=>openPanel('/pbx/outbound-routes/create',ar?'مسار صادر جديد':'New outbound route')}>{ar?'مسار صادر في نافذة جديدة':'New outbound route in workspace'}</button>
        </div>}
        <nav className="grid grid-cols-2 lg:grid-cols-3 gap-3">{tools.map(([path,a,b])=><Link className="nx-card flex gap-3 items-center p-4 hover:underline" href={'/pbx/'+path} key={path}><ProductIcon name={path==='trunks'?'gateway':'routing'} size={24}/>{ar?a:b}</Link>)}</nav>
        <Admission key={organizationId} {...{organizationId,checks:checks??{},limits,ar}}/>
        <h2 className="text-lg font-semibold">{ar?'تشخيص البوابات وسياسة الاتصال':'Gateway diagnostics and calling policy'}</h2>
        <div className="grid xl:grid-cols-2 gap-4">{gateways.map(g=><GatewayCard key={g.id+g.review} g={g} lines={lines} ar={ar} admission={admission}/>)}</div>
    </div></AppLayout>
}
