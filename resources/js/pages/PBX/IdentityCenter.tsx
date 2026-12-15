import {useState, type FormEvent} from 'react';
import {Link, router, usePage} from '@inertiajs/react';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout';
import {ProductIcon} from '@/components/icons/ProductIcon';

type Item={imported?:boolean;id:string;label:string;number:string;kind:string;state:string;expires:number;lines:string[];gateways:string[];routes:string[];private:boolean};
type Site={id:string;name:string;provider?:string;preset_key?:string;enabled:boolean;trunk_id?:string};
type Rule={id:string;conditions:Record<string,string>;priority:number;identity:string;enabled:boolean};
type Log={revision:number;actor:string;action:string;created_at:string};
type Decision={call_id:string;identity:string;requested:string;gateway:string;rule?:string;correlation:string;privacy:boolean;actual?:string;ended_at?:string};
type Page<T>={data:T[];current_page:number;next_page_url?:string};
interface Props {groups:Site[];linePrivacy:Record<string,string>;organization:string;name:string;revision:number;pool:Item[];lines:{id:string;number:string}[];gateways:Site[];
    paths:Site[];rules:Rule[];owner:boolean;privacy:string;required:boolean;audit:Page<Log>;decisions:Page<Decision>}
const url='/pbx/v1/identities';
const names=['Overview','Caller ID pool','Verification','Rules','Assignments','Organization','Gateways','Privacy','Providers','Diagnostics','Audit','Settings'];
const arabic=['نظرة عامة','أرقام الاتصال','التحقق','القواعد','تعيين الامتدادات','المؤسسة','البوابات','الخصوصية','المزودون','التشخيص','التدقيق','الإعدادات'];
const words:Record<string,string>={agent:'وكيل متاح',queue:'عضوية طابور نشطة',ring:'مجموعة رنين',countryGroup:'مجموعة دول',revoked:'ملغى نهائيًا',revoke:'إلغاء اعتماد الرقم نهائيًا',company:'الشركة',extension:'الامتداد',alternate:'إضافي',default:'افتراضي',route:'المسار',optional:'اختيارية',required:'إلزامية',disabled:'معطّل',active:'نشط',pending:'قيد التحقق',verified:'موثّق',suspended:'موقوف',rejected:'رفض المزود',expired:'منتهي',verify:'تحقق',rule:'قاعدة',restore:'استعادة',policy:'سياسة',add:'إضافة',toggle:'تبديل'};
export default function IdentityCenter(p:Props){
    const ar=usePage().props.locale==='ar';
    const t=(a:string,b:string)=>ar?a:b;
    const word=(key:string)=>ar?(words[key]??key):key;
    const title=t('مركز إدارة هوية المتصل','NEXVARY Caller Identity Center');
    const [tab,tabTo]=useState(0);
    const [search,find]=useState('');
    const [busy,wait]=useState(false);
    const [message,notify]=useState('');
    const [draft,stage]=useState<Record<string,unknown>|null>(null);
    const item=(id:string)=>p.pool.find(x=>x.id===id)?.label??word(id);
    const gate=(id:string)=>p.gateways.find(x=>x.id===id)?.name??id;
    const rows=p.pool.filter(x=>[x.label,x.number,word(x.state)].join(' ').toLowerCase().includes(search.trim().toLowerCase()));
    const card='nx-card p-4 space-y-3 min-w-0 break-words';
    const primary='nx-btn-primary';
    const secondary='nx-btn-secondary';
    const empty=<p className="text-nx-secondary">{t('لا توجد نتائج','No results')}</p>;
    function open(data:Record<string,unknown>){
        notify('');stage({...data,organization:p.organization,revision:p.revision,operation:crypto.randomUUID()});
    }
    async function submit(e:FormEvent<HTMLFormElement>,mode:string){
        e.preventDefault();
        const form=e.currentTarget;
        const data=new FormData(form);
        const fields=Object.fromEntries(data);
        if(mode==='add'){
            open({...fields,action:mode,private:data.has('private'),groups:data.getAll('groups'),lines:data.getAll('lines'),routes:data.getAll('routes'),gateways:data.getAll('gateways')});return;
        }
        if(mode==='rule'){open({action:mode,id:fields.id,priority:fields.priority,conditions:{[String(fields.scope)]:fields.value}});return}
        if(mode==='policy'){open({action:mode,privacy:fields.privacy,line_privacy:{...Object.fromEntries(Object.entries(p.linePrivacy??{}).filter(([,mode])=>mode==='disabled')),...Object.fromEntries(data.getAll('privateLines').map(id=>[String(id),'required']))},required:data.has('required')});return}
        if(mode==='verify'){open({...fields,action:mode});return}
        wait(true);notify('');
        try{
            if(mode==='simulate'){
                const {data:result}=await axios.post(url+'/simulate',{...fields,private:data.has('private')});
                notify(t('محاكاة فقط','Simulation only')+' · '+item(result.id)+' · '+(result.rule??'—'));return;
            }
            await axios.post(url,{...draft,...fields,confirmed:true});
            stage(null);form.reset();
            router.reload({onSuccess:()=>notify(t('حُفظ التغيير','Change saved'))});
        }catch(error){
            const status=axios.isAxiosError(error)?error.response?.status:0;
            notify(status===409?t('تعارض أو رمز مستخدم. أعد التحميل وراجع الاختيار.','Conflict or used code. Reload and review.'):
                status===403?t('رُفض التفويض أو التحقق.','Authorization or verification denied.'):
                t('تعذرت العملية. راجع البيانات وحالة البوابة.','Operation failed. Review inputs and gateway status.'));
        }finally{wait(false)}
    }
    const choose=(key:string,label:string,list:[string,string][],multi=false)=><label className="block">{label}
        <select className="nx-input w-full" name={key} multiple={multi} required>{list.map(([id,name])=><option key={id} value={id}>{name}</option>)}</select></label>;
    const lineOptions=p.lines.map<[string,string]>(x=>[x.id,x.number]);
    const pathOptions=p.paths.map<[string,string]>(x=>[x.id,x.name+' · '+gate(x.trunk_id??'')]);
    const identityOptions=p.pool.map<[string,string]>(x=>[x.id,x.label+' '+x.number]);
    const until=<label className="block">{t('انتهاء التفويض','Authorization expiry')}<input className="nx-input w-full" required type="date" name="until"/></label>;
    const change=(action:string,id:string,label=word(action))=><button key={action} className={secondary} onClick={()=>open({action,id})}>{label}</button>;
    const policy=<form className={card} onSubmit={e=>submit(e,'policy')}>
        <label>{t('خصوصية الأرقام المختارة','Selected number privacy')}<select className="nx-input w-full" name="privacy" defaultValue={p.privacy}>{['disabled','optional','required'].map(x=><option key={x} value={x}>{word(x)}</option>)}</select></label>
        <label className="block"><input type="checkbox" name="required" defaultChecked={p.required}/> {t('اشترط اختيار هوية على البوابات ذات سياسة الهوية. قد يمنع ذلك الهواتف القديمة.','Require a selection on gateways with identity policy. Older phones may be blocked.')}</label>
        <label className="block">{t('خطوط تتطلب الخصوصية في الوضع الاختياري','Require privacy on these lines in optional mode')}
            <select className="nx-input w-full" name="privateLines" multiple defaultValue={Object.keys(p.linePrivacy??{}).filter(key=>p.linePrivacy[key]==='required')}>
                {p.lines.map(x=><option key={x.id} value={x.id}>{x.number}</option>)}</select></label>
        <p>{t('يبقى إخفاء الرقم مقيدًا بالوجهات والخطوط المعتمدة. العرض الفعلي يحدده المزود.','Privacy remains subject to line and destination restrictions. Recipient display depends on the carrier.')}</p>
        <button className={primary}>{t('مراجعة السياسة','Review policy')}</button></form>;
    const pager=(page:Page<unknown>)=><div className="flex gap-3">{page.current_page>1&&<Link preserveState href={url+'?page='+(page.current_page-1)}>{t('السابق','Previous')}</Link>}
        {page.next_page_url&&<Link preserveState href={url+'?page='+(page.current_page+1)}>{t('التالي','Next')}</Link>}</div>;
    return <AppLayout title={title}><main dir={ar?'rtl':'ltr'} className="p-4 md:p-8 space-y-4" data-cid>
        <div className="flex gap-3 items-center"><ProductIcon name="gateway" size={36}/><div><h1 className="text-2xl font-bold">{title}</h1><p>{p.name} · {t('المراجعة','Revision')} {p.revision}</p></div></div>
        <nav className="flex flex-wrap gap-2">{(ar?arabic:names).map((label,i)=><button className={tab===i?primary:secondary} key={i} data-cid-tab={i} aria-pressed={tab===i} onClick={()=>{tabTo(i);notify('')}}>{label}</button>)}</nav>
        <h2 className="text-lg font-semibold">{(ar?arabic:names)[tab]}</h2>
        {!draft&&<p role="status">{busy?t('جارٍ التحميل','Loading'):message}</p>}
        {tab===0&&<div className="grid gap-3 sm:grid-cols-3">{[[t('نشطة','Active'),p.pool.filter(x=>x.state==='active').length],[t('قيد التحقق','Pending'),p.pool.filter(x=>x.state==='pending').length],[t('القواعد','Rules'),p.rules.length]].map(([k,v])=><div key={k} className={card}><p>{k}</p><b className="text-3xl">{v}</b></div>)}</div>}
        {[0,1,2,4].includes(tab)&&<><input type="search" className="nx-input w-full" aria-label={t('بحث','Search')} placeholder={t('الاسم أو الرقم أو الحالة','Name, number or status')} value={search} onChange={e=>find(e.target.value)}/>
        <div className="grid gap-3 lg:grid-cols-2">{rows.length===0&&empty}{rows.map(x=><article className={card} key={x.id}>
            <div className="flex flex-wrap gap-3"><strong>{x.label}</strong><bdi>{x.number}</bdi><span>{word(x.state)}</span></div>
            <p>{word(x.kind)} · {new Date(x.expires*1000).toLocaleDateString(ar?'ar-EG':'en')} · {x.gateways.map(gate).join(', ')}</p>
            <p>{t('الخطوط','Lines')} · {x.lines.map(id=>p.lines.find(l=>l.id===id)?.number??'—').join(', ')}</p>
            <p>{t('المسارات','Routes')} · {x.routes.map(id=>p.paths.find(r=>r.id===id)?.name??'—').join(', ')}</p>
            <div className="flex gap-2 flex-wrap">{['verified','disabled'].includes(x.state)&&change('active',x.id,t('تفعيل','Activate'))}
                {x.state==='active'&&change('disabled',x.id,t('تعطيل','Disable'))}{change('suspended',x.id,t('إيقاف','Suspend'))}{x.state!=='revoked'&&change('revoke',x.id,t('إلغاء اعتماد الرقم للمؤسسة نهائيًا','Permanently revoke number across organization'))}{change('rejected',x.id,t('رفض المزود','Provider rejected'))}</div>
            {tab===2&&x.state!=='revoked'&&(p.owner||x.imported)&&x.state!=='active'&&<form onSubmit={e=>submit(e,'verify')} className="space-y-2"><input type="hidden" name="id" value={x.id}/>
                <label>{t('مرجع إثبات المزود لكل البوابات، دون أسرار','Carrier evidence reference for all gateways, no secrets')}<input name="reference" className="nx-input w-full" required minLength={6}/></label>{until}
                <button className={primary}>{t('تحققت مستقلاً من التفويض','I independently verified authorization')}</button></form>}
        </article>)}</div></>}
        {tab===1&&<form className={card} onSubmit={e=>submit(e,'add')}>
            <p>{t('التسجيل يضيف رقمًا معلقًا. يتطلب الإدخال اليدوي مراجعة المالك، والاستيراد مراجعة مسؤول آخر.','Manual entries need owner review. Owner imports need independent administrator review.')}</p>
            {p.owner&&<label>{t('استيراد من حساب Telnyx · معرف السجل النشط','Telnyx import · Active inventory ID')}<input required name="inventory" inputMode="numeric" className="nx-input w-full"/></label>}
            <label>{t('الاسم','Label')}<input required maxLength={60} name="label" className="nx-input w-full"/></label>
            <label>E.164<input type="tel" required dir="ltr" name="number" className="nx-input w-full"/></label>
            {choose('kind',t('النوع','Type'),['company','default','extension','alternate'].map(k=>[k,word(k)]))}
            {choose('gateways',t('البوابات','Gateways'),p.gateways.filter(x=>(x.preset_key||x.provider)?.toLowerCase()==='telnyx').map(g=>[g.id,g.name]),true)}
            <label className="block">{t('مجموعات إضافية','Additional groups')}<select className="nx-input w-full" name="groups" multiple>{p.groups?.map(g=><option key={g.id} value={g.id}>{g.name}</option>)}</select></label>
            {choose('routes',t('المسارات','Routes'),pathOptions,true)}{choose('lines',t('الخطوط','Lines'),lineOptions,true)}{until}
            <label><input name="private" type="checkbox"/> {t('السماح بطلب الخصوصية','Allow privacy requests')}</label>
            <button className={primary}>{t('تسجيل','Register')}</button></form>}
        {tab===3&&<div className="grid gap-3 lg:grid-cols-2">
            <form className={card} onSubmit={e=>submit(e,'rule')}>{choose('id',t('الهوية','Identity'),identityOptions)}
                {choose('scope',t('شرط','Condition'),['prefix','extension','route','gateway','user','group','tenant','department','agent','queue','ring','countryGroup','country'].map(x=>[x,word(x)]))}
                <label>{t('البادئة أو المعرف','Prefix or ID')}<input required name="value" className="nx-input w-full"/></label>
                <label>{t('الأولوية، الأصغر أولًا','Priority, lowest first')}<input required name="priority" type="number" min="1" max="9999" className="nx-input w-full"/></label>
                <button className={primary}>{t('إضافة قاعدة','Add rule')}</button></form>
            <form className={card} onSubmit={e=>submit(e,'simulate')}>{choose('line',t('الامتداد','Extension'),lineOptions)}{choose('route',t('المسار','Route'),pathOptions)}
                <input name="identity" type="hidden" value="route"/><label>E.164<input required name="destination" className="nx-input w-full"/></label>
                <label><input type="checkbox" name="private"/> {t('خاص','Private')}</label><button className={primary} disabled={busy}>{t('محاكاة دون اتصال','Simulate without calling')}</button></form>
            {p.rules.map(r=><div className={card} key={r.id}>{r.priority} · {item(r.identity)} · {JSON.stringify(r.conditions)} {change('toggle',r.id,r.enabled?t('تعطيل','Disable'):t('تفعيل','Enable'))}</div>)}</div>}
        {[5,7].includes(tab)&&policy}
        {tab===6&&<section className={card}>{p.gateways.map(g=><p key={g.id}>{g.name} · {g.preset_key||g.provider} · {g.enabled?t('مفعّل','Enabled'):word('disabled')}</p>)}<Link className={secondary} href="/pbx/sip-center">{t('إدارة سياسات البوابة','Manage gateway policies')}</Link></section>}
        {tab===8&&<section className={card}><p>Telnyx · {t('مقيّد، اختبار ميداني مطلوب','Restricted, field verification required')}</p><p>Twilio · VoIP.ms · Vonage · Bandwidth · DIDWW · Flowroute · Wavix · QuestBlue · Sinch · Generic SIP</p><p>{t('الاختيار الديناميكي غير مؤهل لهؤلاء المزودين.','Dynamic selection is not qualified for these providers.')}</p></section>}
        {tab===9&&<section className="space-y-3">{!p.decisions.data.length&&empty}{p.decisions.data.map(d=><article className={card} key={d.call_id}>
            <b>{t('المطلوب ← المصرح به','Requested → authorized')} · {item(d.requested)} → {item(d.identity)}</b><p>{gate(d.gateway)} · {word(d.privacy?'required':'disabled')} · {t('قُبلت','Admitted')}</p>
            <p>UUID · {d.call_id} · ID · {d.correlation}</p><p>{t('القاعدة','Rule')} · {d.rule??'—'} · CDR · {d.ended_at?gate(d.actual??''):t('معلق','Pending')}</p>
            <p>{t('لا يتوفر تتبع موثوق لإثبات هوية الإرسال أو نتيجة المزود أو شاشة المستقبل.','No trusted trace of transmitted identity, provider outcome or recipient display.')}</p></article>)}{pager(p.decisions)}</section>}
        {tab===10&&<section className={card}>{!p.audit.data.length&&empty}{p.audit.data.map(a=><p key={a.revision}>{a.revision} · {word(a.action)} · {a.created_at} · {a.actor}
            <button className={secondary} onClick={()=>open({action:'restore',version:a.revision})}>{t('استعادة القواعد فقط','Restore rules only')}</button></p>)}{pager(p.audit)}</section>}
        {tab===11&&<section className={card}><p>{t('يلزم تحقق متعدد العوامل لكل تغيير. صلاحية المراجعة 45 ثانية.','Changes require MFA. Reviews expire after 45 seconds.')}</p><Link href="/settings/mfa/enroll">{t('إعداد المصادقة','Set up MFA')}</Link></section>}
        {draft&&<dialog open aria-modal="true" className="nx-card fixed inset-0 z-50 m-auto max-w-md p-6 shadow-xl"><form className="space-y-4" onSubmit={e=>submit(e,'confirm')}>
            <h2>{t('تأكيد التغيير','Confirm change')} · {word(String(draft.action))} · {p.name}</h2>
            {draft.action==='revoke'&&<p role="alert">{t('سيُحظر الرقم على مستوى المؤسسة وتتوقف المسارات دون هوية معتمدة. للتعليق المؤقت استخدم إيقاف.','Blocks this number across the organization and stops paths without an attested identity. Use Suspend for temporary withdrawal.')}</p>}
            <bdi>{String(draft.number??item(String(draft.id??'')))}</bdi>
            <label className="block">{t('كلمة المرور الحالية','Current password')}<input className="nx-input w-full" autoComplete="current-password" type="password" name="current_password" required/></label>
            <label className="block">{t('رمز المصادقة','Authenticator code')}<input className="nx-input w-full" autoComplete="one-time-code" name="code" inputMode="numeric" required maxLength={6}/></label>
            <p role="alert">{message}</p><button className={primary} disabled={busy}>{t('تأكيد','Confirm')}</button> <button type="button" className={secondary} disabled={busy} onClick={()=>stage(null)}>{t('إلغاء','Cancel')}</button>
        </form></dialog>}
    </main></AppLayout>
}
