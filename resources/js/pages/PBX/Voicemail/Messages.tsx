import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Mailbox } from './Index';

interface Message {
  id: string;
  created_at: string;
  read: boolean;
  duration_seconds: number;
  caller_name: string;
  caller_number: string;
}

export default function VoicemailMessages({ mailbox, messages, emailNotifications }: {
  mailbox: Mailbox;
  messages: Message[];
  emailNotifications?: { enabled: boolean; attached?: boolean } | null;
}) {
  const { t, i18n } = useTranslation();
  const [pending, setPending] = useState(false);
  const [audio, setAudio] = useState<string>();
  const [audioError, setAudioError] = useState(false);
  const date = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' });
  const title = t('voicemail.box', { extension: mailbox.extension });

  function toggleRead(message: Message) {
    if (pending) return;
    setPending(true);
    router.patch(`/pbx/voicemail/${mailbox.id}/${message.id}/read`, { read: !message.read }, {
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
                  <span>{t(message.read ? 'voicemail.read' : 'voicemail.unread')}</span>
                </div>
              </div>
              <div className="flex flex-wrap gap-2">
                <button type="button" className="nx-btn-secondary" aria-expanded={audio === message.id} onClick={() => {
                  setAudio(audio === message.id ? undefined : message.id);
                  setAudioError(false);
                }}>{t(audio === message.id ? 'voicemail.close_audio' : 'voicemail.listen')}</button>
                <button type="button" className="nx-btn-secondary" disabled={pending} onClick={() => toggleRead(message)}>
                  {t(message.read ? 'voicemail.mark_unread' : 'voicemail.mark_read')}
                </button>
                <ResourceDeleteAction url={`/pbx/voicemail/${mailbox.id}/${message.id}`} subject={message.caller_number || message.id} disabled={pending} />
              </div>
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
