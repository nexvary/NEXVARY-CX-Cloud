import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Table {
  id: string; name: string; currency: string; description: string | null; enabled: boolean;
  rates: { id: string; prefix: string; description: string | null; billing_increment: number; minimum_duration: number; connection_fee: string; rate_per_minute: string; enabled: boolean }[];
}

export default function RateTableShow({ table, can_manage, archives = [] }: { archives?: { id: string; actor_id: string; imported_at: string; first_enabled_at: string | null; sha256: string }[]; table: Table; can_manage: boolean }) {
  const { t, i18n } = useTranslation();

  const form = useForm<{ csv: File | null }>({ csv: null });
  const schedule = table.rates.length > 0;
  const url = `/billing/rates/${table.id}/csv`;
  return (
    <AppLayout title={table.name}>
      <Head title={table.name} />
      <header className="nx-page-header">
        <Link href="/billing/rates">{t('rate_tables.title')}</Link>
        <h1 className="nx-page-title">{table.name}</h1>
        <p>{table.currency} · {t(table.enabled ? 'rate_tables.enabled' : 'rate_tables.disabled')}</p>
        {table.description && <p>{table.description}</p>}
      </header>
      {can_manage && <section className="nx-card m-6 space-y-3 p-4">
        {archives.map(row => <details key={row.id}>
          <summary>{i18n.language.startsWith('ar') ? 'نسخة الاستيراد الأصلية' : 'Original import'} · {row.imported_at}</summary>
          <p>{i18n.language.startsWith('ar') ? 'أول تفعيل' : 'First activation'} · {row.first_enabled_at ?? '—'}</p>
          <p>{i18n.language.startsWith('ar') ? 'المستورد' : 'Imported by'} · <bdi>{row.actor_id}</bdi></p>
          <a className="break-all underline" href={'/billing/tariff-archives/' + row.id} download>CSV · SHA256 · {row.sha256}</a>
          <Link method="post" as="button" className="nx-btn-ghost" href={'/billing/tariff-archives/' + row.id + '/restore'}>
            {i18n.language.startsWith('ar') ? 'استعادة في مسودة جديدة' : 'Restore as new draft'}
          </Link>
        </details>)}
        <a href={url} download className="nx-btn-ghost">{t('rate_tables.export_base')}</a>
        {schedule && <a href={url + '?schedule=1'} download className="nx-btn-ghost">{t('rate_tables.export_windows')}</a>}
        {!table.enabled && <form onSubmit={event => {
          event.preventDefault();
          form.post(schedule ? url + '?schedule=1' : url);
        }}>
          <label>{t(schedule ? 'rate_tables.windows_hint' : 'rate_tables.import_hint')}
            <input type="file" accept=".csv,text/csv" required onChange={event => form.setData('csv', event.target.files?.[0] ?? null)} />
          </label>
          {form.errors.csv && <p role="alert">{form.errors.csv}</p>}
          <button type="submit" disabled={!form.data.csv || form.processing} className="nx-btn-primary">{t(schedule ? 'rate_tables.import_windows' : 'rate_tables.import_base')}</button>
        </form>}
      </section>}
      <div className="nx-card m-6 overflow-auto">
        <table className="nx-table">
          <thead><tr>
            <th>{t('rate_tables.prefix')}</th>
            <th>{t('rate_tables.destination')}</th>
            <th>{t('rate_tables.per_minute')}</th>
            <th>{t('rate_tables.fee')}</th>
            <th>{t('rate_tables.units')}</th>
            <th>{t('rate_tables.status')}</th>
          </tr></thead>
          <tbody>{table.rates.map(rate => <tr key={rate.id}>
            <td dir="ltr">{rate.prefix}</td><td>{rate.description}</td><td>{rate.rate_per_minute}</td>
            <td>{rate.connection_fee}</td><td dir="ltr">{rate.minimum_duration}/{rate.billing_increment}</td>
            <td>{t(rate.enabled ? 'rate_tables.enabled' : 'rate_tables.disabled')}</td>
          </tr>)}</tbody>
        </table>
      </div>
    </AppLayout>
  );
}
