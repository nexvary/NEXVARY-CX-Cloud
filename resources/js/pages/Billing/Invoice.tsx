import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import InvoicePrint from './InvoicePrint';
import type { Invoice } from './Invoices';

interface Details extends Invoice {
  due_date: string | null;
  subtotal: string;
  tax: string;
  line_items: { tax_percent?: string; kind: string; count: number; amount: string }[] | null;
}

export default function InvoiceDetails({ invoice }: { invoice: Details }) {
  const { t, i18n } = useTranslation();
  const issue = useForm({ due_date: '' });
  const items = Array.isArray(invoice.line_items) ? invoice.line_items.filter(item => item?.kind === 'call_debits') : [];
  const states = ['draft', 'issued', 'paid', 'overdue', 'cancelled'];
  const status = states.includes(invoice.status) ? t('billing_accounts.invoice_' + invoice.status) : invoice.status;
  return (
    <AppLayout title={invoice.invoice_number}>
      <Head title={invoice.invoice_number} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 dir="ltr" className="nx-page-title break-all">{invoice.invoice_number}</h1>
          {invoice.account && <p dir="auto">{invoice.account.name}</p>}
        </div>
        {items.length > 0 && <a className="nx-btn-secondary" href={'/billing/invoices/' + invoice.id + '/csv'} download>CSV</a>}
        {items.length > 0 && items.length === invoice.line_items?.length && (
          <InvoicePrint invoice={invoice} items={items} status={status} ar={i18n.language.startsWith('ar')} />
        )}
        <Link href="/billing/invoices" className="nx-btn-secondary">{t('billing_accounts.invoices')}</Link>
      </header>
      <section className="nx-card m-6 max-w-3xl space-y-4 p-6">
        <dl className="grid gap-3 sm:grid-cols-2">
          <div>
            <dt className="text-sm text-nx-secondary">{t('billing_accounts.status')}</dt>
            <dd>{status}</dd>
          </div>
          <div>
            <dt className="text-sm text-nx-secondary">{t('billing_accounts.period')}</dt>
            <dd dir="ltr">{invoice.period_from} – {invoice.period_to}</dd>
          </div>
        </dl>
        {invoice.due_date && <p>{t('billing_accounts.due_date')} <bdi>{invoice.due_date}</bdi></p>}
        {invoice.status === 'draft' && items.length > 0 && (
          <form className="flex flex-wrap items-end gap-3" onSubmit={event => {
            event.preventDefault();
            issue.post('/billing/invoices/' + invoice.id + '/issue');
          }}>
            <label>{t('billing_accounts.due_date')}
              <input className="nx-input" type="date" required min={invoice.period_to} value={issue.data.due_date}
                onChange={event => issue.setData('due_date', event.target.value)} />
            </label>
            <button type="submit" className="nx-btn-primary" disabled={issue.processing}>{t('billing_accounts.issue_invoice')}</button>
            {issue.errors.due_date && <p role="alert">{issue.errors.due_date}</p>}
          </form>
        )}
        <ul className="space-y-2">
          {items.map((item, index) => (
            <li key={index} className="flex flex-wrap justify-between gap-3">
              <span>{t('billing_accounts.invoice_items', { count: item.count })}</span>
              <bdi dir="ltr">{item.amount} {invoice.currency}</bdi>
            </li>
          ))}
        </ul>
        <p className="flex justify-between gap-3">
          <span>{i18n.language.startsWith('ar') ? 'الضريبة' : 'Tax'} {items[0]?.tax_percent && <bdi dir="ltr">{items[0].tax_percent}%</bdi>}</span>
          <bdi dir="ltr">{invoice.tax} {invoice.currency}</bdi>
        </p>
        <p className="font-semibold">{t('billing_accounts.invoice_total')} <bdi dir="ltr">{invoice.total} {invoice.currency}</bdi></p>
      </section>
    </AppLayout>
  );
}
