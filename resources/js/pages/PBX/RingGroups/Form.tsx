import React, { useState } from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft } from 'lucide-react';
import { Save, Plus, Trash2 } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface Member { id?: string; number: string; timeout: number }
interface RingGroup {
  id?: string; name: string; extension: string;
  strategy: string; timeout: number; destination_type?: string;
  destination?: string; enabled: boolean; pickup_enabled?: boolean; members: Member[];
}
interface FallbackOption { value: string; label: string }
const fallbackTypes = ['extension', 'ivr', 'voicemail'] as const;
type FallbackType = (typeof fallbackTypes)[number];
interface Props { ringGroup?: RingGroup; fallbackOptions: Record<FallbackType, FallbackOption[]> }

const RingGroupForm: React.FC<Props> = ({ ringGroup, fallbackOptions }) => {
  const { t } = useTranslation();
  const isEdit = Boolean(ringGroup?.id);
  const [members, setMembers] = useState<Member[]>(ringGroup?.members ?? []);

  const { data, setData, post, patch, processing, errors } = useForm({
    name: ringGroup?.name ?? '',
    extension: ringGroup?.extension ?? '',
    strategy: ringGroup?.strategy ?? 'simultaneous',
    timeout: ringGroup?.timeout ?? 30,
    destination_type: ringGroup?.destination_type ?? (ringGroup?.destination ? 'extension' : ''),
    destination: ringGroup?.destination ?? '',
    enabled: ringGroup?.enabled ?? true,
    pickup_enabled: ringGroup?.pickup_enabled ?? false,
    members: members.map(m => m.number),
  });

  const destinations = (fallbackOptions[data.destination_type as FallbackType] ?? [])
    .filter(({ value }) => value !== data.extension);

  const addMember = () => setMembers([...members, { number: '', timeout: 30 }]);
  const removeMember = (idx: number) => {
    const updated = members.filter((_, i) => i !== idx);
    setMembers(updated);
    setData('members', updated.map(m => m.number));
  };
  const updateMember = (idx: number, number: string) => {
    const updated = members.map((m, i) => i === idx ? { ...m, number } : m);
    setMembers(updated);
    setData('members', updated.map(m => m.number));
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (isEdit) {
      patch(`/pbx/ring-groups/${ringGroup!.id}`);
    } else {
      post('/pbx/ring-groups');
    }
  };

  return (
    <AppLayout title={t(isEdit ? 'ring_group_form.edit' : 'ring_group_form.new')}>
      <Head title={t(isEdit ? 'ring_group_form.edit' : 'ring_group_form.new')} />
      <div className="p-4 sm:p-6 max-w-2xl space-y-6">
        <div className="flex items-center gap-3">
          <Link href="/pbx/ring-groups" aria-label={t('ring_group_form.back')} className="nx-btn-ghost p-1.5"><ArrowLeft className="w-4 h-4 rtl:rotate-180" /></Link>
          <h1 className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>
            {t(isEdit ? 'ring_group_form.edit' : 'ring_group_form.new')}
          </h1>
        </div>

        <form onSubmit={handleSubmit} className="nx-card p-4 sm:p-6 space-y-5">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label className="nx-label" htmlFor="ringgroups-name">{t('ring_group_form.name')}</label>
              <input id="ringgroups-name" className="nx-input" value={data.name} onChange={e => setData('name', e.target.value)} required />
              {errors.name && <p className="nx-error">{errors.name}</p>}
            </div>
            <div>
              <label className="nx-label" htmlFor="ringgroups-extension">{t('ring_group_form.dial_number')}</label>
              <input id="ringgroups-extension" className="nx-input font-mono" value={data.extension} onChange={e => setData('extension', e.target.value)} required />
              {errors.extension && <p className="nx-error">{errors.extension}</p>}
            </div>
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label className="nx-label" htmlFor="ringgroups-strategy">{t('ring_group_form.strategy')}</label>
              <select id="ringgroups-strategy" className="nx-select" value={data.strategy} onChange={e => setData('strategy', e.target.value)}>
                <option value="simultaneous">{t('ring_group_form.simultaneous')}</option>
                <option value="sequential">{t('ring_group_form.sequential')}</option>
                <option value="ordered">{t('ring_group_form.ordered')}</option>
              </select>
            </div>
            <div>
              <label className="nx-label" htmlFor="ringgroups-timeout">{t('ring_group_form.timeout')}</label>
              <input id="ringgroups-timeout" type="number" className="nx-input" value={data.timeout}
                     onChange={e => setData('timeout', parseInt(e.target.value))} min={10} max={300} />
            </div>
          </div>

          <div>
            <div className="flex items-center justify-between mb-2">
              <label className="nx-label mb-0">{t('ring_group_form.members')}</label>
              <button type="button" onClick={addMember} className="nx-btn-ghost gap-1 text-xs">
                <Plus className="w-3.5 h-3.5" /> {t('ring_group_form.add_member')}
              </button>
            </div>
            <div className="space-y-2">
              {members.map((m, idx) => (
                <div key={idx} className="flex items-center gap-2">
                  <input
                    className="nx-input flex-1 font-mono"
                    dir="ltr" aria-label={t('ring_group_form.member_number')} placeholder={t('ring_group_form.member_number')}
                    value={m.number}
                    onChange={e => updateMember(idx, e.target.value)}
                  />
                  <button type="button" aria-label={t('ring_group_form.remove_member')} onClick={() => removeMember(idx)} className="nx-btn-ghost p-2 text-red-400">
                    <Trash2 className="w-4 h-4" />
                  </button>
                </div>
              ))}
              {members.length === 0 && (
                <p className="text-xs text-nx-muted">{t('ring_group_form.no_members')}</p>
              )}
            </div>
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            <label className="nx-label">
              {t('ring_fallback.type')}
              <select className="nx-select" value={data.destination_type} onChange={event =>
                setData({ ...data, destination_type: event.target.value, destination: '' })
              }>
                <option value="">{t('ring_fallback.none')}</option>
                {fallbackTypes.map(type => <option key={type} value={type}>{t(`ring_fallback.${type}`)}</option>)}
              </select>
              {errors.destination_type && <p role="alert">{errors.destination_type}</p>}
            </label>

            {data.destination_type && (
              <label className="nx-label">
                {t('ring_fallback.destination')}
                <select className="nx-select" value={data.destination} required
                        onChange={event => setData('destination', event.target.value)}>
                  <option value="">{t('ring_fallback.select')}</option>
                  {data.destination && !destinations.some(({ value }) => value === data.destination) &&
                    <option value={data.destination} disabled>{t('ring_fallback.unavailable')}</option>}
                  {destinations.map(destination =>
                    <option key={destination.value} value={destination.value}>{destination.label}</option>)}
                </select>
                {errors.destination && <p role="alert">{errors.destination}</p>}
              </label>
            )}
          </div>

          <div className="flex items-center gap-2">
            <input type="checkbox" id="enabled" checked={data.enabled}
                   onChange={e => setData('enabled', e.target.checked)} className="rounded" />
            <label htmlFor="enabled" className="text-sm" style={{ color: 'var(--nx-silver)' }}>{t('ring_group_form.enabled')}</label>
          </div>

          <div className="space-y-1">
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={data.pickup_enabled}
                     onChange={event => setData('pickup_enabled', event.target.checked)} />
              {t('ring_group_form.pickup')}
            </label>
            {data.pickup_enabled && (
              <p className="text-sm text-nx-muted">
                {t('ring_group_form.pickup_help')} <bdi dir="ltr">*2{data.extension}</bdi>
              </p>
            )}
          </div>

          <div className="flex gap-3 pt-2">
            <button type="submit" disabled={processing} className="nx-btn-primary gap-2">
              <Save className="w-4 h-4" />{t(isEdit ? 'ring_group_form.update' : 'ring_group_form.create')}
            </button>
            <Link href="/pbx/ring-groups" className="nx-btn-ghost">{t('ring_group_form.cancel')}</Link>
          </div>
        </form>
      </div>
    </AppLayout>
  );
};

export default RingGroupForm;
