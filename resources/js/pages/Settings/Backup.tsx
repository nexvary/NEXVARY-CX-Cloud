import { Head } from '@inertiajs/react';
import { ExternalLink, HardDrive } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

const recoveryGuide = 'https://github.com/nexvary/NEXVARY-CX-Cloud/blob/feature/cx-engineering-integration/docs/V1_OPERATOR_GUIDE.md';

export default function BackupSettings() {
  const { t } = useTranslation();
  const title = t('operational_settings.backup_title');
  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header">
        <h1 className="nx-page-title">{title}</h1>
        <p className="nx-page-subtitle">{t('operational_settings.backup_subtitle')}</p>
      </header>
      <div className="max-w-2xl p-4 sm:p-6">
        <section className="nx-card space-y-4 p-4 sm:p-6">
          <h2 className="flex items-center gap-2 font-semibold text-nx-primary">
            <HardDrive aria-hidden="true" className="size-5 shrink-0" />
            {t('operational_settings.backup_native')}
          </h2>
          <p className="text-sm text-nx-secondary">{t('operational_settings.backup_how')}</p>
          <a href={recoveryGuide} target="_blank" rel="noopener noreferrer" className="nx-btn-secondary gap-2">
            {t('operational_settings.backup_guide')}
            <ExternalLink aria-hidden="true" className="size-4 shrink-0" />
          </a>
        </section>
      </div>
    </AppLayout>
  );
}
