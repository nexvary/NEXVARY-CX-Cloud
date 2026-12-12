import { ProductIcon as Icon, type ProductIconName as IconName } from '@/components/icons/ProductIcon';
import { useEffect, useRef, useState } from 'react';
import { Button, ConfirmAction, NxCard, Progress, StatusBadge } from './primitives';

export const releaseChannels = ['stable', 'beta', 'development', 'enterprise'] as const;
export type ReleaseChannel = typeof releaseChannels[number];
export type UpdateLocale = 'en' | 'ar';
export type UpdateAction = 'install' | 'rollback';
export type UpdateStep = 'download' | 'verification' | 'backup' | 'installation' | 'health' | 'rollback';
export type UpdateStatus = 'pending' | 'running' | 'passed' | 'failed' | 'unavailable' | 'canceled';
export type UpdateFailure = 'transport' | 'integrity' | 'storage' | 'permission';
export type UpdateReport = {
  installed: string | null;
  downloadUrl?: string;
  releases?: readonly { version: string; url: string; publishedAt: string }[];
  available?: string;
  managedReleases?: readonly string[];
  channel: ReleaseChannel;
  notes?: string;
  maintenance: boolean;
  rollbackAvailable?: boolean;
  stages: Readonly<Partial<Record<UpdateStep, { status: UpdateStatus; progress?: number; reason?: UpdateFailure }>>>;
  history: readonly { id: string; version: string; action: UpdateAction; recordedAt: string }[];
};
export type UpdateSource = {
  mode: 'example' | 'service';
  check: (channel: ReleaseChannel, signal: AbortSignal) => Promise<UpdateReport>;
  cancellableDownload?: boolean;
  permittedActions?: ReadonlySet<UpdateAction>;
  run?: (action: UpdateAction, release: { channel: ReleaseChannel; installed: string | null; available?: string },
    signal: AbortSignal, onReport: (report: UpdateReport) => void) => Promise<UpdateReport>;
};

const en = {
  title: 'Update center', current: 'Installed version', available: 'Available version', channel: 'Release channel',
  stable: 'Stable', beta: 'Beta', development: 'Development', enterprise: 'Enterprise', notes: 'Release notes',
  check: 'Check for updates', checking: 'Checking for updates', install: 'Install', rollback: 'Rollback',
  installPrompt: 'Confirm installation', rollbackPrompt: 'Confirm rollback', cancel: 'Cancel',
  approval: 'The release service must authorize and validate this request.', sample: 'Simulated data',
  maintenance: 'Maintenance status', enabled: 'Enabled', disabled: 'Inactive', stages: 'Update stages',
  download: 'Download', verification: 'Package verification', backup: 'Backup', installation: 'Installation',
  health: 'Health checks', pending: 'Pending', running: 'Running', passed: 'Passed', failed: 'Failed', unavailable: 'Unavailable',
  canceled: 'Canceled', cancelDownload: 'Cancel download', transport: 'Download interrupted', integrity: 'Integrity check failed',
  storage: 'Storage unavailable', permission: 'Access denied',
  history: 'Update history', unknown: 'Unknown', error: 'The release service could not complete the request.',
};
const ar: Record<keyof typeof en, string> = {
  title: 'مركز التحديثات', current: 'الإصدار المثبّت', available: 'الإصدار المتاح', channel: 'قناة الإصدار',
  stable: 'مستقرة', beta: 'تجريبية', development: 'تطوير', enterprise: 'مؤسسية', notes: 'ملاحظات الإصدار',
  check: 'تحقق من التحديثات', checking: 'جارٍ التحقق من التحديثات', install: 'ثبّت', rollback: 'تراجع',
  installPrompt: 'أكّد التثبيت', rollbackPrompt: 'أكّد التراجع', cancel: 'إلغاء',
  approval: 'يجب أن تخوّل خدمة الإصدارات هذا الطلب وتتحقق منه.', sample: 'بيانات محاكية',
  maintenance: 'حالة الصيانة', enabled: 'مفعّلة', disabled: 'غير نشطة', stages: 'مراحل التحديث',
  download: 'التنزيل', verification: 'التحقق من الحزمة', backup: 'النسخة الاحتياطية', installation: 'التثبيت',
  health: 'فحوص السلامة', pending: 'قيد الانتظار', running: 'جارٍ التنفيذ', passed: 'ناجح', failed: 'فشل', unavailable: 'غير متاح',
  canceled: 'أُلغي', cancelDownload: 'ألغِ التنزيل', transport: 'انقطع التنزيل', integrity: 'فشل فحص السلامة',
  storage: 'التخزين غير متاح', permission: 'الوصول مرفوض',
  history: 'سجل التحديثات', unknown: 'غير معروف', error: 'تعذر على خدمة الإصدارات إكمال الطلب.',
};

const failureCodes: readonly UpdateFailure[] = ['transport', 'integrity', 'storage', 'permission'];
const stepIcons = { download: 'download', verification: 'certificate', backup: 'backup',
  installation: 'package', health: 'pulse', rollback: 'restore' } as const satisfies Record<UpdateStep, IconName>;
const stepIds: UpdateStep[] = ['download', 'verification', 'backup', 'installation', 'health', 'rollback'];

export function UpdateCenter({ locale, initial, source }: { locale: UpdateLocale; initial: UpdateReport; source?: UpdateSource }) {
  const t = locale === 'ar' ? ar : en;
  const [report, setReport] = useState(initial);
  const [channel, setChannel] = useState(initial.channel);
  const [busy, setBusy] = useState(false);
  const [checking, setChecking] = useState(false);
  const [error, setError] = useState(false);
  const current = useRef<AbortController | null>(null);
  const download = useRef<{ before: UpdateReport; progress?: number } | null>(null);
  const [canCancel, setCanCancel] = useState(false);
  useEffect(() => () => current.current?.abort(), []);
  const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' });

  async function check() {
    if (!source || current.current) return;
    const controller = new AbortController();
    current.current = controller;
    setBusy(true);
    setChecking(true);
    setError(false);
    try {
      const next = await source.check(channel, controller.signal);
      if (!controller.signal.aborted) { setReport(next); setChannel(next.channel); }
    } catch {
      if (!controller.signal.aborted) { setChannel(report.channel); setError(true); }
    } finally {
      if (!controller.signal.aborted) { current.current = null; setBusy(false); setChecking(false); }
    }
  }

  async function run(action: UpdateAction) {
    if (!source?.run || !source.permittedActions?.has(action) || current.current) throw new Error('Unavailable');
    const controller = new AbortController();
    current.current = controller;
    setBusy(true);
    setError(false);
    const prior = report;
    try {
      const intent = { channel: report.channel, installed: report.installed, available: report.available };
      const next = await source.run(action, intent, controller.signal, (progress) => {
        if (controller.signal.aborted) return;
        const stage = progress.stages.download;
        const cancellable = action === 'install' && source.cancellableDownload && stage?.status === 'running' &&
          stepIds.slice(1).every((step) => ['pending', 'unavailable'].includes(progress.stages[step]?.status ?? 'unavailable'));
        download.current = cancellable ? { before: prior, progress: stage?.progress } : null;
        setCanCancel(Boolean(cancellable));
        setReport({ ...progress, installed: intent.installed });
      });
      if (!controller.signal.aborted) { setReport(next); setChannel(next.channel); }
    } catch {
      if (!controller.signal.aborted) setError(true);
    } finally {
      if (!controller.signal.aborted) {
        current.current = null;
        download.current = null;
        setCanCancel(false);
        setBusy(false);
      }
    }
  }

  function cancelDownload() {
    const operation = download.current;
    if (!operation || !current.current) return;
    current.current.abort();
    current.current = null;
    download.current = null;
    setReport({ ...operation.before, stages: { ...operation.before.stages,
      download: { status: 'canceled', progress: operation.progress } } });
    setCanCancel(false);
    setBusy(false);
  }

  const actions = source?.run ? ['install', 'rollback'] as const : [];
  return <div className="nx-update-center">
    <NxCard className="nx-template-card">
      <div className="nx-chart-header"><h2><Icon name="package" size={20} /> {t.title}</h2>{source?.mode === 'example' && <StatusBadge>{t.sample}</StatusBadge>}</div>
      <dl className="developer-details">
        <div><dt>{t.current}</dt><dd><bdi>{report.installed ?? t.unknown}</bdi></dd></div>
        <div><dt>{t.available}</dt><dd><bdi>{report.available ?? t.unknown}</bdi></dd></div>
        <div><dt>{t.maintenance}</dt><dd>{report.maintenance ? t.enabled : t.disabled}</dd></div>
      </dl>
      <div className="nx-chart-controls">
        <label>{t.channel} <select value={channel} disabled={busy || !source}
          onChange={(event) => setChannel(event.target.value as ReleaseChannel)}>
          {releaseChannels.map((entry) => <option key={entry} value={entry}>{t[entry]}</option>)}
        </select></label>
        <Button onClick={() => void check()} loading={checking} loadingLabel={t.checking} disabled={busy || !source}><Icon name="search" size={16} /> {t.check}</Button>
        {actions.map((action) => <ConfirmAction key={action} trigger={t[action]}
          title={action === 'install' ? t.installPrompt : t.rollbackPrompt} description={t.approval}
          cancel={t.cancel} confirm={t[action]} disabled={busy || channel !== report.channel || !source?.run ||
            !source.permittedActions?.has(action) || (action === 'install' && !report.available) || (action === 'rollback' && !report.rollbackAvailable)}
          onConfirm={() => { void run(action).catch(() => setError(true)); }} />)}
        {canCancel && <Button onClick={cancelDownload}>{t.cancelDownload}</Button>}
      </div>
      {error && <p role="alert">{t.error}</p>}
      {report.downloadUrl && <a className="nx-btn-secondary" href={report.downloadUrl} rel="noreferrer" target="_blank"><Icon name="download" size={16} />{t.download}</a>}
      {report.notes && <section className="nx-update-notes"><h3>{t.notes}</h3><p>{report.notes}</p></section>}
    </NxCard>
    {source?.run && <NxCard className="nx-template-card">
      <h2>{t.stages}</h2>
      <ul className="nx-security-records">{stepIds.map((id) => {
        const stage = report.stages[id];
        const { status = 'unavailable', progress } = stage ?? {};
        const percentage = typeof progress === 'number' && Number.isFinite(progress) ? Math.max(0, Math.min(100, progress)) : undefined;
        const reason = stage?.reason && failureCodes.includes(stage.reason) ? stage.reason : undefined;
        return <li key={id} aria-label={t[id]}><strong><Icon name={stepIcons[id]} size={16} /> {t[id]}</strong>
          {percentage !== undefined && <Progress label={t[id]} value={percentage} />}
          <StatusBadge tone={status === 'passed' ? 'good' : status === 'failed' ? 'critical' : 'neutral'}>{t[status] ?? t.unavailable}</StatusBadge>
          {status === 'failed' && reason && <span>{t[reason]}</span>}
        </li>;
      })}</ul>
    </NxCard>}
    <NxCard className="nx-template-card">
      <h2><Icon name="history" size={20} /> {t.history}</h2>
      {!report.history.length && <p>{t.unavailable}</p>}
      {Boolean(report.releases?.length) && <ul className="nx-security-records">{report.releases?.map(release => <li key={release.url}><a className="underline" href={release.url} target="_blank" rel="noreferrer"><bdi>{release.version}</bdi></a><time dateTime={release.publishedAt}>{date.format(new Date(release.publishedAt))}</time></li>)}</ul>}
      <ul className="nx-security-records">{report.history.map((entry) => {
        const recordedAt = new Date(entry.recordedAt);
        return <li key={entry.id}><span>{t[entry.action]} · <bdi>{entry.version}</bdi></span>
          {Number.isFinite(recordedAt.valueOf()) && <time dateTime={recordedAt.toISOString()}><bdi>{date.format(recordedAt)}</bdi></time>}
        </li>;
      })}</ul>
    </NxCard>
  </div>;
}
