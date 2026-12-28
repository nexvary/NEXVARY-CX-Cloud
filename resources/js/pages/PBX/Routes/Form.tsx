import React, { useState } from 'react';
import axios from 'axios';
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
  canScope?: boolean;
}

const DESTINATION_TYPES = {
  extension: 'pbx_catalog.extension',
  ivr: 'operation_forms.ivr_menu',
  queue: 'operation_forms.queue',
  ring_group: 'operation_forms.ring_group',
  voicemail: 'operation_forms.voicemail',
};

const RouteForm: React.FC<Props> = ({ type, route, trunks, readonly, canScope, schedules = [], dayNightModes = [], workflows = [], managedInbound = false, managedOutbound = false }) => {
  const { t, i18n } = useTranslation();
  const tr = (ar:string,en:string) => i18n.language === 'ar' ? ar : en;
  const isInbound = type === 'inbound';
  const prefix    = isInbound ? '/pbx/inbound-routes' : '/pbx/outbound-routes';
  const isEditing = !!route?.id;
  const title     = isEditing
    ? (readonly ? t('operation_forms.view_route') : t('operation_forms.edit_route'))
    : (isInbound ? t('operation_forms.new_inbound') : t('operation_forms.new_outbound'));

  const { data, setData, transform, post, patch, processing, errors } = useForm({
    name:             route?.name             ?? '',
    priority:         route?.priority         ?? 10,
    enabled:          route?.enabled          ?? true,
    trunk_id:         route?.trunk_id         ?? '',
    // Inbound-specific
    did:              (route as InboundRoute)?.did              ?? '',
    destination_type: (route as InboundRoute)?.destination_type ?? 'extension',
    destination:      (route as InboundRoute)?.destination      ?? '',
    scope: '',
    // Outbound-specific
    dial_pattern:     (route as OutboundRoute)?.dial_pattern    ?? '',
    trunk_prefix:     (route as OutboundRoute)?.trunk_prefix    ?? '',
  });

  const [simple, setSimple] = useState(!isInbound && !managedOutbound && !isEditing);
  const [destination, setDestination] = useState('eg');
  const [exact, setExact] = useState('');
  const [number, setNumber] = useState('');
  const [extension, setExtension] = useState('');
  const [privacy, setPrivacy] = useState(false);
  const [report, setReport] = useState({ key:'', message:'' });
  const digits = exact.trim().replace(/^\+/, '');
  const generated = destination === 'global' ? (/^[1-9]\d{6,14}$/.test(digits) ? digits : '')
    : destination === 'eg' ? (/^201[0125]\d{8}$/.test(digits) ? digits : '') : '20'+destination+'[0-9]{8}';
  const pattern = simple ? generated : data.dial_pattern;
  const trial = { ...data, id:route?.id, dial_pattern:pattern, trunk_prefix:simple?'':data.trunk_prefix, number, extension, privacy };
  const key = JSON.stringify(trial);
  async function testNumber() {
    const reasons:Record<string,string> = {
      destination:tr('الوجهة محظورة','Destination blocked'), unmatched:tr('لا يوجد مسار مطابق مفعّل','No enabled match'),
      translation:tr('التحويل يغيّر الوجهة','Translation changes destination'), local:tr('تعارض مع رقم داخلي','Internal number conflict'),
      pattern:tr('نمط غير صالح','Invalid pattern'), gateway:tr('البوابة غير متاحة','Gateway unavailable'),
      spending_unavailable:tr('الرصيد أو حد الإنفاق لا يكفي للحجز','Balance or spending limit cannot cover the hold'),
      tariff_unavailable:tr('لا توجد تعريفة صالحة لحجز الرصيد','No valid tariff for the required hold'),
      privacy_unsupported:tr('الإخفاء غير مدعوم','Privacy unsupported'), privacy_denied:tr('الخط أو المسار غير مخول للإخفاء','Line or route lacks CLIR approval'),
      identity_conflict:tr('تعارض هوية المتصل','Caller ID conflict'), line_denied:tr('لا يملك الخط صلاحية الاتصال','Line denied'),
    };
    try {
      const {data:r} = await axios.post('/pbx/sip-center/test-number',trial);
      setReport({key,message:[r.number,...(r.error?[reasons[r.error]??r.error]:[r.route||data.name||tr('المسودة','Draft'),r.gateway,r.estimate ?? tr('التقدير غير متاح','Estimate unavailable'),r.affordableSeconds && r.affordableSeconds + tr(' ثانية متاحة',' s available')])].filter(Boolean).join(' · ')});
    } catch {
      setReport({key,message:tr('تعذرت المعاينة. راجع الرقم الدولي والامتداد والبوابة والصلاحية.','Preview failed. Check E.164, extension, gateway and permissions.')});
    }
  }

  const temporalTarget = ['business_hours', 'day_night', 'workflow'].includes(data.destination_type);
  const workflow = data.destination_type === 'workflow';
  const temporalChoices = workflow ? workflows : data.destination_type === 'business_hours' ? schedules : dayNightModes;
  const temporalLabel = t(workflow ? 'pbx_flow.title' : data.destination_type === 'business_hours' ? 'nav.business_hours' : 'business_hours.day_night');

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (simple && (!generated || !data.trunk_id)) return;
    transform(form => simple ? {...form, dial_pattern:generated, trunk_prefix:''} : form);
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

          {!isInbound && !managedOutbound && !isEditing && <label className="block">
            <input type="checkbox" checked={!simple} onChange={e=>setSimple(!e.target.checked)}/> {tr('وضع متقدم','Advanced')}
          </label>}
          {simple && <fieldset className="space-y-3">
            <legend>{tr('الوجهة المسموح بها','Allowed destination')}</legend>
            <select className="nx-input w-full" aria-label={tr('البلد ونوع الوجهة','Country and type')} value={destination} onChange={e=>{setDestination(e.target.value);setExact('')}}>
              <option value="eg">{tr('مصر · رقم محمول محدد','Egypt · one mobile number')}</option>
              {['10','11','12','15'].map(n=><option key={n} value={n}>{tr('مصر · كل أرقام المحمول بالبادئة','Egypt · all mobile numbers starting with')} +20{n}</option>)}
              <option value="global">{tr('دولة أخرى · رقم دولي واحد فقط','Other country · one E.164 number only')}</option>
            </select>
            {['eg','global'].includes(destination) && <input className="nx-input w-full" required dir="ltr" aria-label="E.164" placeholder="+201…" value={exact} onChange={e=>{setExact(e.target.value);setNumber(e.target.value)}}/>}
            <p className="text-sm">{tr('تُطابق البادئة الأرقام فقط ولا تثبت الشبكة الحالية.','Prefixes match digits and do not identify the current carrier.')}</p>
            {errors.dial_pattern && <p role="alert">{errors.dial_pattern}</p>}
          </fieldset>}
          {canScope && <label className="block">{tr('صلاحية الاتصال','Calling scope')}
            <select className="nx-input w-full" value={data.scope} onChange={e=>setData('scope',e.target.value)}>
              <option value="">{tr('صلاحيات المؤسسة الحالية','Existing organization permissions')}</option>
              <option value="admin">{tr('المدير','Admin')}</option><option value="agent">{tr('الموظف','Agent')}</option><option value="supervisor">{tr('المشرف','Supervisor')}</option>
            </select>
          </label>}
          {!isInbound && !simple && (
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

          {!isInbound && !managedOutbound && !readonly && <fieldset className="space-y-3 border-t border-nx pt-4">
            <legend>{tr('اختبار الرقم دون اتصال','Test number without calling')}</legend>
            <Link className="underline" href="/pbx/sip-center" target="_blank">{tr('سياسة هوية البوابة وصلاحيات الإخفاء','Gateway identity & CLIR grants')}</Link>
            <div className="flex gap-2"><input dir="ltr" className="nx-input w-full" aria-label="Test E.164" placeholder="+201…" value={number} onChange={e=>setNumber(e.target.value)}/>
              <input className="nx-input w-full" aria-label="Extension" placeholder={tr('الامتداد','Extension')} value={extension} onChange={e=>setExtension(e.target.value)}/></div>
            <label className="block"><input type="checkbox" checked={privacy} onChange={e=>setPrivacy(e.target.checked)}/> {tr('اختبار طلب الإخفاء','Check privacy request')}</label>
            <button type="button" disabled={!pattern||!number||!extension||!data.trunk_id} className="nx-btn-secondary" onClick={testNumber}>{tr('اختبار الرقم','Test Number')}</button>
            <output className="block" dir="auto">{report.key===key?report.message:''}</output>
          </fieldset>}
          {!readonly && (
            <div className="flex gap-3 pt-2">
              <button type="submit" disabled={processing || (simple && (!generated || !data.trunk_id))} className="nx-btn-primary gap-2">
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
