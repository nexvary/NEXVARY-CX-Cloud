import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Plus, Users, Edit, Trash2, Search, Phone, Mail } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';

interface Contact {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  company: string | null;
  enabled: boolean;
}

interface Props {
  contacts: { data: Contact[]; total: number; current_page: number; last_page: number; prev_page_url: string | null; next_page_url: string | null };
  filters: { search?: string };
}

const ContactsIndex: React.FC<Props> = ({ contacts, filters }) => {
  const { t } = useTranslation();
  const { data, setData } = useForm({ search: filters.search ?? '' });
  const upload = useForm({ file: null as File | null });
  const [importing, setImporting] = useState(false);

  function importContacts(event: React.FormEvent) {
    event.preventDefault();
    if (!upload.data.file) return;
    upload.post('/crm/contacts/import', { forceFormData: true, onSuccess: () => {
      upload.reset();
      setImporting(false);
    } });
  }

  const handleSearch = (e: React.FormEvent) => {
    e.preventDefault();
    router.get('/crm/contacts', { search: data.search } as Record<string, string>, { preserveState: true });
  };

  const handleDelete = (id: string, name: string) => {
    if (!confirm(t('contacts.delete_confirm', { name }))) return;
    router.delete(`/crm/contacts/${id}`);
  };

  return (
    <AppLayout title={t('contacts.title')}>
      <Head title={t('contacts.title')} />

      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">{t('contacts.title')}</h1>
          <p className="nx-page-subtitle">{t('contacts.count', { count: contacts.total })}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <a href="/crm/contacts/export" className="nx-btn-secondary">{t('contacts.export')}</a>
          <button type="button" className="nx-btn-secondary" aria-expanded={importing} aria-controls="contact-import"
            onClick={() => setImporting(open => !open)}>{t('contacts.import')}</button>
          <Link href="/crm/contacts/create" className="nx-btn-primary">
            <Plus className="w-4 h-4" aria-hidden="true" />
            {t('contacts.new')}
          </Link>
        </div>
      </div>

      <div className="p-6 space-y-4 nx-animate-in">
        {importing && <form id="contact-import" className="nx-card max-w-xl space-y-3 p-4" onSubmit={importContacts}>
          <label htmlFor="contact-csv" className="nx-label">{t('contacts.csv_file')}</label>
          <input id="contact-csv" className="nx-input" type="file" accept=".csv,text/csv" required
            aria-describedby="contact-csv-help" onChange={event => upload.setData('file', event.target.files?.[0] ?? null)} />
          <p id="contact-csv-help" className="text-sm text-nx-secondary">{t('contacts.import_help')}</p>
          {upload.errors.file && <p role="alert" className="nx-error">{upload.errors.file}</p>}
          <button type="submit" className="nx-btn-primary" disabled={upload.processing || !upload.data.file}>{t('contacts.upload')}</button>
        </form>}
        <form onSubmit={handleSearch} className="flex gap-3">
          <div className="relative flex-1">
            <Search className="absolute start-3 top-1/2 -translate-y-1/2 w-4 h-4 text-nx-muted" />
            <input
              className="nx-input ps-9"
              value={data.search}
              onChange={e => setData('search', e.target.value)}
              aria-label={t('contacts.search')}
              placeholder={t('contacts.search_placeholder')}
            />
          </div>
          <button type="submit" className="nx-btn-secondary">{t('contacts.search')}</button>
        </form>

        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('contacts.name')}</th>
                <th>{t('contacts.info')}</th>
                <th>{t('contacts.company')}</th>
                <th>{t('contacts.status')}</th>
                <th className="text-end pe-4">{t('contacts.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {contacts.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <Users className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {t('contacts.empty')}
                  </td>
                </tr>
              )}
              {contacts.data.map(c => (
                <tr key={c.id}>
                  <td>
                    <Link href={`/crm/contacts/${c.id}`} className="font-medium text-nx-primary hover:text-green-400 transition-colors">
                      {c.name}
                    </Link>
                  </td>
                  <td>
                    <div className="space-y-0.5">
                      {c.phone && (
                        <div className="flex items-center gap-1.5 text-xs text-nx-secondary">
                          <Phone className="w-3 h-3" />
                          <span className="font-mono">{c.phone}</span>
                        </div>
                      )}
                      {c.email && (
                        <div className="flex items-center gap-1.5 text-xs text-nx-secondary">
                          <Mail className="w-3 h-3" />
                          {c.email}
                        </div>
                      )}
                    </div>
                  </td>
                  <td className="text-nx-secondary text-sm">{c.company ?? '—'}</td>
                  <td>
                    <span className={`nx-badge ${c.enabled ? 'nx-badge-green' : 'nx-badge-gray'}`}>
                      {t(c.enabled ? 'contacts.active' : 'contacts.inactive')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={`/crm/contacts/${c.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('contacts.edit')}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <button
                        type="button" aria-label={t('contacts.delete')}
                        onClick={() => handleDelete(c.id, c.name)}
                        className="nx-btn-ghost p-1.5 text-red-400 hover:text-red-300"
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {contacts.last_page > 1 && (
            <div className="px-4 py-3 border-t border-nx text-xs text-nx-muted flex justify-between">
              <span>{t('contacts.page', { page: contacts.current_page, total: contacts.last_page })}</span>
              <div className="flex gap-3">
                {contacts.prev_page_url && <Link href={contacts.prev_page_url}>{t('contacts.previous')}</Link>}
                {contacts.next_page_url && <Link href={contacts.next_page_url}>{t('contacts.next')}</Link>}
              </div>
            </div>
          )}
        </div>
      </div>
    </AppLayout>
  );
};

export default ContactsIndex;
