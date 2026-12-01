import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Table {
  name: string; currency: string; description: string | null; enabled: boolean;
  rates: { id: string; prefix: string; destination_name: string; rate_per_minute: string; enabled: boolean }[];
}

export default function RateTableShow({ table }: { table: Table }) {
  const { t } = useTranslation();

  return (
    <AppLayout title={table.name}>
      <Head title={table.name} />
      <header className="nx-page-header">
        <Link href="/billing/rates">{t('rate_tables.title')}</Link>
        <h1 className="nx-page-title">{table.name}</h1>
        <p>{table.currency} · {t(table.enabled ? 'rate_tables.enabled' : 'rate_tables.disabled')}</p>
        {table.description && <p>{table.description}</p>}
      </header>
      <div className="nx-card m-6 overflow-auto">
        <table className="nx-table">
          <thead><tr>
            <th>{t('rate_tables.prefix')}</th>
            <th>{t('rate_tables.destination')}</th>
            <th>{t('rate_tables.per_minute')}</th>
            <th>{t('rate_tables.status')}</th>
          </tr></thead>
          <tbody>{table.rates.map(rate => <tr key={rate.id}>
            <td dir="ltr">{rate.prefix}</td><td>{rate.destination_name}</td><td>{rate.rate_per_minute}</td>
            <td>{t(rate.enabled ? 'rate_tables.enabled' : 'rate_tables.disabled')}</td>
          </tr>)}</tbody>
        </table>
      </div>
    </AppLayout>
  );
}
