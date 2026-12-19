import { Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Policy {
  opted_in: boolean;
  monthly_limit_cents: number;
  retention_days: number;
}

export default function VoiceAi({ policy }: { policy: Policy }) {
  const { t } = useTranslation();
  const form = useForm({
    opted_in: policy.opted_in,
    monthly_limit_cents: String(policy.monthly_limit_cents),
    retention_days: String(policy.retention_days),
  });
  const title = t('nav.voice_ai');

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <header className="nx-page-header"><h1 className="nx-page-title">{title}</h1></header>
      <div className="max-w-3xl space-y-4 p-4 md:p-6">
        <p role="status">{t('voice_ai.unavailable')}</p>
        <form className="nx-card space-y-4 p-4" onSubmit={event => {
          event.preventDefault();
          form.patch('/voice-ai', { preserveScroll: true });
        }}>
          <label className="flex items-center gap-2">
            <input type="checkbox" checked={form.data.opted_in} aria-describedby="voice-ai-consent"
              onChange={event => form.setData('opted_in', event.target.checked)} />
            {t('voice_ai.opt_in')}
          </label>
          <p id="voice-ai-consent" className="text-sm text-nx-muted">{t('voice_ai.participant_consent')}</p>
          {form.errors.opted_in && <p role="alert">{form.errors.opted_in}</p>}
          <div className="grid gap-1">
            <label htmlFor="voice-ai-limit">{t('voice_ai.limit')}</label>
            <input id="voice-ai-limit" type="number" min={0} max={1000000} step={1} required dir="ltr"
              className="nx-input" value={form.data.monthly_limit_cents}
              onChange={event => form.setData('monthly_limit_cents', event.target.value)}
              aria-invalid={Boolean(form.errors.monthly_limit_cents)}
              aria-describedby={form.errors.monthly_limit_cents ? 'voice-ai-limit-error' : undefined} />
            {form.errors.monthly_limit_cents && <p id="voice-ai-limit-error" role="alert">{form.errors.monthly_limit_cents}</p>}
          </div>
          <div className="grid gap-1">
            <label htmlFor="voice-ai-retention">{t('voice_ai.retention')}</label>
            <input id="voice-ai-retention" type="number" min={1} max={90} step={1} required dir="ltr"
              className="nx-input" value={form.data.retention_days}
              onChange={event => form.setData('retention_days', event.target.value)}
              aria-invalid={Boolean(form.errors.retention_days)}
              aria-describedby={form.errors.retention_days ? 'voice-ai-retention-error' : undefined} />
            {form.errors.retention_days && <p id="voice-ai-retention-error" role="alert">{form.errors.retention_days}</p>}
          </div>
          <button type="submit" className="nx-btn-primary" disabled={form.processing}>{t('voice_ai.save')}</button>
          {form.recentlySuccessful && <p role="status">{t('voice_ai.saved')}</p>}
        </form>
      </div>
    </AppLayout>
  );
}
