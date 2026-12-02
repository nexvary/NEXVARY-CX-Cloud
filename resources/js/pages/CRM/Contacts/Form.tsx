import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import type { Contact } from './Show';

export default function ContactForm({ contact }: { contact: Contact | null }) {
  const { t } = useTranslation();
  const title = t(contact ? 'contacts.edit' : 'contacts.new');
  const form = useForm({
    name: contact?.name ?? '',
    email: contact?.email ?? '',
    phone: contact?.phone ?? '',
    company: contact?.company ?? '',
    notes: contact?.notes ?? '',
    tags: Object.values(contact?.tags ?? []).filter(tag => typeof tag === 'string').join(', '),
    enabled: contact?.enabled ?? true,
  });

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <form className="nx-card m-6 max-w-2xl space-y-4 p-6" onSubmit={event => {
        event.preventDefault();
        form.transform(values => ({
          ...values,
          tags: [...new Set(values.tags.split(',').map(tag => tag.trim()).filter(Boolean))],
        }));
        if (contact) form.patch(`/crm/contacts/${contact.id}`);
        else form.post('/crm/contacts');
      }}>
        {([
          { name: 'name', type: 'text', maxLength: 255 },
          { name: 'email', type: 'email', maxLength: 255 },
          { name: 'phone', type: 'tel', maxLength: 30 },
          { name: 'company', type: 'text', maxLength: 255 },
        ] as const).map(field => (
          <label key={field.name} className="grid gap-1">
            {t(`contacts.${field.name}`)}
            <input className="nx-input" type={field.type} maxLength={field.maxLength}
              required={field.name === 'name'} dir={field.type === 'text' ? 'auto' : 'ltr'}
              value={form.data[field.name]} onChange={event => form.setData(field.name, event.target.value)} />
            {form.errors[field.name] && <span role="alert" className="nx-error">{form.errors[field.name]}</span>}
          </label>
        ))}
        <label className="grid gap-1">
          {t('contacts.notes')}
          <textarea dir="auto" className="nx-input" rows={4} maxLength={10000} value={form.data.notes}
            onChange={event => form.setData('notes', event.target.value)} />
          {form.errors.notes && <span role="alert" className="nx-error">{form.errors.notes}</span>}
        </label>
        <label className="grid gap-1">
          {t('contacts.tags')}
          <input dir="auto" className="nx-input" value={form.data.tags}
            onChange={event => form.setData('tags', event.target.value)} />
          <span className="text-sm text-nx-secondary">{t('contacts.tags_help')}</span>
          {Object.entries(form.errors).filter(([field]) => field === 'tags' || field.startsWith('tags.')).map(([field, error]) => (
            <span key={field} role="alert" className="nx-error">{error}</span>
          ))}
        </label>
        <label className="flex items-center gap-2">
          <input type="checkbox" checked={form.data.enabled}
            onChange={event => form.setData('enabled', event.target.checked)} />
          {t('contacts.enabled')}
        </label>
        <div className="flex items-center gap-3">
          <button type="submit" className="nx-btn-primary" disabled={form.processing}>{t('contacts.save')}</button>
          <Link href={contact ? `/crm/contacts/${contact.id}` : '/crm/contacts'} className="nx-btn-ghost">
            {t('contacts.cancel')}
          </Link>
        </div>
      </form>
    </AppLayout>
  );
}
