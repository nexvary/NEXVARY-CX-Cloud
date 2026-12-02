import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Account } from './Form';

interface Details extends Account { rate_table: { name: string } | null; contact: { name: string } | null }
interface Charge { id: string; amount: string; currency: string; rated_at: string }

export default function AccountDetails({ account, charges }: { account: Details; charges: Charge[] }) {
  const { t, i18n } = useTranslation();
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
