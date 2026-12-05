import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export type FaxPage<T> = { data: T[]; prev_page_url: string | null; next_page_url: string | null };
export type FaxInbox = { id: string; name: string; t38_enabled?: boolean };

export default function FaxIndex({ inboxes, available }: { inboxes: FaxPage<FaxInbox>; available: boolean }) {
  const { t } = useTranslation();
  const { data, setData, post, processing, errors, reset } = useForm({ name: '', t38_enabled: false });
  const title = t('fax.title');

  function submit(event: FormEvent) {
    event.preventDefault();
    post('/pbx/fax', { onSuccess: () => reset() });
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 className="nx-page-title">{title}</h1>
        <Link href="/pbx/fax/outbox" className="nx-btn-secondary">{t('fax.outbox')}</Link>
      </header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
        {available ? <form onSubmit={submit} className="nx-card flex flex-wrap items-end gap-3 p-4">
          <div className="min-w-0 grow">
            <label htmlFor="fax-inbox-name" className="block">{t('fax.inbox_name')}</label>
            <input id="fax-inbox-name" className="nx-input" dir="auto" required maxLength={120}
              value={data.name} onChange={event => setData('name', event.target.value)} />
            {errors.name && <p role="alert">{errors.name}</p>}
          </div>
          <label className="flex items-center gap-2">
            <input type="checkbox" checked={data.t38_enabled}
              onChange={event => setData('t38_enabled', event.target.checked)} />
            {t('fax.t38')}
          </label>
          <button type="submit" className="nx-btn-primary" disabled={processing}>{t('fax.create_inbox')}</button>
        </form> : <p role="status" className="nx-card p-4">{t('fax.storage_unavailable')}</p>}
        {inboxes.data.length === 0 && <p className="nx-card p-4">{t('fax.no_inboxes')}</p>}
        <ul className="space-y-3">
          {inboxes.data.map(inbox => <li key={inbox.id} className="nx-card p-4">
            <Link className="font-semibold underline" dir="auto" href={`/pbx/fax/${inbox.id}`}>{inbox.name}</Link>
          </li>)}
        </ul>
        <FaxPagination page={inboxes} />
      </div>
    </AppLayout>
  );
}

export function FaxPagination({ page }: { page: FaxPage<unknown> }) {
  const { t } = useTranslation();
  return (page.prev_page_url || page.next_page_url) ? (
    <nav className="flex gap-2" aria-label={t('fax.pages')}>
      {page.prev_page_url && <Link className="nx-btn-secondary" href={page.prev_page_url}>{t('voicemail.previous')}</Link>}
      {page.next_page_url && <Link className="nx-btn-secondary" href={page.next_page_url}>{t('voicemail.next')}</Link>}
    </nav>
  ) : null;
}
