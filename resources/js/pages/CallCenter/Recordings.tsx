import React, { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Mic, Play, Download, Trash2 } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';

interface Recording {
  id: string;
  caller_id_number: string;
  destination_number: string;
  duration_seconds: number;
  started_at: string;
}

interface Props {
  can_access_media: boolean;
  recording_retention_days: number | null;
  pending_deletions: number;
  records: {
    data: Recording[];
    current_page: number;
    last_page: number;
    total: number;
  };
}

const fmtDuration = (s: number) => {
  const m = Math.floor(s / 60);
  const sec = s % 60;
  return `${m}:${String(sec).padStart(2, '0')}`;
};

const RecordingsPage: React.FC<Props> = ({ records, can_access_media, recording_retention_days, pending_deletions }) => {
  const { t } = useTranslation();
  const [playing, setPlaying] = useState<string | null>(null);
  const [removing, setRemoving] = useState<string | null>(null);
  const [failure, setFailure] = useState('');
  const policy = useForm<{ days: string | null }>({ days: recording_retention_days?.toString() ?? null });

  function remove(record: string) {
    if (!window.confirm(t('recordings.confirm_delete'))) return;
    setFailure('');
    setRemoving(record);
    router.delete(`/call-center/recordings/${record}`, {
      preserveScroll: true,
      onError: errors => setFailure(errors.recording ?? t('recordings.delete_failed')),
      onFinish: () => setRemoving(null),
    });
  }

  return (
    <AppLayout title="Call Recordings">
      <Head title="Call Recordings" />

      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">Call Recordings</h1>
          <p className="nx-page-subtitle">{records.total} recordings stored</p>
        </div>
      </div>

      <div className="p-6 nx-animate-in space-y-4">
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
        {failure && <p role="alert" className="nx-error">{failure}</p>}
        {pending_deletions > 0 && <p role="status" className="text-sm text-nx-muted">{t('recordings.pending', { count: pending_deletions })}</p>}
        <div className="nx-card overflow-hidden">
          <table className="nx-table">
            <thead>
              <tr>
                <th>Caller</th>
                <th>Destination</th>
                <th>Duration</th>
                <th>Date</th>
                <th className="text-end pe-4">Play</th>
              </tr>
            </thead>
            <tbody>
              {records.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <Mic className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    No recordings found.
                  </td>
                </tr>
              )}
              {records.data.map(r => (
                <tr key={r.id}>
                  <td className="font-mono text-sm">{r.caller_id_number}</td>
                  <td className="font-mono text-sm">{r.destination_number}</td>
                  <td className="text-nx-secondary">{fmtDuration(r.duration_seconds)}</td>
                  <td className="text-xs text-nx-muted">{r.started_at}</td>
                  <td>
                    {can_access_media && (
                      <div className="flex items-center justify-end gap-2 pe-2">
                        {playing === r.id
                          ? <audio controls autoPlay src={`/call-center/recordings/${r.id}/media`} aria-label="Call recording" />
                          : (
                            <button className="nx-btn-ghost p-1.5" title="Play recording" onClick={() => setPlaying(r.id)}>
                              <Play className="w-3.5 h-3.5" style={{ color: 'var(--nx-green)' }} />
                            </button>
                          )}
                        <a href={`/call-center/recordings/${r.id}/media?download=1`} className="nx-btn-ghost p-1.5" title="Download">
                          <Download className="w-3.5 h-3.5" />
                        </a>
                        <button className="nx-btn-ghost p-1.5" type="button" disabled={removing === r.id}
                          aria-label={t('recordings.delete')} title={t('recordings.delete')} onClick={() => remove(r.id)}>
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
              <span>Page {records.current_page} / {records.last_page}</span>
            </div>
          )}
        </div>
      </div>
    </AppLayout>
  );
};

export default RecordingsPage;
