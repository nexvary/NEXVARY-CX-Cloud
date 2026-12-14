import React from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface Trunk { id: string; name: string; sip_host: string; enabled: boolean }

interface InboundRoute {
  id?: string;
  name: string;
  did?: string;
  destination_type: string;
  destination: string;
  trunk_id?: string;
  priority: number;
  enabled: boolean;
}

interface OutboundRoute {
  id?: string;
  name: string;
  dial_pattern: string;
  trunk_id?: string;
  trunk_prefix?: string;
  priority: number;
  enabled: boolean;
}

type RouteData = InboundRoute | OutboundRoute;

interface Props {
  type: 'inbound' | 'outbound';
  route?: RouteData;
  trunks: Trunk[];
  schedules?: { id: string; name: string }[];
  dayNightModes?: { id: string; name: string }[];
  workflows?: { id: string; name: string }[];
  readonly?: boolean;
  managedInbound?: boolean;
  managedOutbound?: boolean;
}

const DESTINATION_TYPES = {
  extension: 'pbx_catalog.extension',
  ivr: 'operation_forms.ivr_menu',
  queue: 'operation_forms.queue',
  ring_group: 'operation_forms.ring_group',
  voicemail: 'operation_forms.voicemail',
};

const RouteForm: React.FC<Props> = ({ type, route, trunks, readonly, schedules = [], dayNightModes = [], workflows = [], managedInbound = false, managedOutbound = false }) => {
  const { t } = useTranslation();
  const isInbound = type === 'inbound';
  const prefix    = isInbound ? '/pbx/inbound-routes' : '/pbx/outbound-routes';
  const isEditing = !!route?.id;
  const title     = isEditing
    ? (readonly ? t('operation_forms.view_route') : t('operation_forms.edit_route'))
    : (isInbound ? t('operation_forms.new_inbound') : t('operation_forms.new_outbound'));

  const { data, setData, post, patch, processing, errors } = useForm({
    name:             route?.name             ?? '',
    priority:         route?.priority         ?? 10,
    enabled:          route?.enabled          ?? true,
    trunk_id:         route?.trunk_id         ?? '',
    // Inbound-specific
    did:              (route as InboundRoute)?.did              ?? '',
    destination_type: (route as InboundRoute)?.destination_type ?? 'extension',
    destination:      (route as InboundRoute)?.destination      ?? '',
    // Outbound-specific
    dial_pattern:     (route as OutboundRoute)?.dial_pattern    ?? '',
    trunk_prefix:     (route as OutboundRoute)?.trunk_prefix    ?? '',
  });

  const temporalTarget = ['business_hours', 'day_night', 'workflow'].includes(data.destination_type);
  const workflow = data.destination_type === 'workflow';
  const temporalChoices = workflow ? workflows : data.destination_type === 'business_hours' ? schedules : dayNightModes;
  const temporalLabel = t(workflow ? 'pbx_flow.title' : data.destination_type === 'business_hours' ? 'nav.business_hours' : 'business_hours.day_night');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (isEditing) {
      patch(`${prefix}/${route!.id}`);
    } else {
      post(prefix);
    }
  };

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="p-4 sm:p-6 max-w-2xl space-y-6">
        <div className="flex items-center gap-3">
          <Link href={prefix} aria-label={t('common.back')} className="nx-btn-ghost p-1.5">
            <ArrowLeft aria-hidden="true" className="size-5 rtl:rotate-180" />
          </Link>
          <h1 className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>{title}</h1>
        </div>

        <form onSubmit={handleSubmit} className="nx-card p-4 sm:p-6 space-y-5">

          {/* Name */}
          <div>
            <label className="nx-label" htmlFor="route-name">{t('operation_forms.route_name')}</label>
            <input id="route-name"
              type="text"
              value={data.name}
              onChange={e => setData('name', e.target.value)}
              className="nx-input w-full"
              disabled={readonly}
              placeholder={t('operation_forms.route_example')}
            />
            {errors.name && <p role="alert" className="nx-error">{errors.name}</p>}
          </div>

          {/* Inbound-specific */}
          {isInbound && (
            <>
              <div>
                <label className="nx-label" htmlFor="route-did">{t('operation_forms.called_number')}</label>
                <input id="route-did"
                  type="text"
                  value={data.did}
                  onChange={e => setData('did', e.target.value)}
                  className="nx-input w-full font-mono"
                  disabled={readonly}
                  placeholder={t('operation_forms.called_number_example')}
                />
                {errors.did && <p role="alert" className="nx-error">{errors.did}</p>}
              </div>

              <div>
                <label className="nx-label" htmlFor="route-destination_type">{t('operation_forms.destination_type')}</label>
                <select id="route-destination_type"
                  value={data.destination_type}
                  onChange={e => setData({ ...data, destination_type: e.target.value, destination: '' })}
                  className="nx-input w-full"
                  disabled={readonly}
                >
                  {Object.entries(DESTINATION_TYPES).filter(([value]) => !managedInbound || value === 'extension').map(([value, label]) => (
                    <option key={value} value={value}>{t(label)}</option>
                  ))}
                  {!managedInbound && <>
                    <option value="business_hours">{t('nav.business_hours')}</option>
                    <option value="day_night">{t('business_hours.day_night')}</option>
                    <option value="workflow">{t('pbx_flow.published_workflow')}</option>
                  </>}
                </select>
                {errors.destination_type && <p role="alert" className="nx-error">{errors.destination_type}</p>}
              </div>

              {temporalTarget ? (
                <div>
                  <label className="nx-label" htmlFor="inbound-temporal-destination">{temporalLabel}</label>
                  <select id="inbound-temporal-destination" className="nx-input" value={data.destination} disabled={readonly}
                    onChange={e => setData('destination', e.target.value)}>
                    <option value="">{t(workflow ? 'pbx_flow.choose_published' : 'business_hours.choose_temporal_destination')}</option>
                    {data.destination && !temporalChoices.some(destination => destination.id === data.destination) && (
                      <option value={data.destination}>{t(workflow ? 'pbx_flow.unavailable_workflow' : 'business_hours.unavailable_temporal_destination')}</option>
                    )}
                    {temporalChoices.map(destination => <option key={destination.id} value={destination.id}>{destination.name}</option>)}
                  </select>
                  {errors.destination && <p role="alert" className="nx-error">{errors.destination}</p>}
                </div>
              ) : <div>
                <label className="nx-label" htmlFor="route-destination">{t('operation_forms.destination')}</label>
                <input id="route-destination"
                  type="text"
                  value={data.destination}
                  onChange={e => setData('destination', e.target.value)}
                  className="nx-input w-full font-mono"
                  disabled={readonly}
                  placeholder="e.g. 1001"
                />
                {errors.destination && <p role="alert" className="nx-error">{errors.destination}</p>}
              </div>}
            </>
          )}

          {/* Outbound-specific */}
          {!isInbound && (
            <>
              <div>
                <label className="nx-label" htmlFor="route-dial_pattern">{t('operation_forms.dial_pattern')}</label>
                <input id="route-dial_pattern" dir="ltr"
                  type="text"
                  value={data.dial_pattern}
                  onChange={e => setData('dial_pattern', e.target.value)}
                  className="nx-input w-full font-mono"
                  disabled={readonly}
                  placeholder="e.g. ^1[2-9]\d{9}$"
                />
                {errors.dial_pattern && <p role="alert" className="nx-error">{errors.dial_pattern}</p>}
              </div>

              <div>
                <label className="nx-label" htmlFor="route-trunk_prefix">{t('operation_forms.trunk_prefix')}</label>
                <input id="route-trunk_prefix"
                  type="text"
                  value={data.trunk_prefix}
                  onChange={e => setData('trunk_prefix', e.target.value)}
                  className="nx-input w-full font-mono"
                  disabled={readonly}
                  placeholder="e.g. 9"
                />
                {errors.trunk_prefix && <p role="alert" className="nx-error">{errors.trunk_prefix}</p>}
              </div>
            </>
          )}

          {/* Trunk selector (both) */}
          <div>
            <label className="nx-label" htmlFor="route-trunk_id">{t('operation_forms.sip_trunk')}</label>
            <select id="route-trunk_id"
              value={data.trunk_id}
              onChange={e => setData('trunk_id', e.target.value)}
              className="nx-input w-full"
              disabled={readonly}
            >
              <option value="">{t('operation_forms.none')}</option>
              {trunks.map(t => (
                <option key={t.id} value={t.id}>{t.name} ({t.sip_host})</option>
              ))}
            </select>
            {errors.trunk_id && <p role="alert" className="nx-error">{errors.trunk_id}</p>}
          </div>

          {/* Priority */}
          <div>
            <label className="nx-label" htmlFor="route-priority">{t('v1_forms.priority')}</label>
            <input id="route-priority"
              type="number"
              value={data.priority}
              onChange={e => setData('priority', parseInt(e.target.value, 10))}
              className="nx-input w-32"
              disabled={readonly}
              min={1}
              max={999}
            />
            {managedOutbound && <p className="text-sm text-nx-secondary">{t('operation_forms.managed_failover_priority')}</p>}
          </div>

          {/* Enabled */}
          <label className="flex items-center gap-3 cursor-pointer">
            <input
              type="checkbox"
              checked={data.enabled}
              onChange={e => setData('enabled', e.target.checked)}
              disabled={readonly}
              className="nx-checkbox"
            />
            <span className="text-sm text-nx-muted">{t('common.enabled')}</span>
          </label>

          {!readonly && (
            <div className="flex gap-3 pt-2">
              <button type="submit" disabled={processing} className="nx-btn-primary gap-2">
                <Save className="w-4 h-4" />
                {processing ? t('common.loading') : isEditing ? t('common.save') : t('operation_forms.create_route')}
              </button>
              <Link href={prefix} className="nx-btn-ghost">{t('common.cancel')}</Link>
            </div>
          )}
        </form>
      </div>
    </AppLayout>
  );
};

export default RouteForm;
