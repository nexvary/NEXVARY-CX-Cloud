import { useEffect, useRef, useState, type FC } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { Plus, Server, RefreshCw, Trash2, Edit } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Trunk {
  id: string;
  name: string;
  provider: string;
  username: string;
  sip_host: string;
  sip_port: number;
  register: boolean;
  enabled: boolean;
  created_at: string;
}

interface Props {
  trunks: {
    data: Trunk[];
    current_page: number;
    last_page: number;
    total: number;
  };
}

interface ReconnectResult {
  status: string;
  reachability?: 'UP' | 'DOWN' | null;
}

const TrunksIndex: FC<Props> = ({ trunks }) => {
  const { t } = useTranslation();
  const [reloading, setReloading] = useState(false);
  const [feedback, setFeedback] = useState<{ failed: boolean; text: string }>();

  const deleteDialog = useRef<HTMLDialogElement>(null);
  const heading = useRef<HTMLHeadingElement>(null);
  const [pending, setPending] = useState<Trunk>();
  const [deleting, setDeleting] = useState(false);
  const [deleteFailed, setDeleteFailed] = useState(false);

  useEffect(() => {
    const dialog = deleteDialog.current;
    if (pending && dialog && !dialog.open) {
      dialog.showModal();
    }
  }, [pending]);

  const closeDelete = () => {
    deleteDialog.current?.close();
  };

  const handleDelete = async () => {
    if (!pending || deleting) return;
    setDeleting(true);
    setDeleteFailed(false);
    try {
      await axios.delete(`/pbx/trunks/${pending.id}`, { headers: { Accept: 'application/json' } });
      closeDelete();
      setFeedback({ failed: false, text: t('messages.trunk_deleted') });
      router.reload({ only: ['trunks'], onFinish: () => heading.current?.focus() });
    } catch {
      setDeleteFailed(true);
    } finally {
      setDeleting(false);
    }
  };

  const handleReload = async (trunk: Trunk) => {
    setReloading(true);
    setFeedback(undefined);
    try {
      const { data } = await axios.post<ReconnectResult>(`/pbx/trunks/${trunk.id}/reload`, {}, {
        headers: { Accept: 'application/json' },
      });
      const state = [data.status, data.reachability].filter(Boolean).join(' / ');
      setFeedback({ failed: false, text: t('messages.trunk_reconnect_accepted', { name: trunk.name, state }) });
    } catch (error) {
      const data = axios.isAxiosError<ReconnectResult>(error) ? error.response?.data : undefined;
      const state = [data?.status, data?.reachability].filter(Boolean).join(' / ');
      const text = state
        ? t('messages.trunk_reconnect_failed_state', { name: trunk.name, state })
        : t('messages.trunk_reconnect_failed', { name: trunk.name });
      setFeedback({ failed: true, text });
    } finally {
      setReloading(false);
    }
  };

  return (
    <AppLayout title={t('nav.trunks')}>
      <Head title={t('nav.trunks')} />

      <div className="nx-page-header flex flex-wrap items-start justify-between gap-3 sm:items-center">
        <div>
          <h1 ref={heading} tabIndex={-1} className="nx-page-title">{t('nav.trunks')}</h1>
          <p className="nx-page-subtitle">{t('trunk_list.subtitle')}</p>
        </div>
        <Link href="/pbx/trunks/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" />
          {t('trunk_list.add')}
        </Link>
      </div>

      <div className="p-6 nx-animate-in">
        {feedback && (
          <p role={feedback.failed ? 'alert' : 'status'} className={`mb-4 text-sm ${feedback.failed ? 'text-red-400' : 'text-nx-secondary'}`}>
            {feedback.text}
          </p>
        )}
        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('trunk_list.name_provider')}</th>
                <th>{t('trunk_list.server')}</th>
                <th>{t('trunk_list.username')}</th>
                <th>{t('trunk_list.register')}</th>
                <th>{t('trunk_list.status')}</th>
                <th className="text-end pe-4">{t('trunk_list.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {trunks.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="text-center py-12 text-nx-muted">
                    <Server className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    <p>{t('trunk_list.empty')}</p>
                    <Link href="/pbx/trunks/create" className="nx-btn-primary mt-4 inline-flex">
                      <Plus className="w-4 h-4" /> {t('trunk_list.add')}
                    </Link>
                  </td>
                </tr>
              )}
              {trunks.data.map(trunk => (
                <tr key={trunk.id}>
                  <td>
                    <Link href={`/pbx/trunks/${trunk.id}`} className="font-medium text-nx-primary underline underline-offset-2">
                      {trunk.name}
                    </Link>
                    <div className="text-xs text-nx-muted mt-0.5">{trunk.provider}</div>
                  </td>
                  <td className="font-mono text-sm">
                    {trunk.sip_host}:{trunk.sip_port}
                  </td>
                  <td className="font-mono text-sm text-nx-secondary">{trunk.username}</td>
                  <td>
                    <span className={`nx-badge ${trunk.register ? 'nx-badge-green' : 'nx-badge-gray'}`}>
                      {t(trunk.register ? 'trunk_list.yes' : 'trunk_list.no')}
                    </span>
                  </td>
                  <td>
                    <span className={`nx-badge ${trunk.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      <span className={`nx-dot me-1.5 ${trunk.enabled ? 'nx-dot-green' : 'nx-dot-red'}`} />
                      {trunk.enabled ? t('extensions.enabled') : t('extensions.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <button
                        onClick={() => handleReload(trunk)}
                        disabled={reloading || !trunk.enabled}
                        className="nx-btn-ghost p-1.5"
                        title={t('messages.trunk_reconnect')}
                        aria-label={t('messages.trunk_reconnect')}
                      >
                        <RefreshCw className="w-3.5 h-3.5" />
                      </button>
                      <Link
                        href={`/pbx/trunks/${trunk.id}/edit`}
                        className="nx-btn-ghost p-1.5"
                        title={t('trunk_list.edit')}
                        aria-label={t('trunk_list.edit')}
                      >
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <button
                        onClick={() => setPending(trunk)}
                        className="nx-btn-ghost p-1.5 text-red-400 hover:text-red-300"
                        title={t('trunk_list.delete')}
                        aria-label={t('trunk_list.delete')}
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          {trunks.last_page > 1 && (
            <div className="px-4 py-3 border-t border-nx flex items-center justify-between text-sm text-nx-muted">
              <span>{t('trunk_list.total', { count: trunks.total })}</span>
              <span>{t('trunk_list.page', { current: trunks.current_page, total: trunks.last_page })}</span>
            </div>
          )}
        </div>
      </div>
      <dialog
        ref={deleteDialog}
        aria-labelledby="trunk-delete-title"
        aria-describedby="trunk-delete-description"
        className="nx-card m-auto w-[calc(100%-2rem)] max-w-md p-5 text-nx-primary backdrop:bg-black/60"
        onCancel={(event) => {
          if (deleting) event.preventDefault();
        }}
        onClose={() => {
          setPending(undefined);
          setDeleteFailed(false);
        }}
      >
        <h2 id="trunk-delete-title" className="text-lg font-semibold">{t('trunk_list.delete_title')}</h2>
        <p id="trunk-delete-description" className="mt-2 text-sm text-nx-secondary">
          {t('trunk_list.delete_description', { name: pending?.name })}
        </p>
        {deleteFailed && <p role="alert" className="mt-3 text-sm text-nx-primary">{t('trunk_list.delete_failed')}</p>}
        <div className="mt-5 flex flex-wrap justify-end gap-2">
          <button type="button" onClick={closeDelete} disabled={deleting} className="nx-btn-ghost">{t('trunk_list.cancel')}</button>
          <button type="button" onClick={handleDelete} disabled={deleting} className="nx-btn-primary">
            {t(deleting ? 'trunk_list.deleting' : deleteFailed ? 'trunk_list.retry' : 'trunk_list.delete')}
          </button>
        </div>
      </dialog>
    </AppLayout>
  );
};

export default TrunksIndex;
