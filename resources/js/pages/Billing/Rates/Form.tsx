import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Table { id: string; name: string; currency: string; description: string | null; enabled: boolean }

export default function RateTableForm({ table }: { table: Table | null }) {
  const { t } = useTranslation();
  const title = t(table ? 'rate_tables.edit' : 'rate_tables.create');
  const form = useForm({
    name: table?.name ?? '',
    currency: table?.currency ?? '',
    description: table?.description ?? '',
    enabled: table?.enabled ?? true,
  });

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <form className="nx-card m-6 max-w-2xl space-y-4 p-6" onSubmit={event => {
        event.preventDefault();
        if (table) form.patch(`/billing/rates/${table.id}`);
        else form.post('/billing/rates');
      }}>
        <label className="grid gap-1">
          {t('rate_tables.name')}
          <input className="nx-input" required maxLength={255} value={form.data.name}
            onChange={event => form.setData('name', event.target.value)} />
          {form.errors.name && <span className="nx-error">{form.errors.name}</span>}
        </label>
        <label className="grid gap-1">
          {t('rate_tables.currency')}
          <input className="nx-input" dir="ltr" required minLength={3} maxLength={3} value={form.data.currency}
            onChange={event => form.setData('currency', event.target.value.toUpperCase())} />
          {form.errors.currency && <span className="nx-error">{form.errors.currency}</span>}
        </label>
        <label className="grid gap-1">
          {t('rate_tables.description')}
          <textarea className="nx-input" value={form.data.description}
            onChange={event => form.setData('description', event.target.value)} />
          {form.errors.description && <span className="nx-error">{form.errors.description}</span>}
        </label>
        {table && <label className="flex items-center gap-2">
          <input type="checkbox" checked={form.data.enabled} onChange={event => form.setData('enabled', event.target.checked)} />
          {t('rate_tables.enabled')}
        </label>}
        <div className="flex gap-3">
          <button type="submit" className="nx-btn-primary" disabled={form.processing}>{t('rate_tables.save')}</button>
          <Link className="nx-btn-ghost" href="/billing/rates">{t('rate_tables.cancel')}</Link>
        </div>
      </form>
    </AppLayout>
  );
}
