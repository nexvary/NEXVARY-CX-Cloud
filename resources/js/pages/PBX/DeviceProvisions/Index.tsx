import React, { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import { Smartphone, Copy } from 'lucide-react';
import { Plus, Edit, Trash2, RefreshCw } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Extension { id: string; number: string; description: string | null; }
interface DeviceProvision {
  id: string; mac_address: string | null; device_type: string; enabled: boolean;
  last_provisioned_at: string | null; extension: Extension | null;
}
interface Props { provisions: DeviceProvision[]; provisionToken: string | null; }

const DeviceProvisionsIndex: React.FC<Props> = ({ provisions, provisionToken }) => {
  const { t, i18n } = useTranslation();
  const [rotatedToken, setRotatedToken] = useState<{ id: string; token: string } | null>(null);
  const [pending, setPending] = useState<{ id: string; action: 'delete' | 'rotate' } | null>(null);
  const [working, setWorking] = useState(false);
  const [failed, setFailed] = useState(false);
  const heading = useRef<HTMLHeadingElement>(null);
  const token = rotatedToken?.token ?? provisionToken;

  const selectAction = (id: string, action: 'delete' | 'rotate') => {
    setFailed(false);
    setPending({ id, action });
  };

  const applyAction = async () => {
    if (!pending || working) return;
    const path = '/pbx/device-provisions/' + pending.id;
    setWorking(true);
    setFailed(false);
    try {
      if (pending.action === 'rotate') {
        const { data } = await axios.post<{ token: string }>(path + '/regenerate-token', {});
        setRotatedToken({ id: pending.id, token: data.token });
        requestAnimationFrame(() => heading.current?.focus());
      } else {
        await axios.delete(path, { headers: { Accept: 'application/json' } });
        setRotatedToken(previous => previous?.id === pending.id ? null : previous);
        router.reload({ only: ['provisions', 'provisionToken'], onFinish: () => heading.current?.focus() });
      }
      setPending(null);
    } catch {
      setFailed(true);
    } finally {
      setWorking(false);
    }
  };

  return (
    <AppLayout title={t("device_provision_list.title")}>
      <Head title={t("device_provision_list.title")} />
      {token && (
        <div className="mx-6 mt-6 p-4 rounded-lg border border-green-500/40 bg-green-500/10">
          <p className="text-sm font-medium text-green-400 mb-1">{t('device_provision_list.one_time_url')}</p>
          <div className="flex items-center gap-2">
            <code className="flex-1 font-mono text-xs bg-black/30 rounded px-3 py-2 text-nx-primary break-all">
              {`${window.location.origin}/provision/${token}`}
            </code>
            <button onClick={() => navigator.clipboard?.writeText(`${window.location.origin}/provision/${token}`)}
              className="nx-btn-ghost p-2" title={t('device_provision_list.copy')}>
              <Copy className="w-4 h-4" />
            </button>
          </div>
        </div>
      )}
      <div className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 ref={heading} tabIndex={-1} className="nx-page-title">{t("device_provision_list.title")}</h1>
          <p className="nx-page-subtitle">{t("device_provision_list.subtitle")}</p>
        </div>
        <Link href="/pbx/device-provisions/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {t('device_provision_list.add')}
        </Link>
      </div>
      <div className="p-6 nx-animate-in">
        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('device_provision_list.mac')}</th><th>{t('device_provision_list.type')}</th><th>{t('device_provision_list.extension')}</th>
                <th>{t('device_provision_list.last_provisioned')}</th><th>{t('device_provision_list.status')}</th><th className="text-end pe-4">{t('device_provision_list.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {provisions.length === 0 && (
                <tr>
                  <td colSpan={6} className="text-center py-12 text-nx-muted">
                    <Smartphone className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    <p>{t('device_provision_list.empty')}</p>
                    <Link href="/pbx/device-provisions/create" className="nx-btn-primary mt-4 inline-flex">
                      <Plus className="w-4 h-4" /> {t('device_provision_list.add_first')}
                    </Link>
                  </td>
                </tr>
              )}
              {provisions.map(p => (
                <tr key={p.id}>
                  <td className="font-mono text-sm">{p.mac_address ?? '—'}</td>
                  <td><span className="nx-badge nx-badge-blue capitalize">{p.device_type}</span></td>
                  <td className="text-sm">
                    {p.extension
                      ? <span className="font-mono" style={{ color: 'var(--nx-green)' }}>{p.extension.number}</span>
                      : <span className="text-nx-muted">—</span>}
                  </td>
                  <td className="text-sm text-nx-muted">
                    {p.last_provisioned_at ? new Date(p.last_provisioned_at).toLocaleString(i18n.language) : t('device_provision_list.never')}
                  </td>
                  <td>
                    <span className={`nx-badge ${p.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      <span className={`nx-dot me-1.5 ${p.enabled ? 'nx-dot-green' : 'nx-dot-red'}`} />
                      {t(p.enabled ? 'common.enabled' : 'common.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <button type="button" aria-label={t('device_provision_list.rotate_title')} onClick={() => selectAction(p.id, 'rotate')} className="nx-btn-ghost p-1.5">
                        <RefreshCw className="w-3.5 h-3.5" />
                      </button>
                      <Link aria-label={t("common.edit")} href={`/pbx/device-provisions/${p.id}/edit`} className="nx-btn-ghost p-1.5">
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <button type="button" aria-label={t('device_provision_list.delete_title')} onClick={() => selectAction(p.id, 'delete')} className="nx-btn-ghost p-1.5 text-red-400 hover:text-red-300">
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
      {pending && (
        <DestructiveActionDialog title={t('device_provision_list.' + pending.action + '_title')}
          body={t('device_provision_list.' + pending.action + '_body')}
          cancelLabel={t('common.cancel')}
          confirmLabel={t(pending.action === 'delete' ? 'common.delete' : 'device_provision_list.rotate_title')}
          workingLabel={t('device_provision_list.working')} retryLabel={t('device_provision_list.retry')}
          working={working} error={failed ? t('device_provision_list.failed') : undefined}
          onCancel={() => setPending(null)} onConfirm={() => void applyAction()} />
      )}
    </AppLayout>
  );
};
export default DeviceProvisionsIndex;
