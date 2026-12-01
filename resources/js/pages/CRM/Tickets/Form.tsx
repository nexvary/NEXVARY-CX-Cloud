import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Option { id: string; name: string }

interface Props {
  ticket: { id: string; subject: string; description: string; priority: string; contact: Option | null } | null;
  contacts: Option[];
  priorities: string[];
}

export default function TicketForm({ ticket, contacts, priorities }: Props) {
  const { t } = useTranslation();
  const title = t(ticket ? 'tickets.edit' : 'tickets.new');
  const form = useForm({
    subject: ticket?.subject ?? '',
    description: ticket?.description ?? '',
    priority: ticket?.priority === 'medium' ? 'normal' : ticket?.priority ?? 'normal',
    contact_id: ticket?.contact?.id ?? '',
  });

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <form className="nx-card m-6 max-w-2xl space-y-4 p-6" onSubmit={event => {
        event.preventDefault();
        if (ticket) form.patch(`/crm/tickets/${ticket.id}`);
        else form.post('/crm/tickets');
      }}>
        <label className="grid gap-1">
          {t('tickets.subject')}
          <input className="nx-input" required maxLength={255} value={form.data.subject}
            onChange={event => form.setData('subject', event.target.value)} />
          {form.errors.subject && <span className="nx-error">{form.errors.subject}</span>}
        </label>
        <label className="grid gap-1">
          {t('tickets.description')}
          <textarea className="nx-input" required maxLength={10000} rows={6} value={form.data.description}
            onChange={event => form.setData('description', event.target.value)} />
          {form.errors.description && <span className="nx-error">{form.errors.description}</span>}
        </label>
        <label className="grid gap-1">
          {t('tickets.priority')}
          <select className="nx-input" value={form.data.priority}
            onChange={event => form.setData('priority', event.target.value)}>
            {priorities.map(priority => <option key={priority} value={priority}>{t(`tickets.values.${priority}`)}</option>)}
          </select>
          {form.errors.priority && <span className="nx-error">{form.errors.priority}</span>}
        </label>
        <label className="grid gap-1">
          {t('tickets.contact')}
          <select className="nx-input" value={form.data.contact_id}
            onChange={event => form.setData('contact_id', event.target.value)}>
            <option value="">{t('tickets.no_contact')}</option>
            {contacts.map(contact => <option key={contact.id} value={contact.id}>{contact.name}</option>)}
          </select>
          {form.errors.contact_id && <span className="nx-error">{form.errors.contact_id}</span>}
        </label>
        <div className="flex items-center gap-3">
          <button type="submit" className="nx-btn-primary" disabled={form.processing}>{t('tickets.save')}</button>
          <Link href={ticket ? `/crm/tickets/${ticket.id}` : '/crm/tickets'} className="nx-btn-ghost">
            {t('tickets.cancel')}
          </Link>
        </div>
      </form>
    </AppLayout>
  );
}
