import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { PhoneCall, PhoneOff, Clock } from 'lucide-react';
import { RefreshCw } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

interface ActiveCall {
  uuid: string;
  caller_id_name?: string;
  caller_id_number?: string;
  destination_number?: string;
  created?: string;
  state?: string;
  b_uuid?: string;
  cid_num?: string;
  dest?: string;
}

interface Props {
  active_calls: ActiveCall[] | null;
  can_hangup: boolean;
  consultation_extensions: { id: string; number: string; description?: string }[];
}

type ConsultationState = 'starting' | 'ringing' | 'consulting' | 'completed' | 'restored' | 'ended';
interface Consultation { id: string; state: ConsultationState; destination: string }
const OPEN_CONSULTATIONS: ConsultationState[] = ['starting', 'ringing', 'consulting'];

const LiveCalls: React.FC<Props> = ({ active_calls, can_hangup, consultation_extensions }) => {
  const { t, i18n } = useTranslation();
  const [hangupError, setHangupError] = useState(false);
  const [hangupTarget, setHangupTarget] = useState<ActiveCall | null>(null);
  const [hangingUp, setHangingUp] = useState(false);
  const hangupTrigger = useRef<HTMLButtonElement | null>(null);
  const heading = useRef<HTMLHeadingElement | null>(null);
  const [calls, setCalls] = useState(active_calls ?? []);
  const [snapshotFailed, setSnapshotFailed] = useState(active_calls === null);
  const [refreshing, setRefreshing] = useState(false);
  const [lastRefresh, setLastRefresh] = useState<Date | null>(active_calls === null ? null : new Date());
  const snapshot = useRef<AbortController | null>(null);
  const [selected, setSelected] = useState<ActiveCall | null>(null);
  const [operator, setOperator] = useState('');
  const [destination, setDestination] = useState('');
  const [consultation, setConsultation] = useState<Consultation | null>(null);
  const [working, setWorking] = useState(false);
  const [consultationError, setConsultationError] = useState<string>();
  const consultationId = consultation && OPEN_CONSULTATIONS.includes(consultation.state) ? consultation.id : null;

  const refresh = useCallback(async () => {
    if (snapshot.current) return;
    const controller = new AbortController();
    snapshot.current = controller;
    setRefreshing(true);
    try {
      const { data } = await axios.get<{ active_calls: ActiveCall[] }>('/call-center/live/snapshot', { signal: controller.signal });
      setCalls(data.active_calls);
      setLastRefresh(new Date());
      setSnapshotFailed(false);
    } catch (error) {
      if (!axios.isCancel(error)) setSnapshotFailed(true);
    } finally {
      if (snapshot.current === controller) {
        snapshot.current = null;
        setRefreshing(false);
      }
    }
  }, []);

  useEffect(() => {
    const interval = setInterval(() => { void refresh(); }, 5000);
    return () => {
      clearInterval(interval);
      snapshot.current?.abort();
      snapshot.current = null;
    };
  }, [refresh]);

  useEffect(() => {
    if (!consultationId || working) return;
    const controller = new AbortController();
    const interval = setInterval(async () => {
      try {
        const { data } = await axios.get<Consultation>(`/call-center/live/consultations/${consultationId}`, { signal: controller.signal });
        setConsultation(data);
      } catch (error) {
        if (!axios.isCancel(error) && axios.isAxiosError(error) && [403, 404].includes(error.response?.status ?? 0)) {
          setConsultation(null);
          setConsultationError(t('live_consultation.request_failed'));
        }
      }
    }, 2000);
    return () => { clearInterval(interval); controller.abort(); };
  }, [consultationId, working, t]);

  const consult = async (path: string, payload: Record<string, string> = {}) => {
    if (working) return;
    setWorking(true);
    setConsultationError(undefined);
    try {
      const { data } = await axios.post<Consultation>(`/call-center/live/${path}`, payload, { headers: { Accept: 'application/json' } });
      setConsultation(data);
      setSelected(null);
    } catch (error) {
      const message = axios.isAxiosError<{ message?: string }>(error) ? error.response?.data?.message : undefined;
      setConsultationError(message ?? t('live_consultation.request_failed'));
    } finally {
      setWorking(false);
    }
  };

  const readNumber = (call: ActiveCall) => call.caller_id_number ?? call.cid_num ?? t('live_calls.unknown');
  const closeHangup = (ended = false) => {
    setHangupTarget(null);
    requestAnimationFrame(() => {
      (ended ? heading.current : hangupTrigger.current ?? heading.current)?.focus();
    });
  };

  const handleHangup = async () => {
    if (!hangupTarget || hangingUp) return;
    setHangupError(false);
    setHangingUp(true);

    try {
      await axios.delete(`/call-center/live/${encodeURIComponent(hangupTarget.uuid)}`);
      snapshot.current?.abort();
      snapshot.current = null;
      setRefreshing(false);
      setCalls(prev => prev.filter(call => call.uuid !== hangupTarget.uuid));
      closeHangup(true);
    } catch {
      setHangupError(true);
    } finally {
      setHangingUp(false);
    }
  };

  return (
    <AppLayout title={t('live_calls.title')}>
      <Head title={t('live_calls.title')} />

      <div className="nx-page-header flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 ref={heading} tabIndex={-1} className="nx-page-title">{t('live_calls.title')}</h1>
          <p className="nx-page-subtitle">
            {snapshotFailed ? t('live_calls.unavailable') : t('live_calls.count', { count: calls.length })}
          </p>
          {lastRefresh && <p className="text-xs text-nx-secondary">
            {t('live_calls.updated', { time: lastRefresh.toLocaleTimeString(i18n.language) })}
          </p>}
        </div>
        <button type="button" className="nx-btn-secondary" disabled={refreshing} onClick={() => void refresh()}>
          <RefreshCw aria-hidden="true" className="w-3.5 h-3.5" />
          {t(refreshing ? 'live_calls.refreshing' : snapshotFailed ? 'live_calls.retry' : 'live_calls.refresh')}
        </button>
      </div>

      <div className="p-4 sm:p-6 nx-animate-in" aria-busy={refreshing}>
        {snapshotFailed && <p role="alert" className="nx-card mb-4 p-3 text-sm text-nx-primary">{t('live_calls.read_failed')}</p>}
        {hangupTarget && (
          <DestructiveActionDialog title={t('live_call_hangup_confirm')}
            body={t('live_calls.end_body', { caller: readNumber(hangupTarget) })}
            cancelLabel={t('common.cancel')} confirmLabel={t('live_call_hangup')} workingLabel={t('live_calls.ending')}
            retryLabel={t('live_calls.retry_end')} working={hangingUp}
            error={hangupError ? t('live_call_hangup_failed') : undefined}
            onCancel={() => closeHangup()} onConfirm={() => void handleHangup()} />
        )}
        {consultationError && <p role="alert" className="nx-error mb-4">{consultationError}</p>}
        {selected && (
          <form className="nx-card mb-4 space-y-3 p-4" onSubmit={event => {
            event.preventDefault();
            void consult(`${operator}/consultations`, { extension_id: destination });
          }}>
            <h2 className="font-medium">{t('live_consultation.start')}</h2>
            <label className="block">
              <span className="nx-label">{t('live_consultation.operator')}</span>
              <select className="nx-input" value={operator} onChange={event => setOperator(event.target.value)} required>
                <option value={selected.uuid}>{t('live_consultation.calling_party', { number: selected.caller_id_number ?? selected.cid_num ?? '' })}</option>
                <option value={selected.b_uuid}>{t('live_consultation.called_party', { number: selected.destination_number ?? selected.dest ?? '' })}</option>
              </select>
            </label>
            <label className="block">
              <span className="nx-label">{t('live_consultation.destination')}</span>
              <select className="nx-input" value={destination} onChange={event => setDestination(event.target.value)} required>
                <option value="" />
                {consultation_extensions.map(extension => (
                  <option key={extension.id} value={extension.id}>{extension.number}{extension.description ? ` · ${extension.description}` : ''}</option>
                ))}
              </select>
            </label>
            <div className="flex flex-wrap gap-2">
              <button type="submit" className="nx-btn-primary" disabled={working || snapshotFailed || !destination}>{t('live_consultation.start')}</button>
              <button type="button" className="nx-btn-secondary" disabled={working} onClick={() => setSelected(null)}>{t('live_consultation.close')}</button>
            </div>
          </form>
        )}
        {consultation && (
          <section className="nx-card mb-4 space-y-3 p-4">
            <p role="status">{t(`live_consultation.${consultation.state}`)} · <bdi>{consultation.destination}</bdi></p>
            <div className="flex flex-wrap gap-2">
              {consultation.state === 'consulting' && (
                <button type="button" className="nx-btn-primary" disabled={working}
                  onClick={() => consult(`consultations/${consultation.id}/complete`)}>{t('live_consultation.complete')}</button>
              )}
              {(consultation.state === 'ringing' || consultation.state === 'consulting') && (
                <button type="button" className="nx-btn-secondary" disabled={working}
                  onClick={() => consult(`consultations/${consultation.id}/cancel`)}>{t('live_consultation.cancel')}</button>
              )}
              {!consultationId && <button type="button" className="nx-btn-secondary" onClick={() => setConsultation(null)}>{t('live_consultation.close')}</button>}
            </div>
          </section>
        )}
        {calls.length === 0 ? (!snapshotFailed && (
          <div className="nx-card p-16 text-center">
            <PhoneCall className="w-12 h-12 mx-auto mb-4 opacity-20" />
            <p className="text-nx-muted text-sm">{t('live_calls.empty')}</p>
          </div>
        )) : (
          <div className="grid gap-3">
            {calls.map(call => (
              <div key={call.uuid} className="nx-card p-4 grid grid-cols-[auto_minmax(0,1fr)] items-start gap-3 sm:grid-cols-[auto_minmax(0,1fr)_auto]">
                <div
                  className="w-10 h-10 rounded-full flex items-center justify-center shrink-0"
                  style={{ background: 'var(--nx-green-muted)' }}
                >
                  <PhoneCall className="w-5 h-5" style={{ color: 'var(--nx-green)' }} />
                </div>

                <div className="flex-1 min-w-0">
                  <div className="flex flex-wrap items-center gap-2 break-all">
                    <span className="font-mono font-semibold text-nx-primary">
                      <bdi>{readNumber(call)}</bdi>
                    </span>
                    {call.caller_id_name && (
                      <span className="text-sm text-nx-secondary">({call.caller_id_name})</span>
                    )}
                    <span className="text-nx-muted text-sm">→</span>
                    <span className="font-mono text-nx-primary"><bdi>{call.destination_number ?? call.dest ?? '—'}</bdi></span>
                  </div>
                  <div className="flex items-center gap-2 mt-1 text-xs text-nx-muted">
                    <Clock className="w-3 h-3" />
                    <span>{call.created ?? t('live_calls.connecting')}</span>
                    <span className="nx-badge nx-badge-green nx-call-active">
                      {call.state ?? t('live_calls.active')}
                    </span>
                  </div>
                </div>

                {can_hangup && (
                  <div className="col-span-full flex flex-wrap justify-end gap-2 sm:col-span-1">
                    {call.b_uuid && consultation_extensions.length > 0 && (
                      <button type="button" className="nx-btn-secondary" disabled={working || snapshotFailed || consultation !== null}
                        onClick={() => { setSelected(call); setOperator(call.b_uuid ?? ''); setDestination(''); setConsultationError(undefined); }}>
                        {t('live_consultation.start')}
                      </button>
                    )}
                  <button
                    type="button"
                    disabled={snapshotFailed || hangupTarget !== null}
                    onClick={event => {
                      hangupTrigger.current = event.currentTarget;
                      setHangupError(false);
                      setHangupTarget(call);
                    }}
                    className="nx-btn-danger gap-1.5 text-xs py-1.5"
                    title={t('live_call_hangup')}
                  >
                    <PhoneOff className="w-3.5 h-3.5" />
                    {t('live_call_hangup')}
                  </button>
                  </div>
                )}
              </div>
            ))}
          </div>
        )}
      </div>
    </AppLayout>
  );
};

export default LiveCalls;
