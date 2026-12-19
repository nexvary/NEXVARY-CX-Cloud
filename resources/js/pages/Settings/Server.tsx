import React, { useRef, useState } from 'react';
import { Head, router, usePoll } from '@inertiajs/react';
import { CheckCircle, XCircle } from 'lucide-react';
import { ProductIcon, RefreshCw } from '@/components/icons/ProductIcon';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface HostMetrics {
  cpu_percent: number | null;
  uptime_seconds: number | null;
  network: { received_bytes: number; sent_bytes: number } | null;
  php_fpm: string | null;
  nginx: string | null;
  load_avg: number[];
  ram_total_kb: number;
  ram_used_kb: number;
  ram_percent: number | null;
  disk_total_gb: number;
  disk_used_gb: number;
  disk_percent: number | null;
  php_version: string;
  os: string;
}

interface Metrics {
  postgresql: boolean;
  redis: boolean | null;
  freeswitch: boolean;
  timestamp: string;
  host?: HostMetrics;
}

interface PbxStatus {
  connected: boolean;
  version?: string;
  current_sessions?: number;
  peak_sessions?: number;
  active_calls?: number | null;
}

interface ServiceAlert { id: string; opened_at: string; recovered_at: string | null }
interface Props {
  fusionPbx: boolean;
  canRestart: boolean;
  pbx: PbxStatus;
  metrics: Metrics;
  monitoring: {
    stale: boolean;
    checked_at: string | null;
    services: Record<string, { up: boolean | null; alert: ServiceAlert | null }>;
    history: (ServiceAlert & { service: string })[];
  } | null;
}

const GaugeBar: React.FC<{ label: string; value: number | null; total?: string }> = ({ label, value, total }) => {
  const { t } = useTranslation();
  if (value === null) return <div className="text-sm text-nx-secondary">{label} · {t('server_health.unavailable')}</div>;
  const color =
    value > 90 ? 'var(--nx-error)' :
    value > 70 ? 'var(--nx-warning)' :
    'var(--nx-green)';

  return (
    <div>
      <div className="flex justify-between text-xs mb-1.5">
        <span className="text-nx-secondary font-medium">{label}</span>
        <span className="text-nx-primary font-semibold">
          {value}% {total && <span className="text-nx-muted font-normal">({total})</span>}
        </span>
      </div>
      <div className="h-2.5 rounded-full overflow-hidden" style={{ background: 'var(--nx-bg-elevated)' }}>
        <div
          className="h-full rounded-full transition-all duration-700"
          style={{ width: `${Math.min(value, 100)}%`, background: color, boxShadow: `0 0 8px ${color}60` }}
        />
      </div>
    </div>
  );
};

const StatusChip: React.FC<{ ok: boolean; label: string; state: string }> = ({ ok, label, state }) => (
  <div className={`flex items-center gap-2 px-3 py-2 rounded-lg text-sm ${
    ok ? 'bg-green-500/10 text-[color:var(--nx-success-text)]' : 'bg-red-500/10 text-[color:var(--nx-danger-text)]'
  }`}>
    {ok
      ? <CheckCircle className="w-4 h-4 shrink-0" />
      : <XCircle className="w-4 h-4 shrink-0" />
    }
    {label}
    <span className={`ms-auto nx-badge ${ok ? 'nx-badge-green' : 'nx-badge-red'}`}>
      {state}
    </span>
  </div>
);

const ServerHealth: React.FC<Props> = ({ fusionPbx, canRestart, pbx, metrics, monitoring }) => {
  const { t, i18n } = useTranslation();
  const serviceNames: Record<string, string> = { postgresql: 'PostgreSQL', redis: 'Redis', freeswitch: 'FreeSWITCH ESL', queue_worker: t('server_health.queue_worker'), web_application: t('server_health.web_application'), sip_gateways: t('server_health.sip_gateways'), cdr_delivery: t('server_health.cdr_delivery') };
  usePoll(5000, { only: ['pbx', 'metrics', 'monitoring'] }, { autoStart: fusionPbx });
  const [confirmRestart, setConfirmRestart] = useState(false);
  const [restarting, setRestarting] = useState(false);
  const [restartError, setRestartError] = useState(false);
  const [acknowledged, setAcknowledged] = useState(false);
  const acknowledgement = useRef<HTMLParagraphElement>(null);

  async function restart() {
    if (restarting) return;
    setRestarting(true);
    setRestartError(false);
    try {
      const { data } = await axios.post<{ acknowledged: boolean }>('/settings/server/freeswitch/restart', {}, {
        headers: { Accept: 'application/json' },
      });
      if (!data.acknowledged) {
        setRestartError(true);
        return;
      }
      setConfirmRestart(false);
      setAcknowledged(true);
      router.reload({ only: ['pbx', 'metrics', 'monitoring'], onFinish: () => acknowledgement.current?.focus() });
    } catch {
      setRestartError(true);
    } finally {
      setRestarting(false);
    }
  }

  const host = metrics.host;
  const ar = i18n.resolvedLanguage === 'ar';
  const formatBytes = (bytes: number) => new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 1 }).format(bytes / 1048576) + ' MiB';
  const formatUptime = (seconds: number) => new Intl.NumberFormat(i18n.language, { style: 'unit', unit: 'hour', maximumFractionDigits: 1 }).format(seconds / 3600);

  return (
    <AppLayout title={t('server_health.title')}>
      <Head title={t('server_health.title')} />

      <div className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="nx-page-title">{t('server_health.title')}</h1>
          <p className="nx-page-subtitle">
            {t(host ? 'server_health.last_metrics' : 'server_health.last_availability', { time: new Date(metrics.timestamp).toLocaleTimeString(i18n.language) })}
          </p>
        </div>
        <button
          onClick={() => router.reload()}
          className="nx-btn-secondary gap-2"
        >
          <RefreshCw className="w-4 h-4" />
          {t('server_health.refresh')}
        </button>
      </div>

      <div className="p-4 sm:p-6 space-y-6 nx-animate-in">
        {/* Service Status */}
        <div className="nx-card p-5">
          <h2 className="text-sm font-semibold text-nx-primary mb-4 flex items-center gap-2">
            <ProductIcon name="pulse" size={18} />
            {t('server_health.services')}
          </h2>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <StatusChip ok={metrics.postgresql} label="PostgreSQL" state={t(metrics.postgresql ? 'server_health.up' : 'server_health.down')} />
            {metrics.redis !== null && <StatusChip ok={metrics.redis} label="Redis" state={t(metrics.redis ? 'server_health.up' : 'server_health.down')} />}
            <StatusChip ok={metrics.freeswitch} label="FreeSWITCH ESL" state={t(metrics.freeswitch ? 'server_health.up' : 'server_health.down')} />
          </div>
          {monitoring && <div className="mt-4 text-sm space-y-2" aria-live="polite">
            <p>{t(monitoring.stale ? 'server_health.stale' : 'server_health.scheduler_seen', {
              time: monitoring.checked_at ? new Date(monitoring.checked_at).toLocaleString(i18n.language) : '',
            })}</p>
            {(['queue_worker', 'web_application', 'sip_gateways', 'cdr_delivery'] as const).map(service => {
              const up = monitoring.services[service]?.up;
              return <p key={service}>{serviceNames[service]} · {t(monitoring.stale || up == null
                ? 'server_health.unavailable' : up ? 'server_health.up' : 'server_health.down')}</p>;
            })}
            {monitoring.history.length > 0 && <details>
              <summary>{t('server_health.history')}</summary>
              <ul className="mt-2 space-y-2">
                {monitoring.history.map(alert => {
                  const name = serviceNames[alert.service] ?? alert.service;
                  const time = alert.recovered_at ?? alert.opened_at;
                  return <li key={alert.id}>
                    {name} · {t(alert.recovered_at ? 'server_health.recovered' : 'server_health.outage')} ·{' '}
                    <time dateTime={time}>{new Date(time).toLocaleString(i18n.language)}</time>
                  </li>;
                })}
              </ul>
            </details>}
          </div>}
        </div>

        {/* Resource Gauges */}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {host && <>
            <div className="nx-card p-5 space-y-5">
              <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
                <ProductIcon name="memory" size={18} />
                {t('server_health.compute')}
              </h2>
              <GaugeBar label={t('server_health.cpu')} value={host.cpu_percent} />
              <div className="text-xs text-nx-muted">
                {t('server_health.load', { value: host.load_avg.join(' / ') })}
              </div>
            </div>

            <div className="nx-card p-5 space-y-5">
              <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
                <ProductIcon name="server" size={18} />
                {t('server_health.memory')}
              </h2>
              <GaugeBar
                label="RAM"
                value={host.ram_percent}
                total={`${(host.ram_used_kb / 1048576).toFixed(1)} / ${(host.ram_total_kb / 1048576).toFixed(1)} GB`}
              />
            </div>

            <div className="nx-card p-5 space-y-5">
              <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
                <ProductIcon name="backup" size={18} />
                {t('server_health.storage')}
              </h2>
              <GaugeBar
                label={t('server_health.disk')}
                value={host.disk_percent}
                total={`${host.disk_used_gb} / ${host.disk_total_gb} GB`}
              />
            </div>
          </>}

          {/* FreeSWITCH Details */}
          <div className="nx-card p-5">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2 mb-4">
              <ProductIcon name="telephony" size={18} />
              FreeSWITCH
            </h2>
            <div className="space-y-2 text-sm">
              <div className="flex justify-between">
                <span className="text-nx-muted">{t('queue_page.status')}</span>
                <span className={pbx.connected ? 'text-[color:var(--nx-success-text)]' : 'text-[color:var(--nx-danger-text)]'}>
                  {fusionPbx ? t(pbx.connected ? 'fusionpbx.connected' : 'fusionpbx.unreachable') : t(pbx.connected ? 'fusionpbx.connected' : 'fusionpbx.unreachable')}
                </span>
              </div>
              {fusionPbx && host && (
                <div className="flex justify-between">
                  <span className="text-nx-muted">{t('fusionpbx.active_calls')}</span>
                  <span className="text-nx-primary">{pbx.active_calls ?? t('fusionpbx.count_unavailable')}</span>
                </div>
              )}
              {pbx.version && (
                <div className="flex justify-between">
                  <span className="text-nx-muted">{t('server_health.version')}</span>
                  <span className="text-nx-primary font-mono">{pbx.version}</span>
                </div>
              )}
              {pbx.current_sessions !== undefined && (
                <div className="flex justify-between">
                  <span className="text-nx-muted">{t('server_health.active_sessions')}</span>
                  <span className="text-nx-primary">{pbx.current_sessions}</span>
                </div>
              )}
              {pbx.peak_sessions !== undefined && (
                <div className="flex justify-between">
                  <span className="text-nx-muted">{t('server_health.peak_sessions')}</span>
                  <span className="text-nx-primary">{pbx.peak_sessions}</span>
                </div>
              )}
            </div>
            {fusionPbx ? (
              <p className="mt-4 pt-4 border-t border-nx text-sm text-nx-muted">{t('fusionpbx.managed')}</p>
            ) : canRestart ? (
              <div className="mt-4 pt-4 border-t border-nx">
                <button
                  onClick={() => { setRestartError(false); setAcknowledged(false); setConfirmRestart(true); }}
                  disabled={restarting}
                  className="nx-btn-danger w-full text-xs py-1.5"
                >
                  {restarting ? <span className="nx-spinner me-2" /> : null}
                  {t('server_health.restart')}
                </button>
                {acknowledged && <p ref={acknowledgement} tabIndex={-1} role="status" className="mt-3 text-sm text-nx-secondary">
                  {t('server_health.acknowledged')}
                </p>}
              </div>
            ) : null}
          </div>
        </div>

        {host && <section className="nx-card p-5 space-y-3">
          <h2 className="flex items-center gap-2 font-semibold text-nx-primary">
            <ProductIcon name="network" size={20} />{ar ? 'بيئة التشغيل والشبكة' : 'Runtime and network'}
          </h2>
          <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div><dt>{ar ? 'مدة تشغيل النظام' : 'System uptime'}</dt><dd>{host.uptime_seconds === null ? t('server_health.unavailable') : formatUptime(host.uptime_seconds)}</dd></div>
            <div><dt>{ar ? 'إجمالي حركة الشبكة' : 'Network byte totals'}</dt><dd>{host.network
              ? <><span>{ar ? 'الوارد' : 'Received'} <bdi>{formatBytes(host.network.received_bytes)}</bdi></span><br />
                  <span>{ar ? 'الصادر' : 'Sent'} <bdi>{formatBytes(host.network.sent_bytes)}</bdi></span></>
              : t('server_health.unavailable')}</dd></div>
            <div><dt>PHP-FPM</dt><dd><bdi>{host.php_fpm ?? t('server_health.unavailable')}</bdi></dd></div>
            <div><dt>Nginx</dt><dd><bdi>{host.nginx ?? t('server_health.unavailable')}</bdi></dd></div>
          </dl>
        </section>}

        {/* System Info */}
        {host && <div className="nx-card p-5">
          <h2 className="text-sm font-semibold text-nx-primary mb-3">{t('server_health.system')}</h2>
          <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
            <div>
              <p className="text-nx-muted text-xs uppercase tracking-wider mb-1">{t('server_health.os')}</p>
              <p className="text-nx-primary font-mono text-xs">{host.os}</p>
            </div>
            <div>
              <p className="text-nx-muted text-xs uppercase tracking-wider mb-1">{t('server_health.php')}</p>
              <p className="text-nx-primary font-mono">{host.php_version}</p>
            </div>
          </div>
        </div>}
      </div>
      {confirmRestart && <DestructiveActionDialog title={t('server_health.restart')}
        body={t('server_health.restart_body')} cancelLabel={t('common.cancel')} confirmLabel={t('server_health.restart')}
        workingLabel={t('server_health.requesting')} retryLabel={t('server_health.request_again')} working={restarting}
        error={restartError ? t('server_health.request_failure') : undefined}
        onCancel={() => setConfirmRestart(false)} onConfirm={() => void restart()} />}
    </AppLayout>
  );
};

export default ServerHealth;
