import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Plus, Hash, Edit, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Did {
  id: string; number: string; description?: string;
  sms_enabled: boolean; voice_enabled: boolean; enabled: boolean;
}
interface Props { dids: { data: Did[]; prev_page_url: string | null; next_page_url: string | null } }

const DidsIndex: React.FC<Props> = ({ dids }) => {
  const { t } = useTranslation();
  const handleDelete = (id: string, number: string) => {
    if (!confirm(t('dids_page.delete_named', { number }))) return;
    router.delete(`/pbx/dids/${id}`);
  };

  return (
    <AppLayout title={t('dids_page.title')}>
      <Head title={t('dids_page.title')} />
      <div className="space-y-4 p-4 sm:p-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>{t('dids_page.title')}</h1>
          </div>
          <Link href="/pbx/dids/create" className="nx-btn-primary gap-2">
            <Plus className="w-4 h-4" /> {t('dids_page.create')}
          </Link>
        </div>

        <div className="nx-card overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-nx text-nx-muted text-xs uppercase tracking-wider">
                <th className="text-start px-4 py-3">{t('dids_page.number')}</th>
                <th className="text-start px-4 py-3">{t('dids_page.description')}</th>
                <th className="text-start px-4 py-3">{t('dids_page.voice')}</th>
                <th className="text-start px-4 py-3">{t('dids_page.sms')}</th>
                <th className="text-start px-4 py-3">{t('dids_page.status')}</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>
            <tbody className="divide-y divide-nx">
              {dids.data.map(did => (
                <tr key={did.id} className="hover:bg-white/[0.02] transition-colors">
                  <td className="px-4 py-3 font-mono" style={{ color: 'var(--nx-silver)' }}>
                    <div className="flex items-center gap-2">
                      <Hash className="w-4 h-4 text-nx-primary shrink-0" />
                      <Link href={'/pbx/dids/' + did.id} dir="ltr">{did.number}</Link>
                    </div>
                  </td>
                  <td className="px-4 py-3 text-nx-muted">{did.description || '—'}</td>
                  <td className="px-4 py-3">
                    <span className={`nx-badge ${did.voice_enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {t(did.voice_enabled ? 'common.enabled' : 'common.disabled')}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <span className={`nx-badge ${did.sms_enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {t(did.sms_enabled ? 'common.enabled' : 'common.disabled')}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <span className={`nx-badge ${did.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {t(did.enabled ? 'common.enabled' : 'common.disabled')}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-2 justify-end">
                      <Link href={`/pbx/dids/${did.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('dids_page.edit')}>
                        <Edit className="w-4 h-4" />
                      </Link>
                      <button type="button" aria-label={t('dids_page.delete_named', { number: did.number })} onClick={() => handleDelete(did.id, did.number)} className="nx-btn-ghost p-1.5 text-red-400">
                        <Trash2 className="w-4 h-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {dids.data.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-nx-muted">
                    {t('dids_page.empty')}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
        {(dids.prev_page_url || dids.next_page_url) && (
          <nav aria-label={t('dids_page.title')} className="flex gap-2">
            {dids.prev_page_url && <Link href={dids.prev_page_url} className="nx-btn-secondary">{t('common.back')}</Link>}
            {dids.next_page_url && <Link href={dids.next_page_url} className="nx-btn-secondary">{t('common.next')}</Link>}
          </nav>
        )}
      </div>
    </AppLayout>
  );
};

export default DidsIndex;
