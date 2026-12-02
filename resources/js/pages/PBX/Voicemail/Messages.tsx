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

export default function VoicemailMessages({ mailbox, messages }: { mailbox: Mailbox; messages: Message[] }) {
  const { t, i18n } = useTranslation();
  const [deleting, setDeleting] = useState(false);
  const date = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' });
  const title = t('voicemail.box', { extension: mailbox.extension });

  function remove(message: Message) {
    if (deleting || !window.confirm(t('voicemail.delete_confirm'))) return;
    setDeleting(true);
    router.delete(`/pbx/voicemail/${mailbox.id}/${message.id}`, { preserveScroll: true, onFinish: () => setDeleting(false) });
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 className="nx-page-title">{title}</h1>
        <Link href="/pbx/voicemail" className="nx-btn-secondary">{t('voicemail.title')}</Link>
      </header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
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
              <button type="button" className="nx-btn-secondary" disabled={deleting} onClick={() => remove(message)}>{t('voicemail.delete')}</button>
            </li>
          ))}
        </ul>
      </div>
    </AppLayout>
  );
}
