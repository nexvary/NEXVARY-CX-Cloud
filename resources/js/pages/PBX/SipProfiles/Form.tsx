import { useTranslation } from 'react-i18next';
import React from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { ArrowLeft, Settings } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface SipProfile {
  id?: string; name?: string; type?: string; sip_port?: number; sip_ip?: string;
  rtp_ip?: string; ext_sip_ip?: string; ext_rtp_ip?: string; nat_enabled?: boolean;
  aggressive_nat_detection?: boolean; rtp_timeout?: number; rtp_hold_timeout?: number;
  codecs?: string[]; tls_enabled?: boolean; tls_port?: number; srtp_mode?: string;
  apply_inbound_acl?: string;
}
interface Props { profile?: SipProfile; defaultCodecs: string[]; }

const SipProfileForm: React.FC<Props> = ({ profile, defaultCodecs }) => {
  const { t } = useTranslation();
  const isEdit = Boolean(profile?.id);
  const { data, setData, post, patch, processing, errors } = useForm({
    name: profile?.name ?? '',
    type: profile?.type ?? 'internal',
    sip_port: profile?.sip_port ?? null,
    sip_ip: profile?.sip_ip === 'auto' ? '' : profile?.sip_ip ?? '',
    rtp_ip: profile?.rtp_ip === 'auto' ? '' : profile?.rtp_ip ?? '',
    ext_sip_ip: profile?.ext_sip_ip ?? '',
    ext_rtp_ip: profile?.ext_rtp_ip ?? '',
    nat_enabled: profile?.nat_enabled ?? false,
    aggressive_nat_detection: profile?.aggressive_nat_detection ?? false,
    rtp_timeout: profile?.rtp_timeout ?? 300,
    rtp_hold_timeout: profile?.rtp_hold_timeout ?? 1800,
    codecs: profile?.codecs ?? defaultCodecs,
    tls_enabled: profile?.tls_enabled ?? false,
    tls_port: profile?.tls_port ?? null,
    srtp_mode: profile?.srtp_mode ?? 'disabled',
    apply_inbound_acl: null,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (isEdit) patch(`/pbx/sip-profiles/${profile!.id}`);
    else post('/pbx/sip-profiles');
  };

  const toggleCodec = (codec: string) => {
    const list = data.codecs as string[];
    setData('codecs', list.includes(codec) ? list.filter(c => c !== codec) : [...list, codec]);
  };

  return (
    <AppLayout title={isEdit ? t('v1_forms.edit_sip_profile') : t('v1_forms.new_sip_profile')}>
      <Head title={isEdit ? t('v1_forms.edit_sip_profile') : t('v1_forms.new_sip_profile')} />
      <div className="nx-page-header flex items-center gap-3">
        <Link href="/pbx/sip-profiles" aria-label={t('common.back')} className="nx-btn-ghost p-1.5"><ArrowLeft aria-hidden="true" className="w-4 h-4 rtl:rotate-180" /></Link>
        <div>
          <h1 className="nx-page-title">{isEdit ? t('v1_forms.edit_sip_profile') : t('v1_forms.new_sip_profile')}</h1>
          <p className="nx-page-subtitle">{t('v1_forms.sip_profile_description')}</p>
        </div>
      </div>
      <div className="p-4 sm:p-6 max-w-3xl nx-animate-in">
        <form onSubmit={submit} className="space-y-6">
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
              <Settings className="w-4 h-4" style={{ color: 'var(--nx-green)' }} /> {t('v1_forms.basic_settings')}
            </h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className="nx-label" htmlFor="sipprofiles-name">{t('v1_forms.profile_name')}</label>
                <input id="sipprofiles-name" className={`nx-input ${errors.name ? 'error' : ''}`} value={data.name}
                  onChange={e => setData('name', e.target.value)} placeholder="e.g. internal" />
                {errors.name && <p role="alert" className="nx-error mt-1">{errors.name}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-type">{t('v1_forms.profile_type')}</label>
                <select id="sipprofiles-type" className="nx-input" value={data.type} onChange={e => setData('type', e.target.value)}>
                  <option value="internal">{t('v1_forms.internal')}</option>
                  <option value="external">{t('v1_forms.external')}</option>
                </select>
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-sip_ip">{t('v1_forms.sip_ip')}</label>
                <input id="sipprofiles-sip_ip" className="nx-input font-mono" value={data.sip_ip}
                  onChange={e => setData('sip_ip', e.target.value)} placeholder={t('v1_forms.automatic')} />
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-sip_port">{t('v1_forms.sip_port')}</label>
                <input id="sipprofiles-sip_port" type="number" min="1024" max="65535" className="nx-input" value={data.sip_port ?? ''}
                  onChange={e => setData('sip_port', e.target.value ? e.target.valueAsNumber : null)} />
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-rtp_ip">{t('v1_forms.rtp_ip')}</label>
                <input id="sipprofiles-rtp_ip" className="nx-input font-mono" value={data.rtp_ip}
                  onChange={e => setData('rtp_ip', e.target.value)} placeholder={t('v1_forms.automatic')} />
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-ext_sip_ip">{t('v1_forms.external_sip_ip')}</label>
                <input id="sipprofiles-ext_sip_ip" className="nx-input font-mono" value={data.ext_sip_ip}
                  onChange={e => setData('ext_sip_ip', e.target.value)} placeholder={t('v1_forms.optional')} />
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-ext_rtp_ip">{t('v1_forms.external_rtp_ip')}</label>
                <input id="sipprofiles-ext_rtp_ip" className="nx-input font-mono" value={data.ext_rtp_ip}
                  onChange={e => setData('ext_rtp_ip', e.target.value)} placeholder={t('v1_forms.optional')} />
              </div>
            </div>
          </div>
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary">{t('v1_forms.nat_timing')}</h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <label className="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" className="nx-checkbox" checked={data.nat_enabled as boolean}
                  onChange={e => setData('nat_enabled', e.target.checked)} />
                <span className="nx-label mb-0">{t('v1_forms.enable_nat')}</span>
              </label>
              <label className="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" className="nx-checkbox" checked={data.aggressive_nat_detection as boolean}
                  onChange={e => setData('aggressive_nat_detection', e.target.checked)} />
                <span className="nx-label mb-0">{t('v1_forms.aggressive_nat')}</span>
              </label>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-rtp_timeout">{t('v1_forms.rtp_timeout')}</label>
                <input id="sipprofiles-rtp_timeout" type="number" className="nx-input" value={data.rtp_timeout as number}
                  onChange={e => setData('rtp_timeout', parseInt(e.target.value))} />
              </div>
              <div>
                <label className="nx-label" htmlFor="sipprofiles-rtp_hold_timeout">{t('v1_forms.rtp_hold_timeout')}</label>
                <input id="sipprofiles-rtp_hold_timeout" type="number" className="nx-input" value={data.rtp_hold_timeout as number}
                  onChange={e => setData('rtp_hold_timeout', parseInt(e.target.value))} />
              </div>
            </div>
          </div>
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary">{t('v1_forms.codecs')}</h2>
            <div className="flex flex-wrap gap-2">
              {Array.from(new Set([...defaultCodecs, ...data.codecs, ...(data.type === 'internal' ? ['VP8', 'H264'] : [])])).map(codec => (
                <button key={codec} type="button" aria-pressed={(data.codecs as string[]).includes(codec)} onClick={() => toggleCodec(codec)}
                  className={`px-3 py-1 rounded text-xs font-mono border transition-colors ${
                    (data.codecs as string[]).includes(codec)
                      ? 'border-[var(--nx-green)] bg-green-500/10 text-nx-primary'
                      : 'border-nx text-nx-muted hover:border-nx-muted'
                  }`}>
                  {codec}
                </button>
              ))}
            </div>
            {data.type === 'internal' && <p className="text-sm text-nx-muted">{t('v1_forms.mobile_video_codecs')}</p>}
          </div>
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary">TLS / SRTP</h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <label className="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" className="nx-checkbox" checked={data.tls_enabled as boolean}
                  onChange={e => setData('tls_enabled', e.target.checked)} />
                <span className="nx-label mb-0">{t('v1_forms.enable_tls')}</span>
              </label>
              {data.tls_enabled && (
                <div>
                  <label className="nx-label" htmlFor="sipprofiles-tls_port">{t('v1_forms.tls_port')}</label>
                  <input id="sipprofiles-tls_port" type="number" min="1024" max="65535" className="nx-input" value={data.tls_port ?? ''}
                    onChange={e => setData('tls_port', e.target.value ? e.target.valueAsNumber : null)} />
                </div>
              )}
              <div>
                <label className="nx-label" htmlFor="sipprofiles-srtp_mode">{t('v1_forms.srtp_mode')}</label>
                <select id="sipprofiles-srtp_mode" className="nx-input" value={data.srtp_mode} onChange={e => setData('srtp_mode', e.target.value)}>
                  <option value="disabled">{t('common.disabled')}</option>
                  <option value="optional">{t('v1_forms.optional')}</option>
                  <option value="mandatory">{t('v1_forms.mandatory')}</option>
                </select>
              </div>
            </div>
          </div>
          {Object.entries(errors).map(([field, error]) => field !== 'name' && (
            <p key={field} role="alert" className="nx-error">{error}</p>
          ))}
          <div className="flex gap-3">
            <button type="submit" disabled={processing} className="nx-btn-primary">
              <Save className="w-4 h-4" /> {processing ? t('common.loading') : t('common.save')}
            </button>
            <Link href="/pbx/sip-profiles" className="nx-btn-ghost">{t('common.cancel')}</Link>
          </div>
        </form>
      </div>
    </AppLayout>
  );
};
export default SipProfileForm;
