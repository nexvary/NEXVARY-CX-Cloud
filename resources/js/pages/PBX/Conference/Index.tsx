import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

export default function ConferenceIndex({ enabled, available }: { enabled: boolean | null; available: boolean }) {
  const { t } = useTranslation();
  const [pending, setPending] = useState(false);
  const title = t('conference.title');

  function update() {
    if (!available || pending) return;
    setPending(true);
    router.patch('/pbx/conference', { enabled: !enabled }, { onFinish: () => setPending(false) });
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <div className="max-w-3xl space-y-4 p-4 md:p-6">
        <section className="nx-card space-y-3 p-4">
          {available ? (
            <>
              <p>{t(enabled ? 'conference.enabled' : 'conference.disabled')}</p>
              {enabled && <p>{t('conference.join', { code: '*861234' })}</p>}
              <button type="button" className="nx-btn-secondary" onClick={update} disabled={pending}>
                {t(enabled ? 'conference.disable' : 'conference.enable')}
              </button>
            </>
          ) : <p role="status">{t('conference.unavailable')}</p>}
        </section>
      </div>
    </AppLayout>
  );
}
