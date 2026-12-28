import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export interface Invoice {
  id: string;
  invoice_number: string;
  account: { name: string } | null;
  currency: string;
  total: string;
  status: string;
  period_from: string;
  period_to: string;
}

interface Props {
  adjustments?: Record<string, { discount: string; surcharge: string }>;
  monthly: string[];
  taxRates: Record<string, string>;
  invoices: { data: Invoice[]; prev_page_url: string | null; next_page_url: string | null };
  accounts: { id: string; name: string; currency: string }[];
}

function AccountTax({ account, percent, discount, surcharge, ar }: { account: Props['accounts'][number]; percent: string; discount: string; surcharge: string; ar: boolean }) {
  const form = useForm({ percent, discount, surcharge });
  return (
    <form className="flex flex-wrap items-end gap-3 py-2" onSubmit={event => {
      event.preventDefault();
      form.patch('/billing/accounts/' + account.id + '/invoice-tax', { preserveScroll: true });
    }}>
      <label className="grid gap-1">
        <bdi>{account.name} ({account.currency})</bdi>
        <span>{ar ? 'الضريبة (%)' : 'Tax (%)'}</span>
        <input className="nx-input" type="number" dir="ltr" min="0" max="100" step="0.01" required
          value={form.data.percent} onChange={event => form.setData('percent', event.target.value)} />
      </label>
      {(['discount', 'surcharge'] as const).map(key => (
        <label className="grid gap-1" key={key}>
          {key === 'discount' ? (ar ? 'خصم (%)' : 'Discount (%)') : (ar ? 'رسم إضافي (%)' : 'Surcharge (%)')}
          <input className="nx-input" type="number" dir="ltr" min="0" max="100" step="0.01" required
            value={form.data[key]} onChange={event => form.setData(key, event.target.value)} />
          {form.errors[key] && <span role="alert" className="nx-error">{form.errors[key]}</span>}
        </label>
      ))}
      <button className="nx-btn-secondary" disabled={form.processing || !form.isDirty}>
        {ar ? 'حفظ' : 'Save'}
      </button>
      {form.errors.percent && <span role="alert" className="nx-error">{form.errors.percent}</span>}
    </form>
  );
}

export default function Invoices({ invoices, accounts, monthly, taxRates, adjustments = {} }: Props) {
  const { t, i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  const draft = useForm({ account_id: '', period_from: '', period_to: '' });

  return (
    <AppLayout title={t('billing_accounts.invoices')}>
      <Head title={t('billing_accounts.invoices')} />
      <header className="nx-page-header"><h1 className="nx-page-title">{t('billing_accounts.invoices')}</h1></header>
      <div className="space-y-4 p-6">
        {accounts.length > 0 && <details className="nx-card max-w-3xl p-5">
          <summary>{ar ? 'ضريبة الفاتورة' : 'Invoice tax'}</summary>
          <p>{ar ? 'يُحسب الخصم والرسم كل منهما على رسوم المكالمات قبل الضريبة للمسودات الجديدة فقط.' : 'New drafts only. Discount and surcharge each use gross call charges before tax.'}</p>
          {accounts.map(account => <AccountTax key={account.id + taxRates[account.id] + JSON.stringify(adjustments[account.id])}
            discount={adjustments[account.id]?.discount ?? '0.00'} surcharge={adjustments[account.id]?.surcharge ?? '0.00'}
            account={account} percent={taxRates[account.id] ?? '0.00'} ar={ar} />)}
        </details>}
        {accounts.length > 0 && <details className="nx-card max-w-3xl p-5">
          <summary>{ar ? 'مسودات الفواتير الشهرية' : 'Monthly invoice drafts'}</summary>
          <p>{ar ? 'مسودة للشهر السابق من القيود المسجلة فقط، دون إرسال أو تحصيل.' : 'Draft the previous month from posted charges. No email or collection.'}</p>
          {accounts.map(account => <label key={account.id} className="flex gap-2 py-2">
            <input type="checkbox" checked={monthly.includes(account.id)} onChange={event => {
              if (window.confirm(ar ? 'تغيير إعداد المسودة الشهرية لهذا الحساب؟' : 'Change monthly drafts for this account?')) {
                router.patch('/billing/accounts/' + account.id + '/monthly-drafts', { enabled: event.target.checked }, { preserveScroll: true });
              }
            }} />
            {account.name} ({account.currency})
          </label>)}
        </details>}
        {accounts.length > 0 && (
          <form className="nx-card flex max-w-3xl flex-wrap items-end gap-4 p-6" onSubmit={event => {
            event.preventDefault();
            draft.post('/billing/invoices');
          }}>
            <label className="grid gap-1">
              {t('billing_accounts.name')}
              <select className="nx-input" required value={draft.data.account_id}
                onChange={event => draft.setData('account_id', event.target.value)}>
                <option value="">{t('billing_accounts.choose_account')}</option>
                {accounts.map(account => <option key={account.id} value={account.id}>{account.name} ({account.currency})</option>)}
              </select>
              {draft.errors.account_id && <span role="alert" className="nx-error">{draft.errors.account_id}</span>}
            </label>
            {(['period_from', 'period_to'] as const).map(key => (
              <label className="grid gap-1" key={key}>
                {t('billing_accounts.' + key)}
                <input type="date" dir="ltr" className="nx-input" required value={draft.data[key]}
                  onChange={event => draft.setData(key, event.target.value)} />
                {draft.errors[key] && <span role="alert" className="nx-error">{draft.errors[key]}</span>}
              </label>
            ))}
            <button type="submit" className="nx-btn-primary" disabled={draft.processing}>{t('billing_accounts.create_draft')}</button>
          </form>
        )}
        <section className="nx-card max-w-3xl space-y-3 p-6">
          {invoices.data.length === 0 && <p>{t('billing_accounts.no_invoices')}</p>}
          <ul className="space-y-3">
            {invoices.data.map(invoice => (
              <li className="flex flex-wrap items-center justify-between gap-2" key={invoice.id}>
                <div>
                  <Link className="font-medium underline" href={`/billing/invoices/${invoice.id}`}>{invoice.account?.name ?? invoice.invoice_number}</Link>
                  <p dir="ltr" className="text-sm text-nx-secondary">{invoice.period_from} – {invoice.period_to}</p>
                </div>
                <span>{['draft', 'issued', 'paid', 'overdue', 'cancelled'].includes(invoice.status)
                  ? t('billing_accounts.invoice_' + invoice.status) : invoice.status}</span>
                <span dir="ltr">{invoice.total} {invoice.currency}</span>
              </li>
            ))}
          </ul>
          {(invoices.prev_page_url || invoices.next_page_url) && <div className="flex gap-3">
            {invoices.prev_page_url && <Link href={invoices.prev_page_url}>{t('billing_accounts.previous')}</Link>}
            {invoices.next_page_url && <Link href={invoices.next_page_url}>{t('billing_accounts.next')}</Link>}
          </div>}
        </section>
      </div>
    </AppLayout>
  );
}
