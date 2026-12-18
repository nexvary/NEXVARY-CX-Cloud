import { Head, Link, router, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import { FaxPagination, type FaxInbox, type FaxPage } from './Index';

type Receipt = { id: string; received: boolean; pages: number; finished_at: string };

export default function FaxInboxPage({ filters, inbox, receipts, pdfAvailable, emailNotices }: {
  filters?: { reference?: string; result?: string; from?: string; to?: string };
  inbox: FaxInbox;
  receipts: FaxPage<Receipt>;
  pdfAvailable: boolean;
  emailNotices: { enabled: boolean; attached: boolean; canAttach: boolean } | null;
}) {
  const { t, i18n } = useTranslation();
  usePoll(30000, { only: ["receipts"] });
  const [pending, setPending] = useState(false);
  function updateTransport() {
    if (pending) return;
    setPending(true);
    router.patch(`/pbx/fax/${inbox.id}`, { t38_enabled: !inbox.t38_enabled }, { onFinish: () => setPending(false) });
  }
  function updateEmail(togglePdf = false) {
    if (pending || !emailNotices) return;
    setPending(true);
    router.patch(`/pbx/fax/${inbox.id}/email`, { enabled: togglePdf || !emailNotices.enabled, pdf: togglePdf && !emailNotices.attached }, {
      onFinish: () => setPending(false),
    });
  }
  const date = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' });
  return (
    <AppLayout title={inbox.name}>
      <Head title={inbox.name} />
      <header className="nx-page-header flex items-center justify-between gap-3">
        <h1 className="nx-page-title" dir="auto">{inbox.name}</h1>
        <Link href="/pbx/fax" className="nx-btn-secondary">{t('fax.title')}</Link>
      </header>
      <div className="max-w-4xl space-y-4 p-4 md:p-6">
        <section className="nx-card space-y-2 p-4">
          <p>{t(inbox.t38_enabled ? 'fax.t38' : 'fax.g711')}</p>
          <p className="text-sm text-nx-secondary">{t('fax.republish')}</p>
          <button type="button" className="nx-btn-secondary" disabled={pending} onClick={updateTransport}>
            {t(inbox.t38_enabled ? 'fax.disable_t38' : 'fax.enable_t38')}
          </button>
        </section>
        {emailNotices && <section className="nx-card space-y-2 p-4">
          <p>{i18n.language.startsWith('ar') ? 'الإشعارات إلى بريدك الموثّق فقط. إرفاق المستند اختياري.' : 'Notices use your verified address. Attachments are optional.'}</p>
          {emailNotices.enabled && (emailNotices.canAttach || emailNotices.attached) && <label className="flex gap-2">
            <input type="checkbox" checked={emailNotices.attached} disabled={pending} onChange={() => updateEmail(true)} />
            {i18n.language.startsWith('ar') ? 'إرفاق نسخة PDF من الفاكسات الجديدة بالبريد' : 'Attach a PDF of new faxes to email'}
          </label>}
          <button type="button" className="nx-btn-secondary" disabled={pending} onClick={() => updateEmail()}>
            {t(emailNotices.enabled ? 'voicemail.email_disable' : 'voicemail.email_enable')}
          </button>
        </section>}
        <form method="get" action={`/pbx/fax/${inbox.id}`} className="nx-card grid gap-3 p-4 sm:grid-cols-2">
          <label>{i18n.language.startsWith('ar') ? 'مرجع الاستلام' : 'Receipt reference'}
            <input dir="ltr" name="reference" className="nx-input" defaultValue={filters?.reference ?? ''} />
          </label>
          <label>{i18n.language.startsWith('ar') ? 'النتيجة' : 'Result'}
            <select name="result" defaultValue={filters?.result ?? ''} className="nx-input">
              <option value="">{i18n.language.startsWith('ar') ? 'الكل' : 'All'}</option>
              <option value="received">{t('fax.received')}</option>
              <option value="failed">{t('fax.failed')}</option>
            </select>
          </label>
          {(['from', 'to'] as const).map((field, i) => <label key={field}>
            {(i18n.language.startsWith('ar') ? ['من', 'إلى'] : ['From', 'To'])[i]} (UTC)
            <input className="nx-input" type="date" name={field} defaultValue={filters?.[field] ?? ''} />
          </label>)}
          <button className="nx-btn-secondary" type="submit">{i18n.language.startsWith('ar') ? 'بحث الأرشيف' : 'Search archive'}</button>
          <Link href={`/pbx/fax/${inbox.id}`} className="nx-btn-secondary">{i18n.language.startsWith('ar') ? 'مسح' : 'Clear'}</Link>
        </form>
        {receipts.data.length === 0 && <p className="nx-card p-4">{t('fax.no_receipts')}</p>}
        <ul className="space-y-3">
          {receipts.data.map(receipt => <li key={receipt.id} className="nx-card flex flex-wrap items-center justify-between gap-3 p-4">
            <div>
              <p className="break-all text-xs"><bdi>{receipt.id}</bdi></p>
              <time dateTime={receipt.finished_at}>{date.format(new Date(receipt.finished_at))}</time>
              <p className="text-sm text-nx-secondary">
                {t(receipt.received ? 'fax.received' : 'fax.failed')}{receipt.received && ` · ${t('fax.page_count', { count: receipt.pages })}`}
              </p>
            </div>
            {receipt.received && <div className="flex flex-wrap gap-2">
              <a className="nx-btn-secondary" href={`/pbx/fax/${inbox.id}/${receipt.id}/download`}>{t('fax.download_tiff')}</a>
              {pdfAvailable && <a className="nx-btn-secondary" href={`/pbx/fax/${inbox.id}/${receipt.id}/pdf`}>{t('fax.download_pdf')}</a>}
            </div>}
          </li>)}
        </ul>
        <FaxPagination page={receipts} />
      </div>
    </AppLayout>
  );
}
