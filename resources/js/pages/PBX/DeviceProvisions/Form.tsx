import { useTranslation } from 'react-i18next';
import React from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { ArrowLeft, Smartphone } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface Extension { id: string; number: string; description: string | null; }
interface DeviceProvision {
  id?: string; extension_id?: string; mac_address?: string;
  device_type?: string; enabled?: boolean;
}
interface Props { provision?: DeviceProvision; extensions: Extension[]; deviceTypes: string[]; }

const DeviceProvisionForm: React.FC<Props> = ({ provision, extensions, deviceTypes }) => {
  const { t } = useTranslation();
  const isEdit = Boolean(provision?.id);
  const { data, setData, post, patch, processing, errors } = useForm({
    extension_id: provision?.extension_id ?? '',
    mac_address:  provision?.mac_address ?? '',
    device_type:  provision?.device_type ?? 'generic',
    enabled:      provision?.enabled ?? true,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (isEdit) patch(`/pbx/device-provisions/${provision!.id}`);
    else post('/pbx/device-provisions');
  };

  return (
    <AppLayout title={isEdit ? t('operation_forms.device_edit') : t('operation_forms.device_add')}>
      <Head title={isEdit ? t('operation_forms.device_edit') : t('operation_forms.device_add')} />
      <div className="nx-page-header flex items-center gap-3">
        <Link href="/pbx/device-provisions" aria-label={t('common.back')} className="nx-btn-ghost p-1.5"><ArrowLeft aria-hidden="true" className="size-4 rtl:rotate-180" /></Link>
        <div>
          <h1 className="nx-page-title">{isEdit ? t('operation_forms.device_edit') : t('operation_forms.device_add')}</h1>
          <p className="nx-page-subtitle">{t('operation_forms.device_provisioning')}</p>
        </div>
      </div>
      <div className="p-4 sm:p-6 max-w-2xl nx-animate-in">
        <form onSubmit={submit} className="space-y-6">
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
              <Smartphone className="w-4 h-4" style={{ color: 'var(--nx-green)' }} /> {t('operation_forms.device_settings')}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label className="nx-label" htmlFor="provision-device_type">{t('operation_forms.device_type')}</label>
                <select id="provision-device_type" className="nx-input" value={data.device_type} onChange={e => setData('device_type', e.target.value)}>
                  {deviceTypes.map(t => <option key={t} value={t}>{t}</option>)}
                </select>
              </div>
              <div>
                <label className="nx-label" htmlFor="provision-mac_address">{t('operation_forms.mac_address')}</label>
                <input id="provision-mac_address" className={`nx-input font-mono ${errors.mac_address ? 'error' : ''}`}
                  value={data.mac_address} onChange={e => setData('mac_address', e.target.value)}
                  placeholder="AA:BB:CC:DD:EE:FF" />
                {errors.mac_address && <p role="alert" className="nx-error mt-1">{errors.mac_address}</p>}
              </div>
              <div className="sm:col-span-2">
                <label className="nx-label" htmlFor="provision-extension_id">{t('pbx_catalog.extension')}</label>
                <select id="provision-extension_id" className="nx-input" value={data.extension_id} onChange={e => setData('extension_id', e.target.value)}>
                  <option value="">{t('operation_forms.unassigned')}</option>
                  {extensions.map(ext => (
                    <option key={ext.id} value={ext.id}>
                      {ext.number}{ext.description ? ` — ${ext.description}` : ''}
                    </option>
                  ))}
                </select>
              </div>
              <div className="sm:col-span-2">
                <label className="flex items-center gap-3 cursor-pointer">
                  <input type="checkbox" className="nx-checkbox" checked={data.enabled as boolean}
                    onChange={e => setData('enabled', e.target.checked)} />
                  <span className="nx-label mb-0">{t('operation_forms.enable_provisioning')}</span>
                </label>
              </div>
            </div>
          </div>
          <div className="flex gap-3">
            <button type="submit" disabled={processing} className="nx-btn-primary">
              <Save className="w-4 h-4" /> {processing ? t('common.loading') : (isEdit ? t('common.save') : t('operation_forms.device_add'))}
            </button>
            <Link href="/pbx/device-provisions" className="nx-btn-ghost">{t('common.cancel')}</Link>
          </div>
          {Object.entries(errors).filter(([field]) => field !== 'mac_address').map(([field, error]) =>
            <p key={field} role="alert" className="nx-error">{error}</p>)}
        </form>
      </div>
    </AppLayout>
  );
};
export default DeviceProvisionForm;
