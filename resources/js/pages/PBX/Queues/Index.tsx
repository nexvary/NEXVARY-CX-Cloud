import { useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { Plus, Edit, Trash2 } from '@/components/icons/ProductIcon';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Queue {
  id: string;
  name: string;
  strategy: string;
  timeout: number;
  enabled: boolean;
}

interface Props {
  queues: { data: Queue[]; prev_page_url: string | null; next_page_url: string | null };
}

export default function QueuesIndex({ queues }: Props) {
  const { t } = useTranslation();
  const heading = useRef<HTMLHeadingElement>(null);
  const [selected, setSelected] = useState<Queue | null>(null);
  const [deleting, setDeleting] = useState(false);
  const [failed, setFailed] = useState(false);

  async function deleteQueue() {
    if (!selected || deleting) return;
    setDeleting(true);
    setFailed(false);
    try {
      await axios.delete('/pbx/queues/' + selected.id, { headers: { Accept: 'application/json' } });
      setSelected(null);
      const options = { only: ['queues'], onFinish: () => heading.current?.focus() };
      if (queues.data.length === 1 && queues.prev_page_url) {
        router.visit(queues.prev_page_url, { ...options, preserveState: true });
      } else {
        router.reload(options);
      }
    } catch {
      setFailed(true);
    } finally {
      setDeleting(false);
    }
  }

  return (
    <AppLayout title={t('queue_page.title')}>
      <Head title={t('queue_page.title')} />
      <div className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <h1 ref={heading} tabIndex={-1} className="nx-page-title">{t('queue_page.title')}</h1>
        <Link href="/pbx/queues/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {t('queue_page.create')}
        </Link>
      </div>
      <div className="p-4 sm:p-6 nx-animate-in">
        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('queue_page.name')}</th>
                <th>{t('management.queue_strategy_setting')}</th>
                <th>{t('queue_page.timeout')}</th>
                <th>{t('queue_page.status')}</th>
                <th className="text-end pe-4">{t('queue_page.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {queues.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <Users className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {t('queue_page.empty')}
                  </td>
                </tr>
              )}
              {queues.data.map(queue => (
                <tr key={queue.id}>
                  <td className="font-medium text-nx-primary">
                    <Link href={'/pbx/queues/' + queue.id}>{queue.name}</Link>
                  </td>
                  <td className="text-nx-secondary text-sm">{t('queue_page.strategy.' + queue.strategy, { defaultValue: queue.strategy })}</td>
                  <td className="text-nx-secondary text-sm">{queue.timeout}</td>
                  <td>
                    <span className={`nx-badge ${queue.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {t(queue.enabled ? 'queue_page.enabled' : 'queue_page.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={'/pbx/queues/' + queue.id + '/edit'} className="nx-btn-ghost p-1.5"
                        aria-label={t('queue_page.edit_named', { name: queue.name })}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <button type="button" aria-label={t('queue_page.delete_named', { name: queue.name })}
                        onClick={() => { setFailed(false); setSelected(queue); }}
                        className="nx-btn-ghost p-1.5 text-red-400">
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {(queues.prev_page_url || queues.next_page_url) && (
          <nav aria-label={t('queue_page.title')} className="mt-4 flex gap-2">
            {queues.prev_page_url && <Link href={queues.prev_page_url} className="nx-btn-secondary">{t('queue_page.previous')}</Link>}
            {queues.next_page_url && <Link href={queues.next_page_url} className="nx-btn-secondary">{t('queue_page.next')}</Link>}
          </nav>
        )}
      </div>
      {selected && (
        <DestructiveActionDialog title={t('queue_page.delete_named', { name: selected.name })}
          body={t('queue_page.delete_body')} cancelLabel={t('common.cancel')} confirmLabel={t('common.delete')}
          workingLabel={t('queue_page.deleting')} retryLabel={t('queue_page.retry')} working={deleting}
          error={failed ? t('queue_page.delete_failed') : undefined}
          onCancel={() => setSelected(null)} onConfirm={() => void deleteQueue()} />
      )}
    </AppLayout>
  );
}
