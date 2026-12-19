import { useState, type FormEvent } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { ArrowLeft } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Extension {
  id: string;
  number: string;
  description: string | null;
  call_timeout: number;
  enabled: boolean;
  forward_enabled: boolean;
  forward_destination: string | null;
  follow_me_destinations: string[] | null;
  direct_pickup_enabled: boolean;
}

function ExtensionRouting({ extension }: { extension: Extension }) {
  const { t } = useTranslation();
  const [forward, setForward] = useState(extension.forward_enabled);
  const [destination, setDestination] = useState(extension.forward_destination ?? '');
  const [followMe, setFollowMe] = useState(extension.follow_me_destinations?.join(', ') ?? '');
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState('');
  const [failed, setFailed] = useState(false);

  async function submitRouting(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setFailed(false);
    setMessage('');
    try {
      await axios.post(`/pbx/extensions/${extension.id}/forward`, {
        enabled: forward, number: forward ? destination : null,
        follow_me: followMe.split(',').map(number => number.trim()).filter(Boolean),
      });
      setMessage(t('extensions.routing_saved'));
    } catch (failure) {
      setFailed(true);
      setMessage(axios.isAxiosError(failure) ? failure.response?.data?.message ?? t('extensions.routing_error') : t('extensions.routing_error'));
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={submitRouting} className="nx-card space-y-4 p-6">
      <label className="nx-label flex items-center gap-2">
        <input type="checkbox" checked={forward} onChange={event => setForward(event.target.checked)} />
        {t('extensions.forward_calls')}
      </label>
      {forward && (
        <label className="nx-label">
          {t('extensions.forward_destination')}
          <input className="nx-input font-mono" value={destination} maxLength={20} required
            onChange={event => setDestination(event.target.value)} />
        </label>
      )}
      <label className="nx-label">
        {t('extensions.follow_me')}
        <input className="nx-input font-mono" value={followMe} placeholder="1002, 1003"
          onChange={event => setFollowMe(event.target.value)} />
      </label>
      {message && <p role={failed ? 'alert' : 'status'} className={failed ? 'text-sm text-red-400' : 'text-sm text-nx-secondary'}>{message}</p>}
      <button type="submit" disabled={pending} className="nx-btn-secondary">{t('extensions.save_routing')}</button>
    </form>
  );
}

function ExtensionLifecycle({ extension }: { extension: Extension }) {
  const { t } = useTranslation();
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [processing, setProcessing] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const enabled = extension.enabled;

  function submitState(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (enabled) {
      setError('');
      setConfirming(true);
    } else {
      void changeState();
    }
  }

  async function changeState() {
    if (processing) return;
    setProcessing(true);
    setError('');
    try {
      await axios.post(`/pbx/extensions/${extension.id}/enabled`, {
        enabled: !enabled,
        sip_password: enabled ? undefined : password,
      }, { headers: { Accept: 'application/json' } });
      setPassword('');
      router.reload({ only: ['extension'], onFinish: () => {
        setProcessing(false);
        setConfirming(false);
      } });
    } catch (error) {
      const response = axios.isAxiosError<{ errors?: { sip_password?: string[] } }>(error)
        ? error.response : undefined;
      setError(response?.data.errors?.sip_password?.[0] ?? t('extensions.state_error'));
      setProcessing(false);
    }
  }

  return (
    <form onSubmit={submitState} className="nx-card space-y-4 p-6">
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
      {error && !confirming && <p role="alert" className="text-sm text-red-400">{error}</p>}
      <button type="submit" disabled={processing} className="nx-btn-secondary">
        {enabled ? t('extensions.disable') : t('extensions.enable')}
      </button>
      {confirming && <DestructiveActionDialog
        title={t('extensions.disable')} body={t('extensions.confirm_disable', { number: extension.number })}
        cancelLabel={t('common.cancel')} confirmLabel={t('extensions.disable')} workingLabel={t('common.loading')}
        retryLabel={t('queue_page.retry')} working={processing} error={error || undefined}
        onCancel={() => { setError(''); setConfirming(false); }} onConfirm={() => void changeState()}
      />}
    </form>
  );
}

export default function ExtensionForm({ extension, routingSupported }: { extension?: Extension; routingSupported?: boolean }) {
  const { t } = useTranslation();
  const title = extension ? t('extensions.edit', { number: extension.number }) : t('extensions.create');
  const { data, setData, post, patch, processing, errors, reset } = useForm({
    number: extension?.number ?? '',
    description: extension?.description ?? '',
    call_timeout: extension?.call_timeout ?? 30,
    sip_password: '',
    direct_pickup_enabled: extension?.direct_pickup_enabled ?? false,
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

          {extension && routingSupported && /^[0-9]+$/.test(extension.number) && (extension.enabled || data.direct_pickup_enabled) && (
            <div>
              <label className="nx-label flex items-center gap-2">
                <input type="checkbox" checked={data.direct_pickup_enabled}
                  onChange={event => setData('direct_pickup_enabled', event.target.checked)} />
                {t('extensions.direct_pickup')}
              </label>
              <p className="text-sm text-nx-secondary">
                {t('extensions.direct_pickup_hint', { code: `*3${extension.number}` })}
              </p>
              {errors.direct_pickup_enabled && <p role="alert" className="text-sm text-red-400">{errors.direct_pickup_enabled}</p>}
            </div>
          )}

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
        {extension && routingSupported && <ExtensionRouting extension={extension} />}
      </div>
    </AppLayout>
  );
}
