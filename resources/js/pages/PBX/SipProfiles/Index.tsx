import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { Settings, Zap, ZapOff } from 'lucide-react';
import { Plus, Edit } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface SipProfile {
  id: string; name: string; type: string; sip_port: number | null;
  sip_ip: string | null; nat_enabled: boolean; tls_enabled: boolean;
  srtp_mode: string; enabled: boolean;
}
interface Props { profiles: SipProfile[]; }
interface ListenerStatus { running: boolean; status: string; listener_matches?: boolean; }

const SipProfilesIndex: React.FC<Props> = ({ profiles }) => {
  const { t } = useTranslation();
  const [pending, setPending] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [observed, setObserved] = useState<Record<string, ListenerStatus>>({});

  const changeState = async (id: string, action: 'activate' | 'deactivate') => {
    setPending(id);
    setError(null);
    try {
      await axios.post(`/pbx/sip-profiles/${id}/${action}`, {}, { headers: { Accept: 'application/json' } });
      setObserved(previous => Object.fromEntries(Object.entries(previous).filter(([key]) => key !== id)));
      router.reload({ only: ['profiles'] });
    } catch (failure) {
      setError(axios.isAxiosError(failure) ? failure.response?.data?.message ?? 'SIP profile update failed.' : 'SIP profile update failed.');
    } finally {
      setPending(null);
    }
  };

  const checkListener = async (id: string) => {
    setPending(id);
    setError(null);
    try {
      const { data } = await axios.get<ListenerStatus>(`/pbx/sip-profiles/${id}/status`, { headers: { Accept: 'application/json' } });
      setObserved(previous => ({ ...previous, [id]: data }));
    } catch {
      setError(t('sip_listener.check_failed'));
    } finally {
      setPending(null);
    }
  };

  return (
    <AppLayout title={t('pbx_catalog.sip_profiles')}>
      <Head title={t('pbx_catalog.sip_profiles')} />
      <div className="nx-page-header flex flex-wrap items-center justify-between gap-2">
        <div>
          <h1 className="nx-page-title">{t('pbx_catalog.sip_profiles')}</h1>
          <p className="nx-page-subtitle">{t('pbx_catalog.manage_freeswitch_sofia_profiles')}</p>
        </div>
        <Link href="/pbx/sip-profiles/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" /> {t('pbx_catalog.new_profile')}
        </Link>
      </div>
      <div className="p-4 sm:p-6 nx-animate-in">
        {error && <p role="alert" className="mb-4 text-sm text-red-400">{error}</p>}
        <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.sip_profiles')}>
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('pbx_catalog.name')}</th><th>{t('pbx_catalog.type')}</th><th>{t('pbx_catalog.sip_port')}</th><th>IP</th>
                <th>{t('pbx_catalog.flags')}</th><th>{t('pbx_catalog.status')}</th><th className="text-end pe-4">{t('pbx_catalog.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {profiles.length === 0 && (
                <tr>
                  <td colSpan={7} className="text-center py-12 text-nx-muted">
                    <Settings className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    <p>{t('pbx_catalog.no_sip_profiles_configured')}</p>
                    <Link href="/pbx/sip-profiles/create" className="nx-btn-primary mt-4 inline-flex">
                      <Plus className="w-4 h-4" /> Create first profile
                    </Link>
                  </td>
                </tr>
              )}
              {profiles.map(p => (
                <tr key={p.id}>
                  <td className="font-medium text-nx-primary">{p.name}</td>
                  <td><span className={`nx-badge ${p.type === 'internal' ? 'nx-badge-blue' : 'nx-badge-yellow'}`}>{p.type}</span></td>
                  <td className="font-mono text-sm">{p.sip_port ?? '—'}</td>
                  <td className="font-mono text-sm text-nx-muted">{p.sip_ip ?? 'auto'}</td>
                  <td>
                    <div className="flex gap-1">
                      {p.nat_enabled && <span className="nx-badge nx-badge-blue">NAT</span>}
                      {p.tls_enabled && <span className="nx-badge nx-badge-green">TLS</span>}
                      {p.srtp_mode !== 'disabled' && <span className="nx-badge nx-badge-green">SRTP</span>}
                    </div>
                  </td>
                  <td>
                    <span className={`nx-badge ${p.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      <span className={`nx-dot me-1.5 ${p.enabled ? 'nx-dot-green' : 'nx-dot-red'}`} />
                      {t(p.enabled ? 'sip_listener.saved_enabled' : 'sip_listener.saved_disabled')}
                    </span>
                    {observed[p.id] && (
                      <p className="text-xs text-nx-secondary mt-1" role="status">
                        {t(observed[p.id].running && observed[p.id].listener_matches === false
                          ? 'sip_listener.mismatch'
                          : `sip_listener.${observed[p.id].status}`, { defaultValue: t('sip_listener.unknown') })}
                      </p>
                    )}
                    <button type="button" className="nx-btn-ghost" disabled={pending !== null} onClick={() => checkListener(p.id)}>
                      {t('sip_listener.check')}
                    </button>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      {(p.enabled || observed[p.id]?.running) && (
                        <button disabled={pending !== null} onClick={() => changeState(p.id, 'deactivate')} className="nx-btn-ghost p-1.5" title={t('pbx_catalog.deactivate')}>
                          <ZapOff className="w-3.5 h-3.5 text-yellow-400" />
                        </button>
                      )}
                      {(!p.enabled || observed[p.id]?.running === false || observed[p.id]?.listener_matches === false) && (
                        <button disabled={pending !== null} onClick={() => changeState(p.id, 'activate')} className="nx-btn-ghost p-1.5" title={t('pbx_catalog.activate')}>
                          <Zap className="w-3.5 h-3.5 text-green-400" />
                        </button>
                      )}
                      <Link href={`/pbx/sip-profiles/${p.id}/edit`} className="nx-btn-ghost p-1.5" aria-label={t('common.edit')}>
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <ResourceDeleteAction url={`/pbx/sip-profiles/${p.id}`} subject={p.name} iconOnly />
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </AppLayout>
  );
};
export default SipProfilesIndex;
