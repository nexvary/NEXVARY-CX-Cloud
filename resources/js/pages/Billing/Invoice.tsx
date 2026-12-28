import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import InvoicePrint, { Breakdown, type Adjustment } from './InvoicePrint';
import type { Invoice } from './Invoices';

interface Details extends Invoice {
  outstanding: string | null;
  due_date: string | null;
  subtotal: string;
  tax: string;
  line_items: { adjustments?: Adjustment; tax_percent?: string; kind: string; count: number; amount: string }[] | null;
}

interface Receipt {
  id: string;
  reference: string;
  amount: string;
  refund_of: string | null;
}

interface CreditNote {
  id: string;
  refund_entry_id: string;
  subtotal: string;
  tax: string;
  total: string;
  created_at: string;
}

interface Refund {
  id: string;
  sequence: number;
  amount: string;
  reason: string;
}

export default function InvoiceDetails({ invoice, receipts, notes = [], pending = [] }: {
  invoice: Details; receipts: Receipt[]; notes?: CreditNote[]; pending?: Refund[];
}) {
  const { t, i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const credit = useForm({});
  const issue = useForm({ due_date: '' });
  const entry = useForm({ reference: '', currency: invoice.currency, amount: '', refund_of: '' });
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
        {invoice.outstanding != null && (
          <section className="space-y-3">
            <p>{t('billing_accounts.receipt_open')} <bdi dir="ltr">{invoice.outstanding} {invoice.currency}</bdi></p>
            {notes.map(note => (
              <article key={note.id} className="space-y-1 rounded border p-3">
                <strong>{ar ? 'إشعار دائن' : 'Credit note'} <bdi dir="ltr">CN-{note.id}</bdi></strong>
                <p><bdi>{note.created_at}</bdi> · <bdi>{invoice.invoice_number}</bdi></p>
                <p>{ar ? 'قيد الاسترداد' : 'Usage refund'} <bdi>{note.refund_entry_id}</bdi></p>
                <p>{ar ? 'صافي التصحيح' : 'Net credit'} <bdi>{note.subtotal}</bdi> · {ar ? 'الضريبة' : 'Tax'} <bdi>{note.tax}</bdi></p>
                <p>{ar ? 'إجمالي التخفيض' : 'Total reduction'} <bdi>{note.total} {invoice.currency}</bdi></p>
              </article>
            ))}
            {pending.length > 0 && <details>
              <summary>{ar ? 'استردادات تنتظر اعتماد التصحيح' : 'Refunds eligible for invoice correction'}</summary>
              <p>{ar ? 'يخفض الاعتماد المبلغ المستحق بما يشمل حصة الضريبة دون إضافة رصيد آخر.' :
                'Approval reduces the outstanding amount including allocated tax. It does not add more airtime.'}</p>
              {pending.map(row => (
                <form key={row.id} onSubmit={event => {
                  event.preventDefault();
                  credit.post('/billing/invoices/' + invoice.id + '/credits/' + row.id);
                }}>
                  <bdi>#{row.sequence} · {row.amount} {invoice.currency}</bdi> <span dir="auto">{row.reason}</span>
                  <button type="submit" disabled={credit.processing} className="nx-btn-secondary">
                    {ar ? 'اعتماد إشعار دائن' : 'Approve credit note'}
                  </button>
                </form>
              ))}
            </details>}
            <ul>{receipts.map(row => <li key={row.id}>
              <bdi dir="ltr">{row.reference} · {row.amount} {invoice.currency}</bdi>
              {row.refund_of && <> {t('billing_accounts.receipt_refund')} <bdi>{receipts.find(r => r.id === row.refund_of)?.reference}</bdi></>}
            </li>)}</ul>
            <details>
              <summary>{t('billing_accounts.receipt_title')}</summary>
              <p>{t('billing_accounts.receipt_help')}</p>
              <form className="grid gap-3" onSubmit={event => {
                event.preventDefault();
                entry.post('/billing/invoices/' + invoice.id + '/receipts', { onSuccess: () => entry.reset() });
              }}>
                <label>{t('billing_accounts.receipt_reference')}
                  <input className="nx-input" required dir="ltr" pattern="[A-Za-z0-9][A-Za-z0-9._\-]{2,63}"
                    value={entry.data.reference} onChange={event => entry.setData('reference', event.target.value)} />
                </label>
                <label>{t('billing_accounts.receipt_title')}
                  <select className="nx-input" value={entry.data.refund_of} onChange={event => entry.setData('refund_of', event.target.value)}>
                    <option value="">{t('billing_accounts.receipt_payment')}</option>
                    {receipts.filter(r => !r.refund_of).map(r => <option key={r.id} value={r.id}>
                      {t('billing_accounts.receipt_refund')} {r.reference}
                    </option>)}
                  </select>
                </label>
                <label>{invoice.currency}
                  <input className="nx-input" required dir="ltr" inputMode="decimal" value={entry.data.amount}
                    onChange={event => entry.setData('amount', event.target.value)} />
                </label>
                {Object.values(entry.errors).map(error => <p role="alert" key={error}>{error}</p>)}
                <button className="nx-btn-primary" type="submit" disabled={entry.processing}>{t('billing_accounts.receipt_save')}</button>
              </form>
            </details>
          </section>
        )}
        <ul className="space-y-2">
          {items.map((item, index) => (
            <li key={index} className="flex flex-wrap justify-between gap-3">
              <span>{t('billing_accounts.invoice_items', { count: item.count })}</span>
              <bdi dir="ltr">{item.adjustments?.gross ?? item.amount} {invoice.currency}</bdi>
            </li>
          ))}
        </ul>
        {items[0]?.adjustments && <>
          <Breakdown terms={items[0].adjustments} ar={i18n.language.startsWith('ar')} currency={invoice.currency} />
          <p>{i18n.language.startsWith('ar') ? 'المجموع الفرعي' : 'Subtotal'} <bdi dir="ltr">{invoice.subtotal} {invoice.currency}</bdi></p>
        </>}
        <p className="flex justify-between gap-3">
          <span>{i18n.language.startsWith('ar') ? 'الضريبة' : 'Tax'} {items[0]?.tax_percent && <bdi dir="ltr">{items[0].tax_percent}%</bdi>}</span>
          <bdi dir="ltr">{invoice.tax} {invoice.currency}</bdi>
        </p>
        <p className="font-semibold">{t('billing_accounts.invoice_total')} <bdi dir="ltr">{invoice.total} {invoice.currency}</bdi></p>
      </section>
    </AppLayout>
  );
}
