import React, { useRef, useState } from 'react';
import axios from 'axios';
import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Mic, Play } from 'lucide-react';
import { Download, Trash2 } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface Recording {
  id: string;
  caller_id_number: string;
  destination_number: string;
  duration_seconds: number;
  started_at: string;
}

interface Props {
  archiveEnabled?: boolean;
  filters?: { number?: string; uuid?: string; direction?: string; min_seconds?: string; max_seconds?: string; from?: string; to?: string };
  holds: { data: { record_id: string; held_at: string }[]; prev_page_url: string | null; next_page_url: string | null } | null;
  can_access_media: boolean;
  recording_retention_days: number | null;
  pending_deletions: number;
  recording_consent: ConsentOptions | null;
  recording_quota?: QuotaSummary | null;
  records: {
    data: Recording[];
    next_page_url?: string | null;
    prev_page_url?: string | null;
    current_page: number;
    last_page: number;
    total: number;
  };
}

interface QuotaSummary {
  limit_mib: number | null;
  used_bytes: number | null;
  status: 'unlimited' | 'ok' | 'warning' | 'full' | 'unavailable';
}

function RecordingQuota({ summary, ar }: { summary: QuotaSummary; ar: boolean }) {
  const form = useForm({ limit_mib: summary.limit_mib?.toString() ?? '' });
  const used = summary.used_bytes;
  const format = new Intl.NumberFormat(ar ? 'ar' : 'en', { maximumFractionDigits: 2 });
  return (
    <form className="nx-card p-4 space-y-3" onSubmit={event => {
      event.preventDefault();
      form.patch('/call-center/recordings/quota', { preserveScroll: true });
    }}>
      <label className="nx-label">
        {ar ? 'حصة تسجيلات المؤسسة المحلية (MiB)' : 'Organization recording quota (MiB)'}
        <input className="nx-input" type="number" min="1" max="1048576" value={form.data.limit_mib}
          onChange={event => form.setData('limit_mib', event.target.value)} />
      </label>
      <p className="text-sm text-nx-muted">{ar
        ? 'اتركها فارغة لإلغاء الحد. تُطبّق السياسة كل دقيقة. يحجز المقسم مساحة للصوت والتشفير قبل التسجيل. تتوقف عملية التسجيل بعد المدة المتاحة أو ساعة على الأكثر، وتستمر المكالمة.'
        : 'Leave blank for no limit. Policy updates run every minute. Each recording reserves space for audio and encryption. Recording stops when the reserved time ends, up to one hour. The call continues.'}</p>
      {used !== null && summary.limit_mib !== null && <div>
        <p>{ar ? 'المساحة المستخدمة والمحجوزة' : 'Storage used and reserved'} <bdi>{format.format(used / 1048576)} / {format.format(summary.limit_mib)} MiB</bdi></p>
        <progress aria-label={ar ? 'استخدام حصة التسجيلات' : 'Recording quota usage'} className="w-full"
          max={summary.limit_mib * 1048576} value={Math.min(used, summary.limit_mib * 1048576)} />
      </div>}
      {summary.status === 'warning' && <p role="alert">{ar ? 'بلغ استهلاك حصة التسجيلات ٩٠٪ أو أكثر.' : 'Recording storage is at least 90% full.'}</p>}
      {summary.status === 'full' && <p role="alert">{ar ? 'بلغت حصة التسجيلات حدها. حرّر مساحة أو ارفع الحد لاستئناف التسجيلات الجديدة.' : 'Quota reached. Free space or raise the limit to resume new recordings.'}</p>}
      {summary.status === 'unavailable' && <p role="alert">{ar ? 'تعذّر حساب الاستخدام. تحقق من مجلد التسجيلات قبل استئناف التسجيل.' : 'Cannot measure usage. Check the recording directory before resuming recording.'}</p>}
      {form.errors.limit_mib && <p role="alert" className="nx-error">{form.errors.limit_mib}</p>}
      <button className="nx-btn-secondary" type="submit" disabled={form.processing}>{ar ? 'حفظ الحصة' : 'Save quota'}</button>
    </form>
  );
}

interface ConsentOptions {
  manual: boolean;
  extension_id: string | null;
  active: boolean;
  extensions: { id: string; number: string }[];
}

function RecordingConsent({ options }: { options: ConsentOptions }) {
  const { t } = useTranslation();
  const { i18n } = useTranslation();
  const policy = useForm<{ manual: boolean; extension_id: string; notice: File | null }>({ manual: options.manual, extension_id: options.extension_id ?? '', notice: null });

  return (
    <form className="nx-card p-4 space-y-3" onSubmit={event => {
      event.preventDefault();
      policy.post('/call-center/recordings/consent', { preserveScroll: true, forceFormData: true, onSuccess: () => policy.reset('notice') });
    }}>
      <label className="nx-label">
        {t('recordings.consent_extension')}
        <select className="nx-input" value={policy.data.extension_id} onChange={event => policy.setData('extension_id', event.target.value)}>
          <option value="">{t('recordings.consent_disabled')}</option>
          {options.extension_id && !options.extensions.some(extension => extension.id === options.extension_id) && (
            <option value={options.extension_id}>{t('recordings.consent_unavailable')}</option>
          )}
          {options.extensions.map(extension => <option key={extension.id} value={extension.id}>{extension.number}</option>)}
        </select>
      </label>
      {policy.data.extension_id && (
        <label className="nx-label">
          {t('recordings.consent_notice')}
          <input className="nx-input" type="file" accept="audio/wav,.wav" required={!options.extension_id}
            onChange={event => policy.setData('notice', event.target.files?.[0] ?? null)} />
          <span className="text-sm text-nx-muted">{t('recordings.consent_notice_hint')}</span>
        </label>
      )}
      {policy.data.extension_id && <label className="flex gap-2">
        <input type="checkbox" checked={policy.data.manual} onChange={e => policy.setData('manual', e.target.checked)} />
        {i18n.language.startsWith('ar') ? 'بدء يدوي من الامتداد بعد موافقة الطرفين بالضغط على ‎*8 أثناء المكالمة. لإخفاء الصوت اضغط ‎*6 ولإعادته ‎*7. تبقى فترة الإخفاء صامتة في الملف.' : 'Manual start after both parties agree. On the extension press *8 to start, *6 to mask both sides with silence and *7 to resume.'}
      </label>}
      {(policy.errors.notice || policy.errors.extension_id) && <p role="alert" className="nx-error">{policy.errors.notice ?? policy.errors.extension_id}</p>}
      {options.extension_id && <p role="status" className="text-sm text-nx-muted">
        {t(options.active ? 'recordings.consent_active' : 'recordings.consent_pending')}
      </p>}
      <button className="nx-btn-secondary" type="submit" disabled={policy.processing}>{t('recordings.save_consent')}</button>
    </form>
  );
}

const fmtDuration = (s: number) => {
  const m = Math.floor(s / 60);
  const sec = s % 60;
  return `${m}:${String(sec).padStart(2, '0')}`;
};

function RecordingPlayer({ id, ar }: { id: string; ar: boolean }) {
  const audio = useRef<HTMLAudioElement>(null);
  const [ready, setReady] = useState(false);
  const [failed, setFailed] = useState(false);
  const [rate, setRate] = useState(1);
  function seek(delta: number) {
    const player = audio.current;
    if (player && Number.isFinite(player.duration)) {
      player.currentTime = Math.min(player.duration, Math.max(0, player.currentTime + delta));
    }
  }
  return (
    <div className="space-y-2">
      <audio ref={audio} controls autoPlay src={`/call-center/recordings/${id}/media`}
        aria-label={ar ? 'مشغل التسجيل' : 'Recording player'}
        onLoadedMetadata={() => setReady(true)}
        onRateChange={event => setRate(event.currentTarget.playbackRate)}
        onError={() => setFailed(true)} />
      <div className="flex items-center gap-2">
        <button className="nx-btn-secondary" type="button" disabled={!ready || failed}
          onClick={() => seek(-10)}>{ar ? 'إرجاع 10 ثوانٍ' : 'Back 10 seconds'}</button>
        <select aria-label={ar ? 'سرعة التشغيل' : 'Playback speed'} value={rate} disabled={!ready || failed}
          onChange={event => { if (audio.current) audio.current.playbackRate = Number(event.target.value); }}>
          {[0.5, 0.75, 1, 1.25, 1.5, 1.75, 2].map(speed => <option key={speed} value={speed}>{speed}×</option>)}
        </select>
        <button className="nx-btn-secondary" type="button" disabled={!ready || failed}
          onClick={() => seek(10)}>{ar ? 'تقديم 10 ثوانٍ' : 'Forward 10 seconds'}</button>
      </div>
      {failed && <p role="alert">{ar ? 'تعذر تشغيل هذا التسجيل.' : 'Cannot play this recording.'}</p>}
    </div>
  );
}

const RecordingsPage: React.FC<Props> = ({ records, archiveEnabled, filters, holds, can_access_media, recording_retention_days, pending_deletions, recording_consent, recording_quota }) => {
  const { t } = useTranslation();
  const { i18n } = useTranslation();
  const ar = i18n.language.startsWith('ar');
  function changeHold(id: string, enabled: boolean) {
    const question = enabled
      ? (ar ? 'منع حذف التسجيل حتى رفع الحماية؟' : 'Protect this recording from deletion until released?')
      : (ar ? 'رفع الحماية؟ قد يُحذف التسجيل فورًا وفق سياسة الاحتفاظ.' : 'Release this hold? Retention may delete this recording immediately.');
    if (window.confirm(question)) router.patch('/call-center/recordings/' + id + '/hold', { enabled }, { preserveScroll: true });
  }
  const [playing, setPlaying] = useState<string | null>(null);
  const [selected, setSelected] = useState<string | null>(null);
  const [removing, setRemoving] = useState(false);
  const [failed, setFailed] = useState(false);
  const heading = useRef<HTMLHeadingElement>(null);
  const [archive, choose] = useState<string[]>([]);
  const [saving, setSaving] = useState(false);
  const [archiveError, setArchiveError] = useState(false);
  const search = useForm({ number: filters?.number ?? '', uuid: filters?.uuid ?? '',
    direction: filters?.direction ?? '', min_seconds: filters?.min_seconds ?? '', max_seconds: filters?.max_seconds ?? '', from: filters?.from ?? '', to: filters?.to ?? '' });
  async function downloadSelected() {
    if (saving || !archive.length) return;
    setSaving(true);
    setArchiveError(false);
    try {
      const result = await axios.post('/call-center/recordings/archive', { ids: archive }, { responseType: 'blob', headers: { Accept: 'application/json' } });
      if (!(result.data instanceof Blob) || result.data.size < 22 || result.data.type.includes('html')) throw new Error();
      const url = URL.createObjectURL(result.data);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'recordings.zip';
      link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 60000);
      choose([]);
    } catch { setArchiveError(true); }
    finally { setSaving(false); }
  }
  const policy = useForm<{ days: string | null }>({ days: recording_retention_days?.toString() ?? null });

  async function remove() {
    if (!selected || removing) return;
    setRemoving(true);
    setFailed(false);
    try {
      await axios.delete(`/call-center/recordings/${selected}`, { headers: { Accept: 'application/json' } });
      if (playing === selected) setPlaying(null);
      setSelected(null);
      router.reload({ only: ['records', 'pending_deletions'], onFinish: () => heading.current?.focus() });
    } catch {
      setFailed(true);
    } finally {
      setRemoving(false);
    }
  }

  return (
    <AppLayout title={t('recordings.title')}>
      <Head title={t('recordings.title')} />

      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 ref={heading} tabIndex={-1} className="nx-page-title">{t('recordings.title')}</h1>
          <p className="nx-page-subtitle">{t('recordings.stored_count', { count: records.total })}</p>
        </div>
      </div>

      <div className="p-6 nx-animate-in space-y-4">
        {holds && holds.data.length > 0 && <section className="nx-card p-4">
          <h2>{ar ? 'تسجيلات محمية من الحذف' : 'Legal holds'}</h2>
          {holds.data.map(h => <div key={h.record_id} className="flex flex-wrap items-center gap-2">
            <bdi>{h.record_id}</bdi><time>{h.held_at}</time>
            <button className="nx-btn-secondary" onClick={() => changeHold(h.record_id, false)}>{ar ? 'رفع الحماية' : 'Release hold'}</button>
          </div>)}
          {holds.prev_page_url && <a href={holds.prev_page_url}>{ar ? 'السابق' : 'Previous'}</a>}
          {holds.next_page_url && <a href={holds.next_page_url}>{ar ? 'التالي' : 'Next'}</a>}
        </section>}
        {recording_quota && <RecordingQuota summary={recording_quota} ar={ar} />}
        {recording_consent && <RecordingConsent options={recording_consent} />}
        {can_access_media && (
          <form className="nx-card p-4 flex flex-wrap items-end gap-4" onSubmit={event => {
            event.preventDefault();
            policy.patch('/call-center/recordings/retention', { preserveScroll: true });
          }}>
            <label className="nx-label">
              {t('recordings.retention_days')}
              <input className="nx-input" type="number" min="1" max="3650" value={policy.data.days ?? ''}
                onChange={event => policy.setData('days', event.target.value || null)} />
              <span className="text-sm text-nx-muted">{t('recordings.retention_hint')}</span>
            </label>
            <button className="nx-btn-secondary" type="submit" disabled={policy.processing}>{t('recordings.save_retention')}</button>
            {policy.errors.days && <p role="alert" className="nx-error">{policy.errors.days}</p>}
          </form>
        )}
        {pending_deletions > 0 && <p role="status" className="text-sm text-nx-muted">{t('recordings.pending', { count: pending_deletions })}</p>}
        <form className="nx-card flex flex-wrap items-end gap-3 p-4" onSubmit={event => {
          event.preventDefault();
          search.get('/call-center/recordings', { preserveState: true, onSuccess: () => { choose([]); setPlaying(null); } });
        }}>
          {(['number', 'uuid', 'from', 'to'] as const).map((field, i) => <label className="grid gap-1" key={field}>
            {(ar ? ['رقم المتصل أو الوجهة', 'معرف المكالمة', 'من', 'إلى'] : ['Exact caller or destination', 'Call UUID', 'From', 'To'])[i]}
            <input className="nx-input" type={i > 1 ? 'date' : 'text'} value={search.data[field]}
              onChange={event => search.setData(field, event.target.value)} />
          </label>)}
          <label className="grid gap-1">{ar ? 'اتجاه المكالمة' : 'Direction'}
            <select className="nx-input" value={search.data.direction} onChange={e => search.setData('direction', e.target.value)}>
              <option value="">{ar ? 'الكل' : 'All'}</option>
              <option value="inbound">{ar ? 'واردة' : 'Inbound'}</option>
              <option value="outbound">{ar ? 'صادرة' : 'Outbound'}</option>
              <option value="internal">{ar ? 'داخلية' : 'Internal'}</option>
            </select>
          </label>
          {(['min_seconds', 'max_seconds'] as const).map((key, i) => <label className="grid gap-1" key={key}>
            {(ar ? ['أقل مدة بالثواني', 'أقصى مدة بالثواني'] : ['Minimum seconds', 'Maximum seconds'])[i]}
            <input type="number" min="0" max="2147483647" className="nx-input" value={search.data[key]}
              onChange={e => search.setData(key, e.target.value)} />
          </label>)}
          <button type="submit" className="nx-btn-secondary">{ar ? 'بحث' : 'Search'}</button>
          <a href="/call-center/recordings">{ar ? 'مسح الفلاتر' : 'Clear filters'}</a>
          {Object.keys(search.errors).length > 0 && <p role="alert">{ar ? 'تحقق من حقول البحث والمدد' : 'Check filters and duration range'}</p>}
        </form>
        {archiveEnabled && <div className="flex flex-wrap gap-3">
          <button type="button" className="nx-btn-secondary" disabled={!archive.length || saving} onClick={() => void downloadSelected()}>
            {ar ? 'تنزيل المحدد' : 'Download selected'} ({archive.length}/10) · 25 MiB
          </button>
          {archiveError && <p role="alert">{ar ? 'تعذر تنزيل الأرشيف. تحقق من الحجم وصلاحية التسجيلات.' : 'Check size and recording availability.'}</p>}
        </div>}
        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('recordings.caller')}</th>
                <th>{t('recordings.destination')}</th>
                <th>{t('recordings.duration')}</th>
                <th>{t('recordings.date')}</th>
                <th className="text-end pe-4">{t('recordings.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {records.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <Mic className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    {t('recordings.empty')}
                  </td>
                </tr>
              )}
              {records.data.map(r => (
                <tr key={r.id}>
                  <td className="font-mono text-sm">{archiveEnabled && <input type="checkbox" className="me-2"
                    aria-label={(ar ? 'اختيار ' : 'Select ') + r.id} checked={archive.includes(r.id)}
                    disabled={saving || (!archive.includes(r.id) && archive.length >= 10)}
                    onChange={e => choose(e.target.checked ? [...archive, r.id] : archive.filter(id => id !== r.id))} />}{r.caller_id_number}</td>
                  <td className="font-mono text-sm">{r.destination_number}</td>
                  <td className="text-nx-secondary">{fmtDuration(r.duration_seconds)}</td>
                  <td className="text-xs text-nx-muted">{r.started_at}</td>
                  <td>
                    {can_access_media && (
                      <div className="flex items-center justify-end gap-2 pe-2">
                        {playing === r.id
                          ? <RecordingPlayer key={r.id} id={r.id} ar={ar} />
                          : (
                            <button className="nx-btn-ghost p-1.5" aria-label={t('recordings.play')} title={t('recordings.play')} onClick={() => setPlaying(r.id)}>
                              <Play className="w-3.5 h-3.5" style={{ color: 'var(--nx-green)' }} />
                            </button>
                          )}
                        <a href={`/call-center/recordings/${r.id}/media?download=1`} className="nx-btn-ghost p-1.5" aria-label={t('recordings.download')} title={t('recordings.download')}>
                          <Download className="w-3.5 h-3.5" />
                        </a>
                        <button className="nx-btn-secondary" onClick={() => changeHold(r.id, true)}
                          title={r.id}>{ar ? 'حماية من الحذف' : 'Legal hold'}</button>
                        <button className="nx-btn-ghost p-1.5" type="button" disabled={holds?.data.some(h => h.record_id === r.id)}
                          aria-label={t('recordings.delete')} title={t('recordings.delete')} onClick={() => { setFailed(false); setSelected(r.id); }}>
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

          {records.last_page > 1 && (
            <div className="px-4 py-3 border-t border-nx flex items-center justify-between text-sm text-nx-muted">
              {records.prev_page_url && <a href={records.prev_page_url}>{ar ? 'السابق' : 'Previous'}</a>}
              {records.next_page_url && <a href={records.next_page_url}>{ar ? 'التالي' : 'Next'}</a>}
              <span>{t('recordings.page', { current: records.current_page, total: records.last_page })}</span>
            </div>
          )}
        </div>
      </div>
      {selected && <DestructiveActionDialog title={t('recordings.delete')} body={t('recordings.confirm_delete')}
        cancelLabel={t('common.cancel')} confirmLabel={t('recordings.delete')}
        workingLabel={t('recordings.deleting')} retryLabel={t('recordings.retry_delete')}
        working={removing} error={failed ? t('recordings.delete_failed') : undefined}
        onCancel={() => setSelected(null)} onConfirm={() => void remove()} />}
    </AppLayout>
  );
};

export default RecordingsPage;
