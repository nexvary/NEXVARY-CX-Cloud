import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { PhoneCall, PhoneOff, Clock, RefreshCw } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';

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
  active_calls: ActiveCall[];
  can_hangup: boolean;
  consultation_extensions: { id: string; number: string; description?: string }[];
}

type ConsultationState = 'starting' | 'ringing' | 'consulting' | 'completed' | 'restored' | 'ended';
interface Consultation { id: string; state: ConsultationState; destination: string }
const OPEN_CONSULTATIONS: ConsultationState[] = ['starting', 'ringing', 'consulting'];

const LiveCalls: React.FC<Props> = ({ active_calls, can_hangup, consultation_extensions }) => {
  const { t } = useTranslation();
  const [hangupError, setHangupError] = useState(false);
  const [calls, setCalls] = useState(active_calls);
  const [lastRefresh, setLastRefresh] = useState(new Date());
  const [selected, setSelected] = useState<ActiveCall | null>(null);
  const [operator, setOperator] = useState('');
  const [destination, setDestination] = useState('');
  const [consultation, setConsultation] = useState<Consultation | null>(null);
  const [working, setWorking] = useState(false);
  const [consultationError, setConsultationError] = useState<string>();
  const consultationId = consultation && OPEN_CONSULTATIONS.includes(consultation.state) ? consultation.id : null;

  useEffect(() => {
    const interval = setInterval(() => {
      router.reload({ only: ['active_calls'], onSuccess: (page) => {
        const props = page.props as unknown as Props;
        setCalls(props.active_calls);
        setLastRefresh(new Date());
      }});
    }, 5000);
    return () => clearInterval(interval);
  }, []);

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

  const handleHangup = async (uuid: string) => {
    if (!confirm(t('live_call_hangup_confirm'))) return;
    setHangupError(false);

    try {
      await axios.delete(`/call-center/live/${encodeURIComponent(uuid)}`);
      setCalls(prev => prev.filter(call => call.uuid !== uuid));
    } catch {
      setHangupError(true);
    }
  };

  return (
    <AppLayout title="Live Calls">
      <Head title="Live Calls" />

      <div className="nx-page-header flex items-center justify-between">
        <div>
          <h1 className="nx-page-title">Live Calls</h1>
          <p className="nx-page-subtitle">
            <span
              className="nx-dot nx-dot-green me-1.5 inline-block"
              style={{ animation: 'pulse 2s infinite' }}
            />
            {calls.length} active call{calls.length !== 1 ? 's' : ''} — auto-refreshes every 5s
          </p>
        </div>
        <div className="flex items-center gap-2 text-xs text-nx-muted">
          <RefreshCw className="w-3.5 h-3.5" />
          Last: {lastRefresh.toLocaleTimeString()}
        </div>
      </div>

      <div className="p-6 nx-animate-in">
        {hangupError && <p role="alert" className="nx-error mb-4">{t('live_call_hangup_failed')}</p>}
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
              <button type="submit" className="nx-btn-primary" disabled={working || !destination}>{t('live_consultation.start')}</button>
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
        {calls.length === 0 ? (
          <div className="nx-card p-16 text-center">
            <PhoneCall className="w-12 h-12 mx-auto mb-4 opacity-20" />
            <p className="text-nx-muted text-sm">No active calls at this moment</p>
          </div>
        ) : (
          <div className="grid gap-3">
            {calls.map(call => (
              <div key={call.uuid} className="nx-card p-4 flex items-center gap-4">
                <div
                  className="w-10 h-10 rounded-full flex items-center justify-center shrink-0"
                  style={{ background: 'var(--nx-green-muted)' }}
                >
                  <PhoneCall className="w-5 h-5" style={{ color: 'var(--nx-green)' }} />
                </div>

                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-3">
                    <span className="font-mono font-semibold text-nx-primary">
                      {call.caller_id_number ?? 'Unknown'}
                    </span>
                    {call.caller_id_name && (
                      <span className="text-sm text-nx-secondary">({call.caller_id_name})</span>
                    )}
                    <span className="text-nx-muted text-sm">→</span>
                    <span className="font-mono text-nx-primary">{call.destination_number ?? '—'}</span>
                  </div>
                  <div className="flex items-center gap-2 mt-1 text-xs text-nx-muted">
                    <Clock className="w-3 h-3" />
                    <span>{call.created ?? 'connecting'}</span>
                    <span className="nx-badge nx-badge-green nx-call-active">
                      {call.state ?? 'ACTIVE'}
                    </span>
                  </div>
                </div>

                {can_hangup && (
                  <div className="flex flex-wrap justify-end gap-2">
                    {call.b_uuid && consultation_extensions.length > 0 && (
                      <button type="button" className="nx-btn-secondary" disabled={working || consultation !== null}
                        onClick={() => { setSelected(call); setOperator(call.b_uuid ?? ''); setDestination(''); setConsultationError(undefined); }}>
                        {t('live_consultation.start')}
                      </button>
                    )}
                  <button
                    onClick={() => handleHangup(call.uuid)}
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
