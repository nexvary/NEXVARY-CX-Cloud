import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Package, CheckCircle, XCircle, ExternalLink } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';

interface Props {
  telnyx_configured: boolean;
  sipProviders: { key: string; label: string; docsUrl: string | null }[];
  fusionPbx: boolean;
  canAddGateway: boolean;
  gatewayManagementAvailable: boolean;
  fusionPbxAdminUrl: string | null;
}

const IntegrationsSettings: React.FC<Props> = ({ telnyx_configured, fusionPbx, fusionPbxAdminUrl, sipProviders, canAddGateway, gatewayManagementAvailable }) => {
  const { t, i18n } = useTranslation();
  const ar = i18n.dir() === 'rtl';

  return (
    <AppLayout title={t('operational_settings.integrations')}>
      <Head title={t('operational_settings.integrations')} />
      <div className="space-y-6 p-4 sm:p-6">
        <div>
          <h1 className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>{t('operational_settings.integrations')}</h1>
          <p className="text-sm text-nx-muted mt-0.5">{t('operational_settings.integrations_intro')}</p>
        </div>

        {fusionPbx && (
          <section className="nx-card p-6 space-y-3">
            <h2 className="font-medium">{t('operational_settings.external_pbx')}</h2>
            <ul className="space-y-2 text-sm text-nx-muted">
              {!gatewayManagementAvailable && <li>{t('operational_settings.external_gateways')}</li>}
              <li>{t('operational_settings.external_routes')}</li>
              <li>{t('operational_settings.external_destinations')}</li>
              <li>{t('operational_settings.external_extensions')}</li>
            </ul>
            {fusionPbxAdminUrl ? (
              <a href={fusionPbxAdminUrl} target="_blank" rel="noopener noreferrer" className="nx-btn-primary">
                {t('operational_settings.external_open')}
              </a>
            ) : (
              <p className="text-sm text-nx-muted">{t('operational_settings.external_missing')}</p>
            )}
          </section>
        )}

        <div className="nx-card p-6">
          <div className="flex flex-col items-start gap-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
            <div className="flex items-center gap-4">
              <div className="w-10 h-10 rounded-lg flex items-center justify-center bg-blue-500/10">
                <Package className="w-5 h-5 text-blue-400" />
              </div>
              <div>
                <p className="font-medium" style={{ color: 'var(--nx-silver)' }}>Telnyx</p>
                <p className="text-sm text-nx-muted">{t('operational_settings.telnyx_use')}</p>
              </div>
            </div>
            <div className="flex flex-wrap items-center gap-3">
              {telnyx_configured ? (
                <span className="flex items-center gap-1.5 text-sm text-[var(--nx-success-text)]">
                  <CheckCircle className="w-4 h-4" /> {t('operational_settings.configured')}
                </span>
              ) : (
                <span className="flex items-center gap-1.5 text-sm text-nx-muted">
                  <XCircle className="w-4 h-4" /> {t('operational_settings.unconfigured')}
                </span>
              )}
              <a href="https://portal.telnyx.com" target="_blank" rel="noopener noreferrer"
                 className="nx-btn-primary gap-1 text-sm">
                <ExternalLink className="w-3.5 h-3.5" /> {t('operational_settings.telnyx_open')}
              </a>
            </div>
          </div>
        </div>
        <section className="nx-card p-6 space-y-4" aria-labelledby="sip-provider-catalog">
          <div>
            <h2 id="sip-provider-catalog" className="font-medium">
              {ar ? 'كتالوج مزوّدي SIP' : 'SIP provider catalog'} ({sipProviders.length})
            </h2>
            <p className="text-sm text-nx-muted mt-1">
              {t(canAddGateway ? 'gateway_editor.catalog_add' : 'gateway_editor.catalog_info')}
            </p>
          </div>
          {!canAddGateway && (
            <div role="status" className="rounded-lg border border-[var(--nx-border)] p-3 text-sm space-y-2">
              {gatewayManagementAvailable ? (
                <>
                  <p>{ar ? 'اختر مؤسسة نشطة قبل إنشاء بوابة SIP.' : 'Select an active organization before creating a SIP gateway.'}</p>
                  <Link href="/admin" className="nx-btn-secondary">
                    {ar ? 'اختيار المؤسسة' : 'Select organization'}
                  </Link>
                </>
              ) : (
                <p>{ar ? 'خدمة إدارة بوابات SIP غير متاحة على هذا الخادم. تحقق من تهيئة وسيط FusionPBX المعتمد؛ روابط الوثائق ليست بوابات جاهزة.' : 'SIP gateway management is unavailable on this server. Check the approved FusionPBX broker provisioning; documentation links are not configured gateways.'}</p>
              )}
            </div>
          )}
          <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-3">
            {sipProviders.map(provider => (
              <li key={provider.key} className="rounded-lg border border-[var(--nx-border)] flex flex-col overflow-hidden">
                {canAddGateway ? (
                  <Link href={`/pbx/trunks/create?preset=${encodeURIComponent(provider.key)}`}
                        className="flex flex-1 flex-wrap items-center justify-between gap-2 p-3 hover:underline">
                    <span className="text-sm font-medium break-words min-w-0">{provider.label}</span>
                    <span className="text-sm text-nx-secondary">{ar ? 'إعداد البوابة' : 'Configure gateway'}</span>
                  </Link>
                ) : <span className="flex-1 p-3 text-sm break-words">{provider.label}</span>}
                {provider.docsUrl && (
                  <a href={provider.docsUrl} target="_blank" rel="noopener noreferrer"
                     className="flex items-center justify-end gap-1 border-t border-[var(--nx-border)] px-3 py-2 text-xs text-nx-muted"
                     aria-label={ar ? `وثائق ${provider.label}` : `${provider.label} documentation`}>
                    <span>{ar ? 'وثائق المزود' : 'Provider documentation'}</span>
                    <ExternalLink className="w-3.5 h-3.5" aria-hidden="true" />
                  </a>
                )}
              </li>
            ))}
          </ul>
        </section>
      </div>
    </AppLayout>
  );
};

export default IntegrationsSettings;
