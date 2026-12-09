import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import AppLayout from '@/layouts/AppLayout';

interface Person { id: string; name: string }

interface Props {
  ticket: {
    id: string; subject: string; description: string; status: string; priority: string;
    contact: Person | null; assignee: Person | null;
  };
  replies: {
    data: { id: string; body: string; internal: boolean; created_at: string; user: Person | null }[];
    prev_page_url: string | null; next_page_url: string | null;
  };
  assignees: Person[];
  can_manage: boolean;
  status_options: string[];
}

export default function TicketShow({ ticket, replies, assignees, can_manage, status_options }: Props) {
  const { t, i18n } = useTranslation();
  const url = `/crm/tickets/${ticket.id}`;
  const status = useForm({ status: '' });
  const assignment = useForm({ user_id: ticket.assignee?.id ?? '' });
  const reply = useForm({ body: '', internal: false });
  const valueLabel = (value: string) => t(`tickets.values.${value}`, { defaultValue: value });

  return (
    <AppLayout title={ticket.subject}>
      <Head title={ticket.subject} />
      <header className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <div>
          <Link href="/crm/tickets" className="nx-btn-ghost">{t('tickets.title')}</Link>
          <h1 className="nx-page-title break-words">{ticket.subject}</h1>
        </div>
        <Link href={`${url}/edit`} className="nx-btn-ghost">{t('tickets.edit')}</Link>
      </header>
      <div className="m-6 max-w-4xl space-y-4">
        <section className="nx-card space-y-4 p-6">
          <p className="whitespace-pre-wrap break-words">{ticket.description}</p>
          <dl className="grid grid-cols-2 gap-3 text-sm">
            <div><dt>{t('tickets.status')}</dt><dd>{valueLabel(ticket.status)}</dd></div>
            <div><dt>{t('tickets.priority')}</dt><dd>{valueLabel(ticket.priority)}</dd></div>
            <div><dt>{t('tickets.contact')}</dt><dd>{ticket.contact?.name ?? t('tickets.no_contact')}</dd></div>
            <div><dt>{t('tickets.assignee')}</dt><dd>{ticket.assignee?.name ?? t('tickets.unassigned')}</dd></div>
          </dl>
          {status_options.length > 0 && (
            <form className="flex flex-wrap items-end gap-2" onSubmit={event => {
              event.preventDefault();
              status.patch(`${url}/status`, { preserveScroll: true, onSuccess: () => status.reset() });
            }}>
              <label className="grid gap-1">
                {t('tickets.change_status')}
                <select className="nx-input" required value={status.data.status}
                  onChange={event => status.setData('status', event.target.value)}>
                  <option value="">{t('tickets.choose_status')}</option>
                  {status_options.map(option => <option key={option} value={option}>{valueLabel(option)}</option>)}
                </select>
                {status.errors.status && <span className="nx-error">{status.errors.status}</span>}
              </label>
              <button type="submit" className="nx-btn-primary" disabled={status.processing}>{t('tickets.save_status')}</button>
            </form>
          )}
          {can_manage && (
            <>
              <form className="flex flex-wrap items-end gap-2" onSubmit={event => {
                event.preventDefault();
                assignment.patch(`${url}/assign`, { preserveScroll: true });
              }}>
                <label className="grid gap-1">
                  {t('tickets.assignee')}
                  <select className="nx-input" value={assignment.data.user_id}
                    onChange={event => assignment.setData('user_id', event.target.value)}>
                    <option value="">{t('tickets.unassigned')}</option>
                    {assignees.map(person => <option value={person.id} key={person.id}>{person.name}</option>)}
                  </select>
                  {assignment.errors.user_id && <span className="nx-error">{assignment.errors.user_id}</span>}
                </label>
                <button type="submit" className="nx-btn-primary" disabled={assignment.processing}>{t('tickets.assign')}</button>
              </form>
              <ResourceDeleteAction url={url} subject={ticket.subject} title={t('tickets.archive')}
                body={t('tickets.confirm_archive')} confirmLabel={t('tickets.archive')} afterDelete="/crm/tickets" />
            </>
          )}
        </section>
        <section className="nx-card space-y-4 p-6">
          <h2 className="font-semibold">{t('tickets.replies')}</h2>
          {replies.data.map(item => (
            <article className="rounded border border-[var(--nx-border)] p-3" key={item.id}>
              <p className="text-sm text-nx-muted">
                {item.user?.name ?? t('tickets.author_unavailable')} · {new Date(item.created_at).toLocaleString(i18n.language)}
                {item.internal && <span className="ms-2 nx-badge nx-badge-gray">{t('tickets.internal')}</span>}
              </p>
              <p className="whitespace-pre-wrap break-words">{item.body}</p>
            </article>
          ))}
          {(replies.prev_page_url || replies.next_page_url) && (
            <nav className="flex gap-3" aria-label={t('tickets.replies')}>
              {replies.prev_page_url && <Link href={replies.prev_page_url}>{t('tickets.previous')}</Link>}
              {replies.next_page_url && <Link href={replies.next_page_url}>{t('tickets.next')}</Link>}
            </nav>
          )}
          <form className="space-y-3" onSubmit={event => {
            event.preventDefault();
            reply.post(`${url}/replies`, { preserveScroll: true, onSuccess: () => reply.reset() });
          }}>
            <label className="grid gap-1">
              {t('tickets.reply')}
              <textarea className="nx-input" required maxLength={10000} rows={3} value={reply.data.body}
                onChange={event => reply.setData('body', event.target.value)} />
              {reply.errors.body && <span className="nx-error">{reply.errors.body}</span>}
            </label>
            {can_manage && (
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={reply.data.internal} onChange={event => reply.setData('internal', event.target.checked)} />
                {t('tickets.internal')}
              </label>
            )}
            <button type="submit" className="nx-btn-primary" disabled={reply.processing}>{t('tickets.send_reply')}</button>
          </form>
        </section>
      </div>
    </AppLayout>
  );
}
