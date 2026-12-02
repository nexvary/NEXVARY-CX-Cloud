import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Account } from './Form';

interface Details extends Account { rate_table: { name: string } | null; contact: { name: string } | null }
interface Charge { id: string; amount: string; currency: string; rated_at: string }
interface LedgerEntry { id: string; kind: string; amount: string; currency: string; balance_after: string; created_at: string; reason: string | null }

interface Reconciliation { status: 'uninitialized' | 'balanced' | 'mismatch'; ledger_total: string; legacy_charges: number }

export default function AccountDetails({ account, charges, ledger, reconciliation }: {
  account: Details; charges: Charge[]; ledger: LedgerEntry[]; reconciliation: Reconciliation;
}) {
  const { t, i18n } = useTranslation();
  const adjustment = useForm({ amount: '', reason: '', operation_id: crypto.randomUUID() });
  const time = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium', timeStyle: 'short' });
  const details = [
    [t('billing_accounts.currency'), account.currency],
    [t('billing_accounts.balance'), account.balance],
    [t('billing_accounts.limit'), account.credit_limit ?? '—'],
    [t('billing_accounts.status'), t(account.enabled ? 'billing_accounts.active' : 'billing_accounts.inactive')],
    [t('billing_accounts.rate_table'), account.rate_table?.name ?? t('billing_accounts.unassigned')],
    [t('billing_accounts.contact'), account.contact?.name ?? t('billing_accounts.unassigned')],
  ];
  return (
    <AppLayout title={account.name}>
      <Head title={account.name} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 dir="auto" className="nx-page-title">{account.name}</h1>
        <div className="flex gap-2">
          <Link href="/billing/accounts" className="nx-btn-secondary">{t('billing_accounts.title')}</Link>
          <Link href={`/billing/accounts/${account.id}/edit`} className="nx-btn-primary">{t('billing_accounts.edit')}</Link>
        </div>
      </header>
      <div className="space-y-4 p-6">
        <dl className="nx-card grid max-w-3xl gap-4 p-6 sm:grid-cols-2">
          {details.map(([label, value]) => (
            <div key={label}><dt className="text-sm text-nx-secondary">{label}</dt><dd dir="auto">{value}</dd></div>
          ))}
        </dl>
        <section className="nx-card max-w-3xl space-y-3 p-6">
          <h2 className="font-semibold">{t('billing_accounts.ledger')}</h2>
          <p role={reconciliation.status === 'mismatch' ? 'alert' : 'status'}>
            {t('billing_accounts.reconciliation_' + reconciliation.status)}
          </p>
          {reconciliation.status !== 'uninitialized' && (
            <p>{t('billing_accounts.ledger_total')} <bdi dir="ltr">{reconciliation.ledger_total} {account.currency}</bdi></p>
          )}
          {reconciliation.legacy_charges > 0 && (
            <p>{t('billing_accounts.legacy_charges', { count: reconciliation.legacy_charges })}</p>
          )}
          {ledger.length === 0 && <p>{t('billing_accounts.no_ledger')}</p>}
          <ul className="space-y-2">
            {ledger.map(entry => {
              const kind = ['opening', 'call_debit', 'adjustment'].includes(entry.kind) ? entry.kind : 'other_entry';
              const date = new Date(entry.created_at);
              return (
                <li key={entry.id} className="flex flex-wrap gap-3">
                  <span>{t('billing_accounts.' + kind)}</span>
                  <span dir="ltr">{entry.amount} {entry.currency}</span>
                  <span dir="auto">{t('billing_accounts.balance_after', { balance: entry.balance_after })}</span>
                  {entry.reason && <span dir="auto">{entry.reason}</span>}
                  {Number.isFinite(date.getTime()) && <time dateTime={entry.created_at}>{time.format(date)}</time>}
                </li>
              );
            })}
          </ul>
        </section>
        {reconciliation.status !== 'mismatch' && (
          <form className="nx-card max-w-3xl space-y-3 p-6" onSubmit={event => {
            event.preventDefault();
            adjustment.post(`/billing/accounts/${account.id}/adjustments`, {
              onSuccess: () => adjustment.setData({ amount: '', reason: '', operation_id: crypto.randomUUID() }),
            });
          }}>
            <h2 className="font-semibold">{t('billing_accounts.adjustment')}</h2>
            <label className="grid gap-1">
              {t('billing_accounts.adjustment_amount')}
              <input dir="ltr" required inputMode="decimal" className="nx-input" value={adjustment.data.amount}
                onChange={event => adjustment.setData('amount', event.target.value)} />
              {adjustment.errors.amount && <span role="alert" className="nx-error">{adjustment.errors.amount}</span>}
            </label>
            <label className="grid gap-1">
              {t('billing_accounts.reason')}
              <input dir="auto" required minLength={3} maxLength={255} className="nx-input" value={adjustment.data.reason}
                onChange={event => adjustment.setData('reason', event.target.value)} />
              {adjustment.errors.reason && <span role="alert" className="nx-error">{adjustment.errors.reason}</span>}
            </label>
            <button type="submit" disabled={adjustment.processing} className="nx-btn-primary">
              {t('billing_accounts.post_adjustment')}
            </button>
          </form>
        )}
        <section className="nx-card max-w-3xl space-y-3 p-6">
          <h2 className="font-semibold">{t('billing_accounts.charges')}</h2>
          {charges.length === 0 && <p>{t('billing_accounts.no_charges')}</p>}
          <ul className="space-y-2">
            {charges.map(charge => {
              const date = new Date(charge.rated_at);
              return (
                <li key={charge.id} className="flex flex-wrap gap-3">
                  <span dir="ltr">{charge.amount} {charge.currency}</span>
                  {Number.isFinite(date.getTime()) && <time dateTime={charge.rated_at}>{time.format(date)}</time>}
                </li>
              );
            })}
          </ul>
        </section>
      </div>
    </AppLayout>
  );
}
