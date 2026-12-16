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
