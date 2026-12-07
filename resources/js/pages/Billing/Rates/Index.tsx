import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { BarChart3 } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface RateTable {
  id: string;
  name: string;
  currency: string;
  description: string | null;
  enabled: boolean;
  rates_count: number;
}

interface Props {
  tables: { data: RateTable[]; total: number };
  can_manage: boolean;
}

const RatesIndex: React.FC<Props> = ({ tables, can_manage }) => {
  const { t: translate } = useTranslation();

  return (
    <AppLayout title={translate('rate_tables.title')}>
      <Head title={translate('rate_tables.title')} />
      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">{translate('rate_tables.title')}</h1>
        </div>
        {can_manage && <Link href="/billing/rates/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {translate('rate_tables.create')}
        </Link>}
      </div>
      <div className="p-6 nx-animate-in">
        <div className="nx-card overflow-hidden">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{translate('rate_tables.name')}</th>
                <th>{translate('rate_tables.currency')}</th>
                <th>{translate('rate_tables.rates')}</th>
                <th>{translate('rate_tables.status')}</th>
                <th className="text-end pe-4">{translate('rate_tables.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {tables.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <BarChart3 className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {translate('rate_tables.empty')}
                  </td>
                </tr>
              )}
              {tables.data.map(t => (
                <tr key={t.id}>
                  <td className="font-medium text-nx-primary"><Link href={`/billing/rates/${t.id}`}>{t.name}</Link></td>
                  <td className="font-mono text-nx-secondary">{t.currency}</td>
                  <td className="text-nx-secondary">{translate('rate_tables.rate_count', { count: t.rates_count })}</td>
                  <td>
                    <span className={`nx-badge ${t.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {translate(t.enabled ? 'rate_tables.enabled' : 'rate_tables.disabled')}
                    </span>
                  </td>
                  <td>
                    {can_manage && <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={`/billing/rates/${t.id}/edit`} aria-label={translate('rate_tables.edit')} className="nx-btn-ghost p-1.5">
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <ResourceDeleteAction url={`/billing/rates/${t.id}`} subject={t.name} iconOnly />
                    </div>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
};

export default RatesIndex;
