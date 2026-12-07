import { useTranslation } from 'react-i18next';
import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { GitBranch } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface DialplanRule {
  id: string; name: string; context: string | null; priority: number;
  continue: boolean; enabled: boolean; conditions: unknown[]; actions: unknown[];
}
interface Props { rules: DialplanRule[]; }

const DialplanRulesIndex: React.FC<Props> = ({ rules }) => {
  const { t } = useTranslation();

  return (
    <AppLayout title={t('pbx_catalog.dialplan_rules')}>
      <Head title={t('pbx_catalog.dialplan_rules')} />
      <div className="nx-page-header flex flex-wrap items-center justify-between gap-2">
        <div>
          <h1 className="nx-page-title">{t('pbx_catalog.dialplan_rules')}</h1>
          <p className="nx-page-subtitle">{t('pbx_catalog.manage_freeswitch_dialplan_extensions')}</p>
        </div>
        <Link href="/pbx/dialplan-rules/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {t('pbx_catalog.new_rule')}
        </Link>
      </div>
      <div className="p-4 sm:p-6 nx-animate-in">
        <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.dialplan_rules')}>
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('pbx_catalog.priority')}</th><th>{t('pbx_catalog.name')}</th><th>{t('pbx_catalog.context')}</th>
                <th>{t('pbx_catalog.conditions')}</th><th>{t('pbx_catalog.actions')}</th><th>{t('pbx_catalog.continue')}</th>
                <th>{t('pbx_catalog.status')}</th><th className="text-end pe-4">{t('pbx_catalog.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {rules.length === 0 && (
                <tr>
                  <td colSpan={8} className="text-center py-12 text-nx-muted">
                    <GitBranch className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    <p>{t('pbx_catalog.no_dialplan_rules_configured')}</p>
                    <Link href="/pbx/dialplan-rules/create" className="nx-btn-primary mt-4 inline-flex">
                      <Plus className="w-4 h-4" /> Create first rule
                    </Link>
                  </td>
                </tr>
              )}
              {rules.map(r => (
                <tr key={r.id}>
                  <td className="font-mono text-sm text-center">{r.priority}</td>
                  <td className="font-medium text-nx-primary">{r.name}</td>
                  <td className="font-mono text-sm text-nx-muted">{r.context ?? 'default'}</td>
                  <td className="text-sm text-nx-muted">{(r.conditions as unknown[]).length}</td>
                  <td className="text-sm text-nx-muted">{(r.actions as unknown[]).length}</td>
                  <td><span className={`nx-badge ${r.continue ? 'nx-badge-blue' : 'nx-badge-yellow'}`}>{r.continue ? 'Yes' : 'No'}</span></td>
                  <td>
                    <span className={`nx-badge ${r.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      <span className={`nx-dot me-1.5 ${r.enabled ? 'nx-dot-green' : 'nx-dot-red'}`} />
                      {r.enabled ? t('pbx_catalog.active') : t('pbx_catalog.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={`/pbx/dialplan-rules/${r.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('common.edit')}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <ResourceDeleteAction url={`/pbx/dialplan-rules/${r.id}`} subject={r.name} iconOnly />
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
};
export default DialplanRulesIndex;
