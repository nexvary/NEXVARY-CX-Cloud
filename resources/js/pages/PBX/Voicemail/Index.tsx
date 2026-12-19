import { Head, Link } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export interface Mailbox {
  id: string;
  extension: string;
  description?: string;
  enabled: boolean;
}

interface MailboxSummary extends Mailbox {
  message_count: number | null;
  unread_count: number | null;
  read_count: number | null;
  saved_count: number | null;
}

export default function VoicemailIndex({ mailboxes, unavailable }: {
  mailboxes: { data: MailboxSummary[]; prev_page_url: string | null; next_page_url: string | null };
  unavailable: boolean;
}) {
  const { t, i18n } = useTranslation();
  return (
    <AppLayout title={t('voicemail.title')}>
      <Head title={t('voicemail.title')} />
      <header className="nx-page-header"><h1 className="nx-page-title">{t('voicemail.title')}</h1></header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
        {unavailable && <p role="alert" className="nx-card p-4 text-nx-secondary">{t('voicemail.unavailable')}</p>}
        {mailboxes.data.length === 0 && <p className="nx-card p-4">{t('voicemail.no_boxes')}</p>}
        <ul className="grid gap-3 sm:grid-cols-2">
          {mailboxes.data.map(box => (
            <li key={box.id} className="nx-card space-y-2 p-4">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <Link href={`/pbx/voicemail/${box.id}`} className="inline-flex items-center gap-2 font-semibold">
                  <Inbox className="h-4 w-4" aria-hidden /><bdi dir="ltr">{box.extension}</bdi>
                  <span className="sr-only">{t('voicemail.open_box')}</span>
                </Link>
                <span className="text-sm text-nx-secondary">{t(box.enabled ? 'voicemail.enabled' : 'voicemail.disabled')}</span>
              </div>
              {box.description && <p dir="auto" className="break-words text-sm text-nx-secondary">{box.description}</p>}
              {box.message_count !== null && box.unread_count !== null && (
                <p>{t('voicemail.counts', { total: box.message_count, unread: box.unread_count })} · {i18n.language.startsWith('ar') ? 'مقروءة' : 'Read'} {box.read_count} · {i18n.language.startsWith('ar') ? 'محفوظة' : 'Saved'} {box.saved_count}</p>
              )}
            </li>
          ))}
        </ul>
        {(mailboxes.prev_page_url || mailboxes.next_page_url) && (
          <nav className="flex gap-2" aria-label={t('voicemail.pages')}>
            {mailboxes.prev_page_url && <Link className="nx-btn-secondary" href={mailboxes.prev_page_url}>{t('voicemail.previous')}</Link>}
            {mailboxes.next_page_url && <Link className="nx-btn-secondary" href={mailboxes.next_page_url}>{t('voicemail.next')}</Link>}
          </nav>
        )}
      </div>
    </AppLayout>
  );
}
