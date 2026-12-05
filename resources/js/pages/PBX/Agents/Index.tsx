import { Head, Link, router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Agent {
  id: string;
  name: string;
  status: 'available' | 'unavailable' | 'on_break';
  skill_level: number;
  enabled: boolean;
  extension?: { number: string; description: string | null };
}

interface Props { agents: { data: Agent[]; current_page: number; last_page: number } }

const statusColor = (s: string) =>
  s === 'available' ? 'bg-green-500/20 text-green-400' :
  s === 'on_break' ? 'bg-yellow-500/20 text-yellow-300' : 'bg-gray-500/20 text-gray-400';

export default function AgentsIndex({ agents }: Props) {
  const { t } = useTranslation();
  const [statuses, setStatuses] = useState<Record<string, Agent['status']>>({});
  const [pending, setPending] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);

  const [selected, setSelected] = useState<Agent | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [deleteFailed, setDeleteFailed] = useState(false);
  const [deleted, setDeleted] = useState(false);
  const heading = useRef<HTMLHeadingElement>(null);

  const deleteAgent = async () => {
    if (!selected || deleting) return;
    setDeleting(true);
    setDeleteFailed(false);
    try {
      await axios.delete('/pbx/agents/' + selected.id, { headers: { Accept: 'application/json' } });
      setSelected(null);
      setDeleted(true);
      router.reload({ only: ['agents'], onFinish: () => heading.current?.focus() });
    } catch {
      setDeleteFailed(true);
    } finally {
      setDeleting(false);
    }
  };

  const setStatus = async (id: string, status: Agent['status']) => {
    setPending(id);
    setFailed(false);
    try {
      const { data } = await axios.post<{ status: Agent['status'] }>(`/pbx/agents/${id}/set-status`, { status });
      setStatuses(previous => ({ ...previous, [id]: data.status }));
    } catch {
      setFailed(true);
    } finally {
      setPending(null);
    }
  };

  return (
    <AppLayout>
      <Head title={t('agents_page.title')} />
      <div className="p-6 max-w-5xl mx-auto space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h1 ref={heading} tabIndex={-1} className="text-xl font-semibold text-nx-primary">{t('agents_page.title')}</h1>
          <Link href="/pbx/agents/create" className="nx-btn-primary text-sm px-4 py-2">
            {t('agents_page.add')}
          </Link>
        </div>

        {deleted && <p role="status" className="text-sm text-nx-primary">{t('agents_page.deleted')}</p>}
        {failed && <p role="alert" className="text-sm text-nx-primary">{t('agents_page.status_failed')}</p>}
        {agents.data.length === 0 ? (
          <p className="text-gray-400 text-sm">{t('agents_page.empty')}</p>
        ) : (
          <div className="nx-card overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-white/5 text-gray-400 text-xs uppercase">
                <tr>
                  <th className="px-4 py-3 text-start">{t('agents_page.name')}</th>
                  <th className="px-4 py-3 text-start">{t('agents_page.extension')}</th>
                  <th className="px-4 py-3 text-start">{t('agents_page.status')}</th>
                  <th className="px-4 py-3 text-start">{t('agents_page.skill')}</th>
                  <th className="px-4 py-3"/>
                </tr>
              </thead>
              <tbody className="divide-y divide-white/5">
                {agents.data.map(a => (
                  <tr key={a.id} className="hover:bg-white/5">
                    <td className="px-4 py-3 text-white">{a.name}</td>
                    <td className="px-4 py-3 text-gray-300 font-mono">
                      {a.extension ? `${a.extension.number}${a.extension.description ? ` — ${a.extension.description}` : ''}` : '—'}
                    </td>
                    <td className="px-4 py-3">
                      <select
                        value={statuses[a.id] ?? a.status}
                        disabled={pending !== null}
                        aria-label={t('agents_page.agent_status', { name: a.name })}
                        onChange={e => void setStatus(a.id, e.target.value as Agent['status'])}
                        className={`text-xs px-2 py-1 rounded font-medium border-0 cursor-pointer ${statusColor(statuses[a.id] ?? a.status)}`}
                        style={{background: 'transparent'}}
                      >
                        <option value="available">{t('agents_page.available')}</option>
                        <option value="unavailable">{t('agents_page.unavailable')}</option>
                        <option value="on_break">{t('agents_page.on_break')}</option>
                      </select>
                    </td>
                    <td className="px-4 py-3 text-gray-300">{a.skill_level}</td>
                    <td className="px-4 py-3 text-end whitespace-nowrap">
                      <Link href={`/pbx/agents/${a.id}/edit`} className="me-3 text-blue-400 text-xs">{t('agents_page.edit')}</Link>
                      <button type="button" onClick={() => {
                        setDeleteFailed(false);
                        setDeleted(false);
                        setSelected(a);
                      }} aria-label={t('agents_page.delete_prompt', { name: a.name })} className="text-red-400 text-xs">{t('agents_page.delete')}</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
      {selected && (
        <DestructiveActionDialog title={t('agents_page.delete_title')}
          body={t('agents_page.delete_prompt', { name: selected.name })}
          cancelLabel={t('common.cancel')} confirmLabel={t('agents_page.delete')}
          workingLabel={t('agents_page.deleting')} retryLabel={t('agents_page.delete_retry')} working={deleting}
          error={deleteFailed ? t('agents_page.delete_failed') : undefined}
          onCancel={() => setSelected(null)} onConfirm={() => void deleteAgent()} />
      )}
    </AppLayout>
  );
}
