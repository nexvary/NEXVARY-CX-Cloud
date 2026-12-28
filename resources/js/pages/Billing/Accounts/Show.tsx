import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Account } from './Form';

interface Details extends Account { rate_table: { name: string } | null; contact: { name: string } | null }
interface Charge { id: string; amount: string; currency: string; rated_at: string }
interface LedgerEntry { refund_of: string | null; reverses_id: string | null; id: string; kind: string; amount: string; currency: string; balance_after: string; created_at: string; reason: string | null }

interface Extension { id: string; number: string }
interface Reconciliation { status: 'uninitialized' | 'balanced' | 'mismatch'; ledger_total: string; legacy_charges: number }

interface Budget { depletion_days: string | null; status: 'within' | 'prepaid' | 'credit' | 'daily' | 'monthly' | 'disabled'; daily_spend: string; weekly_spend: string; monthly_spend: string; reserved: string; timezone: string }

export default function AccountDetails({ account, alerts = [], charges, ledger, reconciliation, budget, extensions, assigned_extensions }: {
  alerts?: { kind: 'low' | 'spike'; observed: string; threshold: string; created_at: string }[];
  account: Details; charges: Charge[]; ledger: LedgerEntry[]; reconciliation: Reconciliation; budget: Budget;
  extensions: Extension[]; assigned_extensions: Extension[];
}) {
  const { t, i18n } = useTranslation();
  const assignment = useForm({ extension_id: '', assigned: true });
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
          <Link href={`/billing/accounts/${account.id}/statement`} className="nx-btn-secondary">{t('statement.title')}</Link>
          <Link href="/billing/accounts" className="nx-btn-secondary">{t('billing_accounts.title')}</Link>
          <Link href={`/billing/accounts/${account.id}/edit`} className="nx-btn-primary">{t('billing_accounts.edit')}</Link>
        </div>
      </header>
      <div className="space-y-4 p-6">
        {alerts.map(alert => (
          <section key={alert.kind} role="alert" className="nx-card max-w-3xl border-s-4 border-amber-500 p-4">
            <strong>{alert.kind === 'low'
              ? (i18n.language.startsWith('ar') ? 'انخفاض الرصيد' : 'Low balance')
              : (i18n.language.startsWith('ar') ? 'ارتفاع تكلفة المكالمات خلال ساعة' : 'High hourly call spend')}</strong>
            <p>{i18n.language.startsWith('ar') ? 'عند التنبيه' : 'At trigger'} <bdi>{alert.observed} {account.currency}</bdi>
              {' · '}{i18n.language.startsWith('ar') ? 'الحد' : 'Threshold'} <bdi>{alert.threshold} {account.currency}</bdi></p>
          </section>
        ))}
        <dl className="nx-card grid max-w-3xl gap-4 p-6 sm:grid-cols-2">
          {details.map(([label, value]) => (
            <div key={label}><dt className="text-sm text-nx-secondary">{label}</dt><dd dir="auto">{value}</dd></div>
          ))}
        </dl>
        <section className="nx-card max-w-3xl space-y-2 p-6">
          <h2 className="font-semibold">{t('billing_accounts.budget')}</h2>
          <p role="status">{t('billing_accounts.budget_' + budget.status)}</p>
          <dl className="grid gap-3 sm:grid-cols-2">
            <div><dt>{t('billing_accounts.daily_limit')}</dt><dd><bdi dir="ltr">{account.daily_limit === null ? '—' : `${account.daily_limit} ${account.currency}`}</bdi></dd></div>
            <div><dt>{t('billing_accounts.monthly_limit')}</dt><dd><bdi dir="ltr">{account.monthly_limit === null ? '—' : `${account.monthly_limit} ${account.currency}`}</bdi></dd></div>
            <div><dt>{t('billing_accounts.daily_spend')}</dt><dd><bdi dir="ltr">{budget.daily_spend} {account.currency}</bdi></dd></div>
            <div><dt>{t('billing_accounts.weekly_spend')}</dt><dd><bdi dir="ltr">{budget.weekly_spend} {account.currency}</bdi></dd></div>
            <div><dt>{t('billing_accounts.monthly_spend')}</dt><dd><bdi dir="ltr">{budget.monthly_spend} {account.currency}</bdi></dd></div>
            <div><dt>{t('billing_accounts.reserved')}</dt><dd><bdi dir="ltr">{budget.reserved} {account.currency}</bdi></dd></div>
            <div>
              <dt>{i18n.language.startsWith('ar') ? 'الأيام المتوقعة لنفاد المتاح حسب آخر 7 أيام مكتملة' : 'Estimated days of funds left based on the last 7 complete days'}</dt>
              <dd><bdi>{budget.depletion_days ?? (i18n.language.startsWith('ar') ? 'لا يتوفر تقدير' : 'No estimate')}</bdi></dd>
            </div>
            <div><dt>{t('billing_accounts.billing_timezone')}</dt><dd><bdi dir="ltr">{budget.timezone}</bdi></dd></div>
          </dl>
        </section>
        <section className="nx-card max-w-3xl space-y-3 p-6">
          <h2 className="font-semibold">{t('billing_accounts.extensions')}</h2>
          {assigned_extensions.length === 0 && <p>{t('billing_accounts.no_extensions')}</p>}
          <ul className="space-y-2">
            {assigned_extensions.map(extension => (
              <li key={extension.id} className="flex items-center justify-between">
                <bdi dir="ltr">{extension.number}</bdi>
                <button type="button" className="nx-btn-secondary" onClick={() => {
                  router.patch(`/billing/accounts/${account.id}/extensions`, { extension_id: extension.id, assigned: false });
                }}>{t('billing_accounts.unassign')}</button>
              </li>
            ))}
          </ul>
          {account.enabled && (
            <form className="flex flex-wrap items-end gap-3" onSubmit={event => {
              event.preventDefault();
              assignment.patch(`/billing/accounts/${account.id}/extensions`, { onSuccess: () => assignment.reset() });
            }}>
              <label className="grid gap-1">
                {t('billing_accounts.extension')}
                <select dir="ltr" className="nx-input" required value={assignment.data.extension_id}
                  onChange={event => assignment.setData('extension_id', event.target.value)}>
                  <option value="">{t('billing_accounts.choose_extension')}</option>
                  {extensions.filter(extension => !assigned_extensions.some(item => item.id === extension.id))
                    .map(extension => <option key={extension.id} value={extension.id}>{extension.number}</option>)}
                </select>
              </label>
              <button type="submit" className="nx-btn-primary" disabled={!assignment.data.extension_id || assignment.processing}>
                {t('billing_accounts.assign')}
              </button>
              {assignment.errors.extension_id && <p role="alert" className="nx-error">{assignment.errors.extension_id}</p>}
            </form>
          )}
        </section>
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
              const kind = entry.refund_of ? 'usage_credit' : ['opening', 'call_debit', 'adjustment', 'reversal'].includes(entry.kind) ? entry.kind : 'other_entry';
              const date = new Date(entry.created_at);
              return (
                <li key={entry.id} className="flex flex-wrap gap-3">
                  <span>{t('billing_accounts.' + kind)}</span>
                  <span dir="ltr">{entry.amount} {entry.currency}</span>
                  <span dir="auto">{t('billing_accounts.balance_after', { balance: entry.balance_after })}</span>
                  {entry.kind === 'call_debit' && entry.amount.startsWith('-') && reconciliation.status === 'balanced' &&
                    <RefundUsage account={account.id} entry={entry} />}
                  {entry.refund_of && <bdi dir="ltr">{entry.refund_of}</bdi>}
                  {entry.kind === 'adjustment' && !entry.refund_of && reconciliation.status === 'balanced' &&
                    !ledger.some(row => row.reverses_id === entry.id) &&
                    <ReverseAdjustment account={account.id} entry={entry} />}
                  {entry.reverses_id && <bdi dir="ltr">{entry.reverses_id}</bdi>}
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

function ReverseAdjustment({ account, entry }: { account: string; entry: LedgerEntry }) {
  const { t } = useTranslation();
  const form = useForm({ reason: '', operation_id: crypto.randomUUID() });
  return (
    <details>
      <summary>{t('billing_accounts.reverse')}</summary>
      <form className="space-y-2" onSubmit={event => {
        event.preventDefault();
        form.post(`/billing/accounts/${account}/adjustments/${entry.id}/reverse`);
      }}>
        <label>{t('billing_accounts.reversal_reason')}
          <input className="nx-input" dir="auto" required minLength={3} maxLength={255}
            value={form.data.reason} onChange={event => form.setData('reason', event.target.value)} />
        </label>
        {form.errors.reason && <p role="alert">{form.errors.reason}</p>}
        <button className="nx-btn-primary" type="submit" disabled={form.processing}>
          {t('billing_accounts.reverse')} <bdi dir="ltr">{entry.amount} {entry.currency}</bdi>
        </button>
      </form>
    </details>
  );
}

function RefundUsage({ account, entry }: { account: string; entry: LedgerEntry }) {
  const { t } = useTranslation();
  const form = useForm({ amount: '', reason: '', operation_id: crypto.randomUUID() });
  return (
    <details>
      <summary>{t('billing_accounts.usage_credit')}</summary>
      <form className="space-y-2" onSubmit={event => {
        event.preventDefault();
        form.post(`/billing/accounts/${account}/usage/${entry.id}/refund`, {
          onSuccess: () => form.setData({ amount: '', reason: '', operation_id: crypto.randomUUID() }),
        });
      }}>
        <p>{t('billing_accounts.credit_scope')}</p>
        <bdi dir="ltr">{entry.id}</bdi>
        <label>{t('billing_accounts.credit_amount')} {entry.currency}
          <input className="nx-input" dir="ltr" inputMode="decimal" required value={form.data.amount}
            onChange={event => form.setData('amount', event.target.value)} />
        </label>
        {form.errors.amount && <p role="alert">{form.errors.amount}</p>}
        <label>{t('billing_accounts.credit_reason')}
          <input className="nx-input" dir="auto" required minLength={3} maxLength={255}
            value={form.data.reason} onChange={event => form.setData('reason', event.target.value)} />
        </label>
        {form.errors.reason && <p role="alert">{form.errors.reason}</p>}
        <button type="submit" className="nx-btn-primary" disabled={form.processing}>
          {t('billing_accounts.usage_credit')}
        </button>
      </form>
    </details>
  );
}
