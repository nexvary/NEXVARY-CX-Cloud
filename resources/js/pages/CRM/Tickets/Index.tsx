import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Ticket } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface TicketItem {
  id: string;
  subject: string;
  status: string;
  priority: string;
  contact?: { name: string } | null;
  assignee?: { name: string } | null;
  created_at: string;
}

interface Props {
  tickets: { data: TicketItem[]; total: number; prev_page_url: string | null; next_page_url: string | null };
  filters: { status: string | null };
}

const statusBadge = (s: string) => {
  const map: Record<string, string> = {
    open: 'nx-badge-red',
    pending: 'nx-badge-yellow',
    in_progress: 'nx-badge-yellow',
    resolved: 'nx-badge-green',
    closed: 'nx-badge-gray',
  };
  return map[s] ?? 'nx-badge-gray';
};

const priorityBadge = (p: string) => {
  const map: Record<string, string> = {
    urgent: 'nx-badge-red',
    high: 'nx-badge-yellow',
    medium: 'nx-badge-blue',
    normal: 'nx-badge-blue',
    low: 'nx-badge-gray',
  };
  return map[p] ?? 'nx-badge-gray';
};

const TicketsIndex: React.FC<Props> = ({ tickets, filters }) => {
  const { t: translate, i18n } = useTranslation();
  const statuses = ['all', 'open', 'in_progress', 'resolved', 'closed'];

  return (
    <AppLayout title={translate('tickets.title')}>
      <Head title={translate('tickets.title')} />

      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">{translate('tickets.title')}</h1>
          <p className="nx-page-subtitle">{translate('tickets.count', { count: tickets.total })}</p>
        </div>
        <Link href="/crm/tickets/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" />
          {translate('tickets.new')}
        </Link>
      </div>

      <div className="p-6 space-y-4 nx-animate-in">
        {/* Status filter tabs */}
        <div className="flex items-center gap-1 p-1 rounded-xl" style={{ background: 'var(--nx-bg-elevated)' }}>
          {statuses.map(s => (
            <button
              key={s}
              onClick={() =>
                router.get('/crm/tickets', s !== 'all' ? { status: s } : {}, { preserveState: true })
              }
              className={`px-3 py-1.5 rounded-lg text-sm font-medium capitalize transition-all ${
                (filters.status === s) || (!filters.status && s === 'all')
                  ? 'text-black'
                  : 'text-nx-secondary hover:text-nx-primary'
              }`}
              style={
                (filters.status === s) || (!filters.status && s === 'all')
                  ? { background: 'var(--nx-green)', color: '#000' }
                  : {}
              }
            >
              {translate(`tickets.values.${s}`)}
            </button>
          ))}
        </div>

        <div className="nx-card overflow-hidden">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{translate('tickets.subject')}</th>
                <th>{translate('tickets.contact')}</th>
                <th>{translate('tickets.assignee')}</th>
                <th>{translate('tickets.priority')}</th>
                <th>{translate('tickets.status')}</th>
                <th>{translate('tickets.created_at')}</th>
                <th className="text-end pe-4">{translate('tickets.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {tickets.data.length === 0 && (
                <tr>
                  <td colSpan={7} className="text-center py-12 text-nx-muted">
                    <Ticket className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {translate('tickets.empty')}
                  </td>
                </tr>
              )}
              {tickets.data.map(t => (
                <tr key={t.id}>
                  <td>
                    <Link href={`/crm/tickets/${t.id}`} className="font-medium text-nx-primary hover:text-green-400 transition-colors truncate block max-w-xs">
                      {t.subject}
                    </Link>
                  </td>
                  <td className="text-nx-secondary text-sm">{t.contact?.name ?? '—'}</td>
                  <td className="text-nx-secondary text-sm">{t.assignee?.name ?? translate('tickets.unassigned')}</td>
                  <td><span className={`nx-badge ${priorityBadge(t.priority)}`}>{translate(`tickets.values.${t.priority}`, { defaultValue: t.priority })}</span></td>
                  <td><span className={`nx-badge ${statusBadge(t.status)}`}>{translate(`tickets.values.${t.status}`, { defaultValue: t.status })}</span></td>
                  <td className="text-xs text-nx-muted">{new Date(t.created_at).toLocaleString(i18n.language)}</td>
                  <td>
                    <div className="flex items-center justify-end pe-2">
                      <Link href={`/crm/tickets/${t.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={translate('tickets.edit')}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {(tickets.prev_page_url || tickets.next_page_url) && (
          <nav className="flex gap-3" aria-label={translate('tickets.title')}>
            {tickets.prev_page_url && <Link href={tickets.prev_page_url}>{translate('tickets.previous')}</Link>}
            {tickets.next_page_url && <Link href={tickets.next_page_url}>{translate('tickets.next')}</Link>}
          </nav>
        )}
      </div>
    </AppLayout>
  );
};

export default TicketsIndex;
