import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Mailbox } from './Index';

export interface Message {
  id: string;
  created_at: string;
  read: boolean;
  folder: 'inbox' | 'saved' | 'archive' | 'trash';
  revision: string;
  duration_seconds: number;
  caller_name: string;
  caller_number: string;
}

function MailboxPin({ id, ar }: { id: string; ar: boolean }) {
  const [busy, setBusy] = useState(false);
  const [pin, setPin] = useState('');
  const [failed, setFailed] = useState(false);
  useEffect(() => {
    if (!pin) return;
    const clear = () => setPin('');
    const timer = window.setTimeout(clear, 30000);
    document.addEventListener('visibilitychange', clear);
    window.addEventListener('pagehide', clear);
    return () => {
      window.clearTimeout(timer);
      document.removeEventListener('visibilitychange', clear);
      window.removeEventListener('pagehide', clear);
    };
  }, [pin]);
  return <details className="nx-card p-4" onToggle={e => { if (!e.currentTarget.open) setPin(''); }}>
    <summary>{ar ? 'تغيير رمز البريد الصوتي' : 'Rotate mailbox PIN'}</summary>
    {pin ? <div className="space-y-2">
      <p>{ar ? 'احفظ الرمز الآن. سيختفي بعد 30 ثانية.' : 'Save this PIN now. It disappears after 30 seconds.'}</p>
      <output dir="ltr" className="font-mono text-xl">{pin}</output>
      <button type="button" className="nx-btn-secondary" onClick={() => setPin('')}>{ar ? 'إخفاء' : 'Hide'}</button>
    </div> : <form className="space-y-2" autoComplete="off" onSubmit={async event => {
      event.preventDefault();
      if (busy || !window.confirm(ar ? 'سيُلغى الرمز القديم. هل تتابع؟' : 'Invalidate the previous mailbox PIN?')) return;
      const form = event.currentTarget;
      const data = new FormData(form);
      form.reset();
      setBusy(true);
      setFailed(false);
      try {
        const result = await axios.post('/pbx/voicemail/' + id + '/pin',
          { current_password: data.get('current_password'), code: data.get('code') }, { headers: { Accept: 'application/json' } });
        if (document.hidden || !form.closest('details')?.open || !/^[1-9][0-9]{7}$/.test(result.data.pin)) setFailed(true);
        else setPin(result.data.pin);
      } catch { setFailed(true); } finally { setBusy(false); }
    }}>
      <label className="block">{ar ? 'كلمة المرور الحالية' : 'Current password'}
        <input className="nx-input" name="current_password" type="password" autoComplete="current-password" required disabled={busy} />
      </label>
      <label className="block">{ar ? 'رمز تطبيق المصادقة' : 'Authenticator code'}
        <input className="nx-input" dir="ltr" name="code" inputMode="numeric" pattern="[0-9]{6}" autoComplete="one-time-code" required disabled={busy} />
      </label>
      {failed && <p role="alert">{ar ? 'تعذر تأكيد الرمز الجديد. تحقق من حالة الصندوق قبل المحاولة مجددًا.' : 'Could not confirm a new PIN. Check mailbox status before trying again.'}</p>}
      <button className="nx-btn-secondary" disabled={busy}>{ar ? 'إنشاء رمز جديد' : 'Generate new PIN'}</button>
    </form>}
  </details>;
}

function Forward({box, message, ar}: {box: string; message: Message; ar: boolean}) {
  const send = useForm({ email: '', revision: message.revision });
  return <details className="w-full">
    <summary>{ar ? 'إعادة توجيه لمستخدم مخوّل' : 'Forward to an authorized mailbox member'}</summary>
    <form onSubmit={e => {
      e.preventDefault();
      send.transform(data => ({...data, revision:message.revision}));
      send.post('/pbx/voicemail/'+box+'/'+message.id+'/forward',
        {preserveScroll:true, errorBag:'forward'+message.id, onSuccess:() => send.reset()});
    }}>
      <input required type="email" aria-label={ar ? 'بريد المستلم' : 'Recipient email'} className="nx-input"
        value={send.data.email} onChange={e => send.setData('email', e.target.value)} />
      <button disabled={send.processing} className="nx-btn-secondary">{ar ? 'إعادة توجيه' : 'Forward'}</button>
      {send.errors.email && <p role="alert">{send.errors.email}</p>}
      {send.recentlySuccessful && <p role="status">{ar ? 'تم التوجيه إلى الصندوق المشترك' : 'Forwarded in shared voicemail'}</p>}
    </form>
  </details>;
}

export default function VoicemailMessages({ hours = [], canRotatePin, mailbox, messages, policy, prompts, emailNotifications }: {
  canRotatePin?: boolean;
  mailbox: Mailbox;
  hours?: {id:string; name:string; timezone:string}[];
  policy: { vm_schedule: {hours:string; closed:string; holiday:string} | null; vm_fallback: boolean; vm_max_messages: number | null; vm_retention_days: number | null; vm_prompt_id: string | null };
  prompts: { id: string; name: string }[];
  messages: Message[];
  emailNotifications?: { enabled: boolean; attached?: boolean } | null;
}) {
  const { t, i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const share = useForm({ email: '', access: 'listen' });
  const limits = useForm({ ...policy });
  usePoll(30000, { only: ['messages'] });
  const [pending, setPending] = useState(false);
  const [audio, setAudio] = useState<string>();
  const [audioError, setAudioError] = useState(false);
  const date = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' });
  const title = t('voicemail.box', { extension: mailbox.extension });

  const folders = ar
    ? { inbox: 'الوارد', saved: 'المحفوظات', archive: 'الأرشيف', trash: 'المحذوفات' }
    : { inbox: 'Inbox', saved: 'Saved', archive: 'Archive', trash: 'Trash' };
  function move(message: Message, folder: Message['folder']) {
    if (pending) return;
    setAudio(undefined);
    setPending(true);
    router.patch(`/pbx/voicemail/${mailbox.id}/${message.id}/folder`, { folder, revision: message.revision }, {
      preserveScroll: true, onFinish: () => setPending(false),
    });
  }

  function toggleRead(message: Message) {
    if (pending) return;
    setPending(true);
    router.patch(`/pbx/voicemail/${mailbox.id}/${message.id}/read`, { read: !message.read, revision: message.revision }, {
      preserveScroll: true, onFinish: () => setPending(false),
    });
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 className="nx-page-title">{title}</h1>
        <Link href="/pbx/voicemail" className="nx-btn-secondary">{t('voicemail.title')}</Link>
      </header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
        <details className="nx-card p-4">
          <summary>{ar ? 'مشاركة الصندوق' : 'Share mailbox'}</summary>
          <form className="space-y-3 pt-3" onSubmit={event => {
            event.preventDefault();
            share.patch('/pbx/voicemail/' + mailbox.id + '/share', { preserveScroll: true, onSuccess: () => share.reset() });
          }}>
            <label className="nx-label">{ar ? 'بريد المستخدم في المؤسسة' : 'User email in this organization'}
              <input className="nx-input" type="email" required value={share.data.email} onChange={e => share.setData('email', e.target.value)} />
            </label>
            <select className="nx-input" aria-label={ar ? 'الصلاحية' : 'Access'} value={share.data.access} onChange={e => share.setData('access', e.target.value)}>
              <option value="listen">{ar ? 'الاستماع فقط' : 'Listen only'}</option>
              <option value="manage">{ar ? 'الاستماع وتنظيم الرسائل' : 'Listen and move messages'}</option>
              <option value="revoke">{ar ? 'سحب الوصول' : 'Revoke access'}</option>
            </select>
            {share.errors.email && <p role="alert">{share.errors.email}</p>}
            {share.recentlySuccessful && <p role="status">{ar ? 'حُدّث الوصول' : 'Access updated'}</p>}
            <button className="nx-btn-primary" disabled={share.processing}>{ar ? 'تطبيق' : 'Apply'}</button>
          </form>
        </details>
        {canRotatePin && <MailboxPin key={mailbox.id} id={mailbox.id} ar={ar} />}
        <form className="nx-card space-y-3 p-4" onSubmit={e => {
          e.preventDefault();
          if ((limits.data.vm_retention_days || limits.data.vm_max_messages) && !window.confirm(ar
            ? 'ستُحذف الرسائل المقروءة التي تتجاوز أي حد، بما فيها الرسائل القديمة. هل تتابع؟'
            : 'Read messages beyond either limit will be deleted, including existing messages. Continue?')) return;
          limits.patch('/pbx/voicemail/' + mailbox.id + '/policy', { preserveScroll: true });
        }}>
          <label className="flex items-center gap-2"><input type="checkbox" checked={limits.data.vm_fallback}
            onChange={e => limits.setData({...limits.data, vm_fallback:e.target.checked, vm_schedule:e.target.checked ? limits.data.vm_schedule : null})} />
            {ar ? 'التحويل للبريد عند الانشغال أو الغياب أو عدم الرد' : 'Send busy, offline and unanswered calls to voicemail'}
          </label>
          <div className="grid gap-3 sm:grid-cols-3">
            <label className="nx-label">{ar ? 'ترحيب من مكتبة الصوت' : 'Greeting from audio library'}
              <select className="nx-input" value={limits.data.vm_prompt_id ?? ''} onChange={e => limits.setData('vm_prompt_id', e.target.value || null)}>
                <option value="">{ar ? 'الافتراضي' : 'Default'}</option>
                {prompts.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}
              </select>
            </label>
            {(['vm_retention_days', 'vm_max_messages'] as const).map((field, i) => <label className="nx-label" key={field}>
              {(ar ? ['أيام الاحتفاظ', 'عدد الرسائل'] : ['Retention days', 'Message limit'])[i]}
              <input type="number" min="1" max={i ? 10000 : 3650} className="nx-input" value={limits.data[field] ?? ''}
                onChange={e => limits.setData(field, e.target.value ? Number(e.target.value) : null)} />
            </label>)}
          </div>
          {limits.data.vm_fallback && <fieldset className="space-y-2">
            <legend>{ar ? 'جدول الترحيب عند ورود المكالمة' : 'Greeting schedule at call arrival'}</legend>
            <select className="nx-input" aria-label={ar ? 'ساعات العمل' : 'Business hours'}
              value={limits.data.vm_schedule?.hours ?? ''} onChange={e => limits.setData('vm_schedule',
                e.target.value ? {hours:e.target.value, closed:'', holiday:''} : null)}>
              <option value="">{ar ? 'ترحيب ثابت' : 'Single greeting'}</option>
              {hours.map(h => <option key={h.id} value={h.id}>{h.name} · {h.timezone}</option>)}
            </select>
            {limits.data.vm_schedule && <>
              <p>{ar ? 'اختر ترحيب العمل أعلاه. أعد الحفظ بعد تعديل ساعات العمل.' : 'Select the open greeting above. Save again after changing business hours.'}</p>
              {(['closed','holiday'] as const).map(key => <label key={key}>
                {key === 'closed' ? (ar ? 'بعد الدوام' : 'Closed') : (ar ? 'العطلات' : 'Holiday')}
                <select required className="nx-input" value={limits.data.vm_schedule?.[key]}
                  onChange={e => limits.setData('vm_schedule', {...limits.data.vm_schedule!, [key]:e.target.value})}>
                  <option value="">—</option>
                  {prompts.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}
                </select>
              </label>)}
            </>}
          </fieldset>}
          {limits.data.vm_prompt_id && <audio controls preload="none" src={'/pbx/announcements/' + limits.data.vm_prompt_id + '/audio'} />}
          <a className="nx-btn-secondary" href="/pbx/announcements">{ar ? 'تسجيل أو تعديل ترحيب' : 'Record or edit a greeting'}</a>
          <p className="text-sm">{ar ? 'تُحذف المقروءة فقط. اترك الحقول فارغة لتعطيل الحذف.' : 'Only read messages expire. Leave both limits empty to disable expiry.'}</p>
          {Object.values(limits.errors).map(error => <p key={error} role="alert">{error}</p>)}
          <button className="nx-btn nx-btn-primary" disabled={limits.processing}>{ar ? 'حفظ الإعدادات' : 'Save settings'}</button>
        </form>
        {emailNotifications && <section className="nx-card space-y-2 p-4">
          {!emailNotifications.attached && <p>{t('voicemail.email_help')}</p>}
          {emailNotifications.enabled && <div className="space-y-2">
            <p>{i18n.language.startsWith('ar')
              ? 'يرسل خيار المرفقات نسخة صوتية من الرسائل الجديدة فقط إلى بريدك الموثق. الملفات الأكبر من 4 ميبيبايت أو غير المتاحة ترسل إشعارًا نصيًا فقط.'
              : 'Attachments copy new audio to your verified email. Unavailable files and files above 4 MiB trigger text notices only.'}</p>
            <button type="button" className="nx-btn-secondary" disabled={pending} onClick={() => {
              if (!emailNotifications.attached && !window.confirm(i18n.language.startsWith('ar')
                ? 'هل توافق على إرسال نسخ صوتية إلى بريدك؟ قد تبقى هناك بعد حذفها من المقسم.'
                : 'Send audio copies to your email? Copies can remain there after PBX deletion.')) return;
              setPending(true);
              router.patch('/pbx/voicemail/' + mailbox.id + '/email', { enabled: true, attach: !emailNotifications.attached }, {
                preserveScroll: true, onFinish: () => setPending(false),
              });
            }}>{emailNotifications.attached
              ? (i18n.language.startsWith('ar') ? 'إيقاف المرفقات' : 'Stop audio attachments')
              : (i18n.language.startsWith('ar') ? 'إرفاق الصوت' : 'Attach voicemail audio')}</button>
          </div>}
          <button type="button" className="nx-btn-secondary" disabled={pending} onClick={() => {
            setPending(true);
            router.patch(`/pbx/voicemail/${mailbox.id}/email`, { enabled: !emailNotifications.enabled }, {
              preserveScroll: true, onFinish: () => setPending(false),
            });
          }}>{t(emailNotifications.enabled ? 'voicemail.email_disable' : 'voicemail.email_enable')}</button>
        </section>}
        <p className="text-sm text-nx-secondary">{ar ? 'النقل يضع علامة مقروء. تسري سياسة الاحتفاظ على كل المجلدات. الحذف من المحذوفات نهائي.' : 'Moving marks a message read. Retention applies to all folders. Deleting from Trash is permanent.'}</p>
        {messages.length === 0 && <p className="nx-card p-4">{t('voicemail.no_messages')}</p>}
        <ul className="space-y-3">
          {messages.map(message => (
            <li key={message.id} className="nx-card flex flex-wrap items-center justify-between gap-3 p-4">
              <div className="min-w-0 space-y-1">
                <p dir="auto" className="break-words font-semibold">{message.caller_name || message.caller_number || t('voicemail.unknown_caller')}</p>
                {message.caller_name && message.caller_number && <bdi className="block text-sm text-nx-secondary" dir="ltr">{message.caller_number}</bdi>}
                <div className="flex flex-wrap gap-3 text-sm text-nx-secondary">
                  <time dateTime={message.created_at}>{date.format(new Date(message.created_at))}</time>
                  <span>{t('voicemail.seconds', { count: message.duration_seconds })}</span>
                  <span>{folders[message.folder]}</span>
                  <span>{t(message.read ? 'voicemail.read' : 'voicemail.unread')}</span>
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                <a className="nx-btn-secondary" href={`/pbx/voicemail/${mailbox.id}/${message.id}/audio?download=1`} download>{ar ? 'تنزيل' : 'Download'}</a>
                <button type="button" className="nx-btn-secondary" aria-expanded={audio === message.id} onClick={() => {
                  setAudio(audio === message.id ? undefined : message.id);
                  setAudioError(false);
                }}>{t(audio === message.id ? 'voicemail.close_audio' : 'voicemail.listen')}</button>
                {message.folder === 'inbox' && <button type="button" className="nx-btn-secondary" disabled={pending} onClick={() => toggleRead(message)}>
                  {t(message.read ? 'voicemail.mark_unread' : 'voicemail.mark_read')}
                </button>}
                {message.folder !== 'inbox' && <button className="nx-btn-secondary" disabled={pending} onClick={() => move(message, 'inbox')}>{ar ? 'استعادة للوارد' : 'Restore to inbox'}</button>}
                {message.folder === 'inbox' && <button className="nx-btn-secondary" disabled={pending} onClick={() => move(message, 'saved')}>{ar ? 'حفظ الرسالة' : 'Save message'}</button>}
                {message.folder === 'saved' || message.folder === 'inbox' ? <button className="nx-btn-secondary" disabled={pending} onClick={() => move(message, 'archive')}>{ar ? 'أرشفة' : 'Archive message'}</button> : null}
                {message.folder !== 'trash'
                  ? <button className="nx-btn-secondary" disabled={pending} onClick={() => move(message, 'trash')}>{ar ? 'نقل إلى المحذوفات' : 'Move to trash'}</button>
                  : <ResourceDeleteAction url={`/pbx/voicemail/${mailbox.id}/${message.id}?revision=${message.revision}`} subject={message.caller_number || message.id} disabled={pending} />}
              </div>
              {message.folder !== 'trash' && <Forward box={mailbox.id} message={message} ar={ar} />}
              {audio === message.id && <div className="w-full">
                <audio controls preload="metadata" src={`/pbx/voicemail/${mailbox.id}/${message.id}/audio`}
                  aria-label={t('voicemail.audio')} className="w-full" onError={() => setAudioError(true)} />
                {audioError && <p role="alert" className="text-sm text-nx-secondary">{t('voicemail.audio_unavailable')}</p>}
              </div>}

            </li>
          ))}
        </ul>
      </div>
    </AppLayout>
  );
}
