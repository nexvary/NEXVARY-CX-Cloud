import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export interface Account {
  id: string;
  name: string;
  currency: string;
  type: string;
  balance: string;
  credit_limit: string | null;
  monthly_limit: string | null;
  daily_limit: string | null;
  rate_table_id: string | null;
  contact_id: string | null;
  enabled: boolean;
}

interface Option { id: string; name: string }
interface Rate extends Option { currency: string }

export default function AccountForm({ account, rates, contacts, defaultTariffs = {} }: { defaultTariffs?: Record<string, string>; account: Account | null; rates: Rate[]; contacts: Option[] }) {
  const { t } = useTranslation();
  const title = t(account ? 'billing_accounts.edit' : 'billing_accounts.new');
  const form = useForm({
    name: account?.name ?? '', currency: account?.currency ?? 'USD', credit_limit: account?.credit_limit ?? '',
    monthly_limit: account?.monthly_limit ?? '', daily_limit: account?.daily_limit ?? '', rate_table_id: account ? account.rate_table_id ?? '' : defaultTariffs.USD ?? '', contact_id: account?.contact_id ?? '', type: account?.type ?? 'postpaid',
    enabled: account?.enabled ?? true,
  });
  const choices = rates.filter(rate => rate.currency === form.data.currency);

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <form className="nx-card m-6 max-w-2xl space-y-4 p-6" onSubmit={event => {
        event.preventDefault();
        if (account) form.patch(`/billing/accounts/${account.id}`);
        else form.post('/billing/accounts');
      }}>
        <label className="grid gap-1">
          {t('billing_accounts.name')}
          <input dir="auto" className="nx-input" required maxLength={255} value={form.data.name}
            onChange={event => form.setData('name', event.target.value)} />
          {form.errors.name && <span role="alert" className="nx-error">{form.errors.name}</span>}
        </label>
        <div className="grid gap-4 sm:grid-cols-2">
          <label className="grid gap-1">
            {t('billing_accounts.currency')}
            <input dir="ltr" className="nx-input" required minLength={3} maxLength={3} value={form.data.currency}
              onChange={event => {
                const currency = event.target.value.toUpperCase();
                form.setData(values => ({ ...values, currency, rate_table_id: account ? '' : defaultTariffs[currency] ?? '' }));
              }} />
            {form.errors.currency && <span role="alert" className="nx-error">{form.errors.currency}</span>}
          </label>
          <label className="grid gap-1">
            {t('billing_accounts.limit')}
            <input dir="ltr" className="nx-input" inputMode="decimal" value={form.data.credit_limit}
              onChange={event => form.setData('credit_limit', event.target.value)} />
            {form.errors.credit_limit && <span role="alert" className="nx-error">{form.errors.credit_limit}</span>}
          </label>
        </div>
        <div className="grid gap-1">
          <label htmlFor="billing-daily-limit">{t('billing_accounts.daily_limit')}</label>
          <input id="billing-daily-limit" dir="ltr" className="nx-input" inputMode="decimal" value={form.data.daily_limit}
            aria-invalid={Boolean(form.errors.daily_limit)} aria-describedby={form.errors.daily_limit ? 'billing-daily-limit-error' : undefined}
            onChange={event => form.setData('daily_limit', event.target.value)} />
          {form.errors.daily_limit && <span id="billing-daily-limit-error" role="alert" className="nx-error">{form.errors.daily_limit}</span>}
        </div>
        <div className="grid gap-1">
          <label htmlFor="billing-monthly-limit">{t('billing_accounts.monthly_limit')}</label>
          <input id="billing-monthly-limit" dir="ltr" className="nx-input" inputMode="decimal" value={form.data.monthly_limit}
            aria-invalid={Boolean(form.errors.monthly_limit)} aria-describedby={form.errors.monthly_limit ? 'billing-monthly-limit-error' : undefined}
            onChange={event => form.setData('monthly_limit', event.target.value)} />
          {form.errors.monthly_limit && <span id="billing-monthly-limit-error" role="alert" className="nx-error">{form.errors.monthly_limit}</span>}
        </div>
        {!account && (
          <label className="grid gap-1">
            {t('billing_accounts.type')}
            <select className="nx-input" value={form.data.type} onChange={event => form.setData('type', event.target.value)}>
              <option value="postpaid">{t('billing_accounts.postpaid')}</option>
              <option value="prepaid">{t('billing_accounts.prepaid')}</option>
            </select>
            {form.errors.type && <span role="alert" className="nx-error">{form.errors.type}</span>}
          </label>
        )}
        <label className="grid gap-1">
          {t('billing_accounts.rate_table')}
          <select className="nx-input" value={form.data.rate_table_id} onChange={event => form.setData('rate_table_id', event.target.value)}>
            <option value="">{t('billing_accounts.unassigned')}</option>
            {form.data.rate_table_id && !choices.some(rate => rate.id === form.data.rate_table_id) && (
              <option value={form.data.rate_table_id}>{t('billing_accounts.unavailable')}</option>
            )}
            {choices.map(rate => <option key={rate.id} value={rate.id}>{rate.name}</option>)}
          </select>
          {form.errors.rate_table_id && <span role="alert" className="nx-error">{form.errors.rate_table_id}</span>}
        </label>
        <label className="grid gap-1">
          {t('billing_accounts.contact')}
          <select className="nx-input" value={form.data.contact_id} onChange={event => form.setData('contact_id', event.target.value)}>
            <option value="">{t('billing_accounts.unassigned')}</option>
            {contacts.map(contact => <option key={contact.id} value={contact.id}>{contact.name}</option>)}
          </select>
          {form.errors.contact_id && <span role="alert" className="nx-error">{form.errors.contact_id}</span>}
        </label>
        <label className="flex items-center gap-2">
          <input type="checkbox" checked={form.data.enabled} onChange={event => form.setData('enabled', event.target.checked)} />
          {t('billing_accounts.active')}
        </label>
        <div className="flex gap-3">
          <button type="submit" disabled={form.processing} className="nx-btn-primary">{t('billing_accounts.save')}</button>
          <Link href="/billing/accounts" className="nx-btn-ghost">{t('billing_accounts.cancel')}</Link>
        </div>
      </form>
    </AppLayout>
  );
}
