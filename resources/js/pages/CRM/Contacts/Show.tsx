import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export interface Contact {
  id: string;
  name: string;
  email: string | null;
  phone: string | null;
  company: string | null;
  notes: string | null;
  tags: string[] | null;
  enabled: boolean;
}

interface Details extends Contact {
  tickets: { id: string; subject: string; status: string }[];
  sms_conversations: { id: string; contact_number: string }[];
}

export default function ContactDetails({ contact }: { contact: Details }) {
  const { t } = useTranslation();
  return (
    <AppLayout title={contact.name}>
      <Head title={contact.name} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 dir="auto" className="nx-page-title">{contact.name}</h1>
        <div className="flex gap-2">
          <Link href="/crm/contacts" className="nx-btn-secondary">{t('contacts.title')}</Link>
          <Link href={`/crm/contacts/${contact.id}/edit`} className="nx-btn-primary">{t('contacts.edit')}</Link>
        </div>
      </header>
      <div className="space-y-4 p-6">
        <section className="nx-card max-w-3xl p-6">
          <dl className="grid gap-4 sm:grid-cols-2">
            {(['email', 'phone', 'company'] as const).map(key => contact[key] && (
              <div key={key}>
                <dt className="text-sm text-nx-secondary">{t(`contacts.${key}`)}</dt>
                <dd dir={key === 'company' ? 'auto' : 'ltr'} className="break-words">{contact[key]}</dd>
              </div>
            ))}
            <div>
              <dt className="text-sm text-nx-secondary">{t('contacts.status')}</dt>
              <dd>{t(contact.enabled ? 'contacts.active' : 'contacts.inactive')}</dd>
            </div>
            {Boolean(contact.tags?.length) && (
              <div>
                <dt className="text-sm text-nx-secondary">{t('contacts.tags')}</dt>
                <dd dir="auto">{contact.tags?.join(', ')}</dd>
              </div>
            )}
            {contact.notes && (
              <div className="sm:col-span-2">
                <dt className="text-sm text-nx-secondary">{t('contacts.notes')}</dt>
                <dd dir="auto" className="whitespace-pre-wrap break-words">{contact.notes}</dd>
              </div>
            )}
          </dl>
        </section>
        <section className="nx-card max-w-3xl space-y-3 p-6">
          <h2 className="font-semibold">{t('contacts.activity')}</h2>
          {!contact.tickets.length && !contact.sms_conversations.length && <p>{t('contacts.no_activity')}</p>}
          {contact.tickets.length > 0 && (
            <div>
              <h3 className="text-sm text-nx-secondary">{t('contacts.tickets')}</h3>
              <ul>
                {contact.tickets.map(ticket => (
                  <li key={ticket.id}>
                    <Link dir="auto" href={`/crm/tickets/${ticket.id}`} className="underline">
                      {ticket.subject}
                    </Link>
                  </li>
                ))}
              </ul>
            </div>
          )}
          {contact.sms_conversations.length > 0 && (
            <div>
              <h3 className="text-sm text-nx-secondary">{t('contacts.messages')}</h3>
              <ul>
                {contact.sms_conversations.map(thread => (
                  <li key={thread.id}>
                    <Link dir="ltr" href={`/sms/${thread.id}`} className="underline">{thread.contact_number}</Link>
                  </li>
                ))}
              </ul>
            </div>
          )}
        </section>
      </div>
    </AppLayout>
  );
}
