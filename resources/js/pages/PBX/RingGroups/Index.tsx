import { useTranslation } from 'react-i18next';
import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { Radio, Users } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface Member { id: string; number: string; timeout: number }
interface RingGroup {
  id: string; name: string; extension: string;
  strategy: string; timeout: number; enabled: boolean;
  members: Member[];
}
interface Props { ringGroups: { data: RingGroup[]; total: number } }

const RingGroupsIndex: React.FC<Props> = ({ ringGroups }) => {
  const { t } = useTranslation();

  return (
    <AppLayout title={t('pbx_catalog.ring_groups')}>
      <Head title={t('pbx_catalog.ring_groups')} />
      <div className="p-6 space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h1 className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>{t('pbx_catalog.ring_groups')}</h1>
            <p className="text-sm text-nx-muted mt-0.5">{ringGroups.total} groups configured</p>
          </div>
          <Link href="/pbx/ring-groups/create" className="nx-btn-primary gap-2">
            <Plus className="w-4 h-4" /> {t('pbx_catalog.new_ring_group')}
          </Link>
        </div>

        <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.ring_groups')}>
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-nx text-nx-muted text-xs uppercase tracking-wider">
                <th className="text-start px-4 py-3">{t('pbx_catalog.name')}</th>
                <th className="text-start px-4 py-3">{t('pbx_catalog.extension')}</th>
                <th className="text-start px-4 py-3">{t('pbx_catalog.strategy')}</th>
                <th className="text-start px-4 py-3">{t('pbx_catalog.members')}</th>
                <th className="text-start px-4 py-3">{t('pbx_catalog.timeout')}</th>
                <th className="text-start px-4 py-3">{t('pbx_catalog.status')}</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>
            <tbody className="divide-y divide-nx">
              {ringGroups.data.map(rg => (
                <tr key={rg.id} className="hover:bg-white/[0.02] transition-colors">
                  <td className="px-4 py-3 font-medium" style={{ color: 'var(--nx-silver)' }}>
                    <div className="flex items-center gap-2">
                      <Radio className="w-4 h-4 text-nx-primary shrink-0" />
                      {rg.name}
                    </div>
                  </td>
                  <td className="px-4 py-3 font-mono text-nx-primary">{rg.extension}</td>
                  <td className="px-4 py-3 capitalize text-nx-muted">{rg.strategy}</td>
                  <td className="px-4 py-3">
                    <span className="flex items-center gap-1 text-nx-muted">
                      <Users className="w-3.5 h-3.5" />{rg.members.length}
                    </span>
                  </td>
                  <td className="px-4 py-3 text-nx-muted">{rg.timeout}s</td>
                  <td className="px-4 py-3">
                    <span className={`nx-badge ${rg.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {rg.enabled ? t('pbx_catalog.active') : t('pbx_catalog.disabled')}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-2 justify-end">
                      <Link href={`/pbx/ring-groups/${rg.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('common.edit')}>
                        <Edit className="w-4 h-4" />
                      </Link>
                      <ResourceDeleteAction url={`/pbx/ring-groups/${rg.id}`} subject={rg.name} iconOnly />
                    </div>
                  </td>
                </tr>
              ))}
              {ringGroups.data.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-4 py-10 text-center text-nx-muted">
                    {t('pbx_catalog.no_ring_groups_configured_yet')}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
};

export default RingGroupsIndex;
