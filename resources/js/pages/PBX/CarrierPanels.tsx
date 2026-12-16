import axios from 'axios';
import {useState} from 'react';
import {ceiling,exportText,report,type Evidence} from './carrierEvidence';

type Translate=(a:string,b:string)=>string;
export function SupportReport({d,t}:{d:Evidence;t:Translate}){
    function save(format:'csv'|'json'){
        const file=new Blob([exportText(d,format)],{type:format==='csv'?'text/csv;charset=UTF-8':'application/json'});
        const a=document.createElement('a');
        a.href=URL.createObjectURL(file);
        a.download='support-review.'+format;
        a.click();
        setTimeout(()=>URL.revokeObjectURL(a.href),10000);
    }
    return <section>
        <h3>{t('مسودة إنجليزية للمراجعة فقط · لا إرسال تلقائي','English draft for review only · no automatic submission')}</h3>
        <dl className="my-3 grid gap-1 text-sm sm:grid-cols-2" dir="ltr">{Object.entries(report(d)).map(([key,value])=>
            <div key={key}><dt className="font-bold">{key}</dt><dd>{value}</dd></div>)}</dl>
        <div className="flex gap-2">{(['json','csv'] as const).map(f=><button className="nx-btn-secondary" key={f} onClick={()=>save(f)}>{f.toUpperCase()}</button>)}</div>
    </section>;
}

export function Diagnostics({d,t}:{d:Evidence;t:Translate}){
    const wire=report(d).headers!=='NOT_OBSERVED';
    const rows=[
        [t('طلب التطبيق','App intent'),t('راجع إيصال التطبيق','Check device receipt'),'Android'],
        [t('قرار السياسة','Policy decision'),t('راجع وقت القبول','Review admission time'),'PBX'],
        [t('صلاحية الامتداد','Line permission'),t('قارن مراجعة السياسة','Compare policy revision'),'PBX'],
        [t('تطابق البوابة','Gateway agreement'),t('قارن بوابة CDR بالقرار','Compare CDR trunk to decision'),'PBX'],
        [t('ترويسة الخصوصية','Privacy header'),t('راجع أثر الطرف الصادر','Inspect B-leg capture'),'FreeSWITCH'],
        [t('تجاوز هوية المنشأ','ANI override'),t('راجع إعداد الاتصال','Review connection settings'),'Carrier'],
        [t('قيود الوجهة','Destination limits'),t('اطلب سياسة الوجهة','Request destination policy'),'Carrier'],
        [t('رفض الخصوصية','Privacy rejection'),t('اطلب إفادة صريحة','Request explicit disposition'),'Carrier'],
        [t('تغيير وسيط','Transit rewrite'),t('قارن أثري الدخول والخروج','Compare ingress and egress'),'Transit'],
        [t('عرض شبكة الاستقبال','Terminating presentation'),t('وثّق الشاشة والشبكة بموافقة','Confirm network and display with consent'),'Recipient'],
        [t('تحديد المسؤول','Attribution'),t('اربط الأدلة قبل الاستنتاج','Correlate independent traces'),'NOC']
    ];
    const known=[d.privacy?'REQUEST_AT_ADMISSION':'NORMAL','ADMITTED','ADMITTED',
        d.actual ? (d.actual===d.gateway?'MATCH':'CONFLICT') : null,wire?'SIPp LAB':null];
    return <section>
        <h3 className="font-bold">{t('تشخيص هوية المتصل','Caller Identity Diagnostics')} · <bdi>{report(d).display}</bdi></h3>
        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">{rows.map(([title,next,owner],i)=>
            <div key={title} className="border-b py-2"><strong>{title}</strong>
                <p><bdi>{known[i]??'NOT_OBSERVED'}</bdi> · {known[i]?t('دليل محلي فقط','Local evidence only'):t('أدلة غير كافية','Insufficient evidence')}</p>
                <p className="text-sm">{owner} · {next}</p></div>)}</div>
    </section>;
}

export function FieldPlan({t,identities}:{t:Translate;identities:{id:string;label:string}[]}){
    const [unexpected,stop]=useState(false);
    const [values,edit]=useState<string[]>(Array(7).fill(''));
    const estimate=ceiling(values);
    const labels=[t('عدد المكالمات','Calls'),t('مدة الواحدة بالثواني','Seconds per call'),t('الحد الأدنى','Minimum seconds'),
        t('التقريب بالثواني','Increment seconds'),t('سعر الدقيقة','Rate per minute'),t('رسوم البدء','Setup per call'),t('سقف التكلفة','Budget')];
    return <section className="nx-card space-y-3 p-4">
        <h3>{t('تخطيط فقط · لا تُجرى مكالمات','Planning only · no dialing')}</h3>
        <p>{t('تأكد من الشبكة من المستقبِل ومن موافقته على الوجهة. استخدم هوية معتمدة فقط وتوقف عند أي نتيجة غير متوقعة.','Confirm network and consent with the recipient. Use an approved identity and stop on any unexpected result.')}</p>
        <div className="grid gap-2 sm:grid-cols-2">{['Vodafone Egypt','Orange Egypt','e& Egypt','WE Egypt'].map(n=>
            <div className="border-b py-2" key={n}><bdi>{n}</bdi><p>{t('عادي، خاص، بديل اختياري، عادي مجددًا · بانتظار الموافقة','Normal, private, optional alternate, normal again · pending approval')}</p></div>)}</div>
        <div className="grid gap-2 sm:grid-cols-2">
            <label>{t('الشبكة بتأكيد المستقبِل','Network confirmed by recipient')}
                <select className="nx-input w-full" defaultValue=""><option value="">—</option>
                    {['Vodafone Egypt','Orange Egypt','e& Egypt','WE Egypt'].map(n=><option key={n}>{n}</option>)}</select></label>
            <label>{t('هوية نشطة تسمح بطلب الخصوصية','Active identity allowing private requests')}
                <select className="nx-input w-full" defaultValue=""><option value="">—</option>
                    {identities.map(i=><option key={i.id} value={i.id}>{i.label}</option>)}</select></label>
            <label>{t('مرجع موافقة الوجهة دون الرقم','Destination consent reference without number')}
                <input className="nx-input w-full" autoComplete="off" maxLength={32}/></label>
            <label>{t('نتيجة شاشة المستقبِل','Recipient display')}
                <select className="nx-input w-full" defaultValue="" onChange={e=>{if(e.target.value==='unexpected')stop(true)}}>
                    <option value="">—</option>
                    <option>{t('خاص','Private')}</option><option>{t('مجهول','Anonymous')}</option>
                    <option>{t('الرقم الأصلي في الاختبار العادي','Original on normal call')}</option>
                    <option value="unexpected">{t('عرض غير متوقع أو رقم مختلف','Unexpected display or different number')}</option>
                </select></label>
        </div>
        {unexpected&&<p role="alert" className="font-bold text-red-600">{t('توقف عن الاختبار وراجع الأدلة قبل أي محاولة أخرى.','Stop testing and review evidence before another attempt.')}</p>}
        <p>{t('مسودة محلية مؤقتة. لا يتم حفظ البيانات أو اعتماد الاتصال.','Temporary local worksheet. No data saved or call authorized.')}</p>
        <p>{t('راجع تعرفة الحساب. أدخل المبالغ بأجزاء المليون من عملة واحدة. الحساب يفترض التقريب بعد الحد الأدنى.','Check the account tariff. Enter money in millionths of one currency. Rounding follows the minimum.')}</p>
        <div className="grid gap-2 sm:grid-cols-4">{labels.map((label,i)=><label key={label}>{label}
            <input className="nx-input w-full" dir="ltr" inputMode="numeric" maxLength={9} value={values[i]}
                onChange={e=>edit(values.map((v,j)=>j===i?e.target.value:v))}/></label>)}</div>
        <output aria-live="polite">{estimate?
            [estimate.over?t('تجاوز الميزانية','Over budget'):t('تقدير فقط','Estimate only'),estimate.total,t('ثوانٍ مفوترة للمكالمة','billed seconds per call'),estimate.billed].join(' · '):
            t('أكمل القيم الصحيحة لحساب التكلفة','Enter valid whole numbers to estimate cost')}</output>
    </section>;
}

type HistoryRow=Omit<Evidence,'privacy'|'carrier'> & {
    headers?:Record<string,boolean>; started:number; duration:number; billable:number; cause:string; masked:boolean|null; privacy:boolean|null;
    carrier:NonNullable<Evidence['carrier']>&{mode?:string;override?:string;reference?:string;seconds?:number;disposition?:string};
};

export function HistoryPanel({organization,t}:{organization:string;t:Translate}){
    const [rows,setRows]=useState<HistoryRow[]>([]);
    const [busy,setBusy]=useState(false);
    const [error,setError]=useState(false);
    const [query,setQuery]=useState<{day:string;call_id:string;page:number;more:boolean}>();
    async function load(day:string,call_id:string,page=1,refresh=false){
        setBusy(true);
        setError(false);
        if(!refresh){setRows([]);setQuery(undefined);}
        try{
            const {data}=await axios.post('/pbx/v1/identities/history',{organization,day,call_id,page,refresh});
            if(refresh) setRows(previous=>previous.map(r=>r.call_id===call_id?data.items[0]:r));
            else {setRows(data.items);setQuery({day,call_id,page,more:data.more});}
        }catch{setError(true);}
        finally{setBusy(false);}
    }
    return <details data-history className="rounded border p-3">
        <summary className="cursor-pointer font-bold">{t('سجل المكالمات الصادرة والتشخيص','Outbound CDR history and diagnostics')}</summary>
        <form className="my-3 flex flex-wrap items-end gap-3" onSubmit={e=>{
            e.preventDefault();
            const form=new FormData(e.currentTarget);
            void load(String(form.get('day')),String(form.get('call_id')).trim());
        }}>
            <label>{t('اليوم بالتوقيت العالمي','UTC day')}<input name="day" type="date" className="nx-input"/></label>
            <label>{t('أو معرّف المكالمة','Or call UUID')}<input name="call_id" className="nx-input" dir="ltr"/></label>
            <button className="nx-btn-secondary" disabled={busy}>{t('بحث محلي','Local search')}</button>
        </form>
        {busy&&<p role="status">{t('جارٍ البحث','Searching')}</p>}
        {error&&<p role="alert">{t('تعذر البحث. تحقق من التاريخ أو المعرّف ثم حاول مجددًا.','Lookup failed. Check the date or UUID and retry.')}</p>}
        {query&&!rows.length&&<p>{t('لا توجد سجلات','No records')}</p>}
        {rows.map(r=>{
            const c=r.carrier;
            return <article key={r.call_id} className="space-y-2 border-t py-3 text-sm">
                <p dir="ltr">{new Date(r.started*1000).toISOString()} · {r.destination??'—'} · {r.call_id}</p>
                <p>{t('المدة / الثواني المفوترة','Duration / billable seconds')} {r.duration} / {r.billable} · {r.cause}</p>
                <p>{t('تصنيف الخصوصية المحلي','Local privacy flag')} {String(r.masked??'UNKNOWN')} · {r.privacy===null?t('لا قرار هوية','No admission decision'):r.privacy?'PRIVACY_REQUESTED · POLICY_APPROVED':t('عادي','Normal')}</p>
                {r.headers&&<p>{t('وجود الترويسات فقط','Header presence only')} · <bdi>{Object.entries(r.headers).map(([name,seen])=>name+' '+(seen?'✓':'×')).join(' · ')}</bdi></p>}
                <p>Telnyx · {c.status} · ANI Override {c.override??'UNKNOWN'} {c.mode} · {c.disposition??'UNKNOWN'} {c.seconds!=null&&(' · '+c.seconds+' s')}</p>
                {c.cost&&<p>{t('تكلفة المزود','Provider cost')} {c.cost} {c.currency??'UNKNOWN'}
                    {c.currency&&c.currency===r.local_currency&&r.local_amount!=null&&<> · {t('محلي','Local')} {r.local_amount} {c.currency} · {c.differences.includes('cost')?'≠':'='}</>}</p>}
                <p>{t('لا يمكن إسناد تغيير الرقم دون دليل على الترويسات ومسار الناقل وملاحظة المستلم.','Attribution requires outbound headers, a carrier trace and recipient evidence.')}</p>
                {['CONFIGURED','READ_DENIED','UNAUTHENTICATED','RATE_LIMITED'].includes(c.status)||c.override||c.status==='PROVIDER_RECORD_UNAVAILABLE'
                    ? <button className="nx-btn-secondary" disabled={busy} onClick={()=>void load('',r.call_id,1,true)}>{t('تحديث للقراءة فقط','Read-only refresh')}</button>:null}
                <SupportReport d={{...r,privacy:r.privacy===true,historical:true}} t={t}/>
            </article>;
        })}
        {query&&[query.page-1,query.page+1].map(page=>page>0&&(page<query.page||query.more)&&
            <button key={page} className="nx-btn-secondary" disabled={busy} onClick={()=>void load(query.day,query.call_id,page)}>{t('صفحة','Page')} {page}</button>)}
    </details>;
}
