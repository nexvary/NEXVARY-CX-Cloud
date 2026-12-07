import { useTranslation } from 'react-i18next';
import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { Layers } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface IvrMenu {
  id: string;
  name: string;
  timeout: number;
  max_failures: number;
  enabled: boolean;
  created_at: string;
}

interface Props {
  menus: { data: IvrMenu[]; total: number; current_page: number; last_page: number };
}

const IVRIndex: React.FC<Props> = ({ menus }) => {
  const { t } = useTranslation();

  return (
    <AppLayout title={t('pbx_catalog.ivr_menus')}>
      <Head title={t('pbx_catalog.ivr_menus')} />

      <div className="nx-page-header flex flex-wrap items-center justify-between gap-2">
        <div>
          <h1 className="nx-page-title">{t('pbx_catalog.ivr_menus')}</h1>
          <p className="nx-page-subtitle">{t('pbx_catalog.configure_interactive_voice_response_trees')}</p>
        </div>
        <Link href="/pbx/ivr/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {t('pbx_catalog.new_ivr')}
        </Link>
      </div>

      <div className="p-4 sm:p-6 nx-animate-in">
        <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.ivr_menus')}>
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('pbx_catalog.name')}</th>
                <th>{t('pbx_catalog.timeout')}</th>
                <th>{t('pbx_catalog.max_failures')}</th>
                <th>{t('pbx_catalog.status')}</th>
                <th className="text-end pe-4">{t('pbx_catalog.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {menus.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <Layers className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {t('pbx_catalog.no_ivr_menus_configured')}
                  </td>
                </tr>
              )}
              {menus.data.map(m => (
                <tr key={m.id}>
                  <td className="font-medium text-nx-primary">{m.name}</td>
                  <td className="text-nx-secondary text-sm">{m.timeout}s</td>
                  <td className="text-nx-secondary text-sm">{m.max_failures}</td>
                  <td>
                    <span className={`nx-badge ${m.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {m.enabled ? t('pbx_catalog.active') : t('pbx_catalog.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={`/pbx/ivr/${m.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('common.edit')}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <ResourceDeleteAction url={`/pbx/ivr/${m.id}`} subject={m.name} iconOnly />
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

export default IVRIndex;
