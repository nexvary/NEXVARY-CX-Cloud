import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Code { code: string; key: string }

export default function FeatureCodesIndex({ codes }: { codes: Code[] }) {
  const { t } = useTranslation();
  return (
    <AppLayout title={t('nav.feature_codes')}>
      <Head title={t('nav.feature_codes')} />
      <header className="nx-page-header">
        <h1 className="nx-page-title">{t('nav.feature_codes')}</h1>
        <p className="nx-page-subtitle">{t('feature_codes.intro')}</p>
      </header>
      <div className="max-w-3xl space-y-4 p-4 sm:p-6">
        {codes.length === 0 ? <p role="status" className="text-nx-muted">{t('feature_codes.empty')}</p> : (
          <div className="nx-card overflow-x-auto" role="region" tabIndex={0} aria-label={t('nav.feature_codes')}>
            <table className="nx-table">
              <thead>
                <tr>
                  <th scope="col">{t('feature_codes.code')}</th>
                  <th scope="col">{t('feature_codes.feature')}</th>
                  <th scope="col">{t('feature_codes.description')}</th>
                </tr>
              </thead>
              <tbody>
                {codes.map(code => (
                  <tr key={code.code}>
                    <td><bdi dir="ltr" className="font-mono font-semibold">{code.code}</bdi></td>
                    <td>{t(`feature_codes.${code.key}`)}</td>
                    <td className="text-nx-secondary">{t(`feature_codes.${code.key}_info`)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
