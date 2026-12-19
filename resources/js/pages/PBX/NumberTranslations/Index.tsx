import { useTranslation } from 'react-i18next';
import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeftRight } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface NumberTranslation {
  id: string; name: string; direction: string; pattern: string;
  replace: string; strip_prefix: string | null; add_prefix: string | null; priority: number;
  privacy_enabled: boolean; enabled: boolean;
}
interface Props { translations: NumberTranslation[]; }

const NumberTranslationsIndex: React.FC<Props> = ({ translations }) => {
  const { t } = useTranslation();

  return (
    <AppLayout title={t('pbx_catalog.number_translations')}>
      <Head title={t('pbx_catalog.number_translations')} />
      <div className="nx-page-header flex flex-wrap items-center justify-between gap-2">
        <div>
          <h1 className="nx-page-title">{t('pbx_catalog.number_translations')}</h1>
          <p className="nx-page-subtitle">{t('pbx_catalog.caller_id_privacy_and_number_normalization')}</p>
        </div>
        <Link href="/pbx/number-translations/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {t('pbx_catalog.new_rule')}
        </Link>
      </div>
      <div className="p-4 sm:p-6 nx-animate-in">
        <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.number_translations')}>
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('pbx_catalog.priority')}</th><th>{t('pbx_catalog.name')}</th><th>{t('pbx_catalog.direction')}</th><th>{t('pbx_catalog.match')}</th>
                <th>{t('pbx_catalog.transform')}</th><th>{t('pbx_catalog.flags')}</th><th>{t('pbx_catalog.status')}</th><th className="text-end pe-4">{t('pbx_catalog.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {translations.length === 0 && (
                <tr>
                  <td colSpan={8} className="text-center py-12 text-nx-muted">
                    <ArrowLeftRight className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    <p>{t('pbx_catalog.no_translation_rules_configured')}</p>
                    <Link href="/pbx/number-translations/create" className="nx-btn-primary mt-4 inline-flex">
                      <Plus className="w-4 h-4" /> Create first rule
                    </Link>
                  </td>
                </tr>
              )}
              {translations.map(rule => (
                <tr key={rule.id}>
                  <td className="font-mono text-sm text-center">{rule.priority}</td>
                  <td className="font-medium text-nx-primary">{rule.name}</td>
                  <td><span className="nx-badge nx-badge-blue capitalize">{rule.direction}</span></td>
                  <td className="font-mono text-xs text-nx-muted" dir="ltr">{rule.pattern}</td>
                  <td className="text-sm text-nx-muted">
                    {rule.replace !== '$0' && <span dir="ltr">{rule.replace}</span>}
                    {rule.strip_prefix && <span className="ms-1" dir="ltr">−{rule.strip_prefix}</span>}
                    {rule.add_prefix && <span className="ms-1 text-green-400" dir="ltr">{rule.add_prefix}</span>}
                    {rule.replace === '$0' && !rule.strip_prefix && !rule.add_prefix && '—'}
                  </td>
                  <td>{rule.privacy_enabled && <span className="nx-badge nx-badge-yellow">{t('pbx_catalog.privacy')}</span>}</td>
                  <td>
                    <span className={`nx-badge ${rule.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      <span className={`nx-dot me-1.5 ${rule.enabled ? 'nx-dot-green' : 'nx-dot-red'}`} />
                      {rule.enabled ? t('pbx_catalog.active') : t('pbx_catalog.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link href={`/pbx/number-translations/${rule.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('common.edit')}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <ResourceDeleteAction url={`/pbx/number-translations/${rule.id}`} subject={rule.name} iconOnly />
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
export default NumberTranslationsIndex;
