import { useState, type FormEvent } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { ArrowLeft, Save } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Extension {
  id: string;
  number: string;
  description: string | null;
  call_timeout: number;
  enabled: boolean;
}

function ExtensionLifecycle({ extension }: { extension: Extension }) {
  const { t } = useTranslation();
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [processing, setProcessing] = useState(false);
  const enabled = extension.enabled;

  async function changeState(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (enabled && !window.confirm(t('extensions.confirm_disable', { number: extension.number }))) return;

    setProcessing(true);
    setError('');
    try {
      await axios.post(`/pbx/extensions/${extension.id}/enabled`, {
        enabled: !enabled,
        sip_password: enabled ? undefined : password,
      }, { headers: { Accept: 'application/json' } });
      setPassword('');
      router.reload({ only: ['extension'], onFinish: () => setProcessing(false) });
    } catch (error) {
      const response = axios.isAxiosError<{ errors?: { sip_password?: string[] } }>(error)
        ? error.response : undefined;
      setError(response?.data.errors?.sip_password?.[0] ?? t('extensions.state_error'));
      setProcessing(false);
    }
  }

  return (
    <form onSubmit={changeState} className="nx-card space-y-4 p-6">
      <h2 className="text-sm font-semibold text-nx-primary">
        {enabled ? t('extensions.enabled') : t('extensions.disabled')}
      </h2>
      {!enabled && (
        <label className="nx-label">
          {t('extensions.new_password')}
          <input
            type="password"
            className="nx-input"
            autoComplete="new-password"
            value={password}
            minLength={8}
            maxLength={128}
            required
            onChange={event => setPassword(event.target.value)}
          />
        </label>
      )}
      {error && <p role="alert" className="text-sm text-red-400">{error}</p>}
      <button type="submit" disabled={processing} className="nx-btn-secondary">
        {enabled ? t('extensions.disable') : t('extensions.enable')}
      </button>
    </form>
  );
}

export default function ExtensionForm({ extension }: { extension?: Extension }) {
  const { t } = useTranslation();
  const title = extension ? t('extensions.edit', { number: extension.number }) : t('extensions.create');
  const { data, setData, post, patch, processing, errors, reset } = useForm({
    number: extension?.number ?? '',
    description: extension?.description ?? '',
    call_timeout: extension?.call_timeout ?? 30,
    sip_password: '',
  });

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const options = {
      onSuccess: () => reset('sip_password'),
      onError: () => reset('sip_password'),
    };
    if (extension) {
      patch(`/pbx/extensions/${extension.id}`, options);
    } else {
      post('/pbx/extensions', options);
    }
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="nx-page-header flex items-center gap-3">
        <Link href="/pbx/extensions" className="nx-btn-ghost p-1.5" aria-label={t('extensions.back')}>
          <ArrowLeft className="h-4 w-4" />
        </Link>
        <h1 className="nx-page-title">{title}</h1>
      </div>
      <div className="nx-animate-in max-w-2xl space-y-6 p-6">
        <form onSubmit={submit} className="nx-card space-y-4 p-6">
          <label className="nx-label">
            {t('extensions.number')}
            <input className="nx-input font-mono" value={data.number} required maxLength={20}
              disabled={Boolean(extension)} onChange={event => setData('number', event.target.value)} />
          </label>
          {errors.number && <p role="alert" className="text-sm text-red-400">{errors.number}</p>}

          <label className="nx-label">
            {t('extensions.description')}
            <input className="nx-input" value={data.description} maxLength={255}
              onChange={event => setData('description', event.target.value)} />
          </label>
          {errors.description && <p role="alert" className="text-sm text-red-400">{errors.description}</p>}

          <label className="nx-label">
            {t('extensions.timeout')}
            <input type="number" className="nx-input" value={data.call_timeout} required min={10} max={120}
              onChange={event => setData('call_timeout', Number(event.target.value))} />
          </label>
          {errors.call_timeout && <p role="alert" className="text-sm text-red-400">{errors.call_timeout}</p>}

          {(!extension || extension.enabled) && (
            <label className="nx-label">
              {t('extensions.new_password')}
              <input type="password" className="nx-input" value={data.sip_password}
                autoComplete="new-password" minLength={8} maxLength={128} required={!extension}
                onChange={event => setData('sip_password', event.target.value)} />
            </label>
          )}
          {errors.sip_password && <p role="alert" className="text-sm text-red-400">{errors.sip_password}</p>}

          <button type="submit" disabled={processing} className="nx-btn-primary">
            <Save className="h-4 w-4" />
            {t('extensions.save')}
          </button>
        </form>
        {extension && <ExtensionLifecycle key={String(extension.enabled)} extension={extension} />}
      </div>
    </AppLayout>
  );
}
