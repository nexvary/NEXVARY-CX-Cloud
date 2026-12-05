import React from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Plus, CreditCard, Edit, Trash2 } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';
import type { Account } from './Form';

interface Props {
  accounts: { data: Account[]; total: number; prev_page_url: string | null; next_page_url: string | null };
}

const AccountsIndex: React.FC<Props> = ({ accounts }) => {
  const { t } = useTranslation();
  const errors = usePage().props.errors;
  const handleDelete = (id: string, name: string) => {
    if (!confirm(t('billing_accounts.delete_confirm', { name }))) return;
    router.delete(`/billing/accounts/${id}`);
  };

  return (
    <AppLayout title={t('billing_accounts.title')}>
      <Head title={t('billing_accounts.title')} />
      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">{t('billing_accounts.title')}</h1>
        </div>
        <Link href="/billing/accounts/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" aria-hidden="true" /> {t('billing_accounts.new')}
        </Link>
      </div>
      <div className="p-6 nx-animate-in">
        {errors.account && <p role="alert" className="nx-error">{errors.account}</p>}
        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('billing_accounts.name')}</th>
                <th>{t('billing_accounts.currency')}</th>
                <th>{t('billing_accounts.balance')}</th>
                <th>{t('billing_accounts.status')}</th>
                <th className="text-end pe-4">{t('billing_accounts.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {accounts.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <CreditCard className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {t('billing_accounts.empty')}
                  </td>
                </tr>
              )}
              {accounts.data.map(a => (
                <tr key={a.id}>
                  <td><Link className="font-medium text-nx-primary underline" href={`/billing/accounts/${a.id}`}>{a.name}</Link></td>
                  <td className="text-nx-secondary font-mono">{a.currency}</td>
                  <td dir="ltr" className="font-mono text-nx-primary">{a.balance}</td>
                  <td>
                    <span className={`nx-badge ${a.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {t(a.enabled ? 'billing_accounts.active' : 'billing_accounts.inactive')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={`/billing/accounts/${a.id}/edit`} aria-label={t('billing_accounts.edit')} className="nx-btn-ghost p-1.5">
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <button type="button" aria-label={t('billing_accounts.delete')} onClick={() => handleDelete(a.id, a.name)} className="nx-btn-ghost p-1.5 text-red-400">
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {(accounts.prev_page_url || accounts.next_page_url) && <div className="flex gap-4 border-t border-nx p-3">
            {accounts.prev_page_url && <Link href={accounts.prev_page_url}>{t('billing_accounts.previous')}</Link>}
            {accounts.next_page_url && <Link href={accounts.next_page_url}>{t('billing_accounts.next')}</Link>}
          </div>}
        </div>
      </div>
    </AppLayout>
  );
};

export default AccountsIndex;
