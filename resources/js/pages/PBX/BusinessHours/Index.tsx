import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';
import ExtensionSelect, { type ExtensionChoice } from './ExtensionSelect';

interface Schedule {
  id: string;
  name: string;
  timezone: string;
  enabled: boolean;
}

interface DayNight {
  id: string;
  name: string;
  mode: 'day' | 'night';
  day_destination: string | null;
  night_destination: string | null;
  enabled: boolean;
}

interface Props { schedules: Schedule[]; dayNight: DayNight[]; extensions: ExtensionChoice[] }

function DayNightEditor({ profile, extensions, onDone }: { profile: DayNight | null; extensions: ExtensionChoice[]; onDone: () => void }) {
  const { t } = useTranslation();
  const { data, setData, post, patch, processing, errors } = useForm({
    name: profile?.name ?? '',
    mode: profile?.mode ?? 'day',
    day_destination: profile?.day_destination ?? '',
    night_destination: profile?.night_destination ?? '',
    enabled: profile?.enabled ?? false,
  });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    const options = { preserveScroll: true, onSuccess: onDone };
    if (profile) patch(`/pbx/business-hours/day-night/${profile.id}`, options);
    else post('/pbx/business-hours/day-night', options);
  };

  return (
    <form onSubmit={submit} className="nx-card space-y-4 p-4 mb-4">
      <div className="grid gap-4 sm:grid-cols-2">
        <div>
          <label className="nx-label" htmlFor="day-night-name">{t('business_hours.name')}</label>
          <input id="day-night-name" required maxLength={128} className="nx-input" value={data.name}
            onChange={event => setData('name', event.target.value)} />
        </div>
        <div>
          <label className="nx-label" htmlFor="day-night-mode">{t('business_hours.mode')}</label>
          <select id="day-night-mode" className="nx-input" value={data.mode}
            onChange={event => setData('mode', event.target.value === 'night' ? 'night' : 'day')}>
            <option value="day">{t('business_hours.day_mode')}</option>
            <option value="night">{t('business_hours.night_mode')}</option>
          </select>
        </div>
        {(['day_destination', 'night_destination'] as const).map(field => (
          <ExtensionSelect key={field} id={field} label={t(`business_hours.${field}`)} value={data[field]}
            extensions={extensions} onChange={value => setData(field, value)} />
        ))}
      </div>
      <label className="flex items-center gap-2">
        <input type="checkbox" checked={data.enabled} onChange={event => setData('enabled', event.target.checked)} />
        {t('business_hours.enabled')}
      </label>
      {Object.entries(errors).map(([field, error]) => <p key={field} role="alert" className="nx-error">{error}</p>)}
      <div className="flex gap-3">
        <button type="submit" className="nx-btn-primary" disabled={processing}>{t('business_hours.save')}</button>
        <button type="button" className="nx-btn-secondary" disabled={processing} onClick={onDone}>{t('business_hours.cancel')}</button>
      </div>
    </form>
  );
}

export default function BusinessHoursIndex({ schedules, dayNight, extensions }: Props) {
  const { t } = useTranslation();
  const [editing, setEditing] = useState<DayNight | null>();
  const [toggling, setToggling] = useState(false);
  const [toggleError, setToggleError] = useState<string>();
  const toggle = (id: string) => {
    if (toggling) return;
    setToggling(true);
    setToggleError(undefined);
    router.post(`/pbx/business-hours/day-night/${id}/toggle`, {}, {
      preserveScroll: true,
      onError: errors => setToggleError(Object.values(errors)[0]),
      onFinish: () => setToggling(false),
    });
  };

  return (
    <AppLayout>
      <Head title={t('pbx_catalog.business_hours_day_night_mode')} />
      <div className="p-6 max-w-5xl mx-auto space-y-8">
        <h1 className="nx-page-title">{t('pbx_catalog.business_hours_day_night_mode')}</h1>

        <section>
          <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 className="text-lg font-semibold text-nx-primary">{t('pbx_catalog.business_hours')}</h2>
            <Link href="/pbx/business-hours/create" className="nx-btn-primary text-sm px-4 py-2">{t('pbx_catalog.add_schedule')}</Link>
          </div>
          {schedules.length === 0 ? <p className="text-nx-secondary text-sm">{t('pbx_catalog.no_schedules')}</p> : (
            <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.business_hours')}>
              <table className="w-full text-sm">
                <thead className="bg-white/5 text-nx-secondary text-xs uppercase">
                  <tr>
                    <th className="px-4 py-3 text-start">{t('pbx_catalog.name')}</th>
                    <th className="px-4 py-3 text-start">{t('pbx_catalog.timezone')}</th>
                    <th className="px-4 py-3 text-start">{t('pbx_catalog.status')}</th>
                    <th className="px-4 py-3"/>
                  </tr>
                </thead>
                <tbody className="divide-y divide-white/5">
                  {schedules.map(s => (
                    <tr key={s.id} className="hover:bg-white/5">
                      <td className="px-4 py-3 text-nx-primary">{s.name}</td>
                      <td className="px-4 py-3 text-nx-secondary">{s.timezone}</td>
                      <td className="px-4 py-3">
                        <span className={`text-xs px-2 py-0.5 rounded ${s.enabled ? 'bg-green-500/20 text-[var(--nx-success-text)]' : 'bg-gray-500/20 text-nx-secondary'}`}>
                          {s.enabled ? t('pbx_catalog.enabled') : t('pbx_catalog.disabled')}
                        </span>
                      </td>
                      <td className="px-4 py-3 text-end space-x-3 rtl:space-x-reverse">
                        <Link href={`/pbx/business-hours/${s.id}/edit`} className="underline text-nx-primary text-xs">{t('pbx_catalog.edit')}</Link>
                        <ResourceDeleteAction url={`/pbx/business-hours/${s.id}`} subject={s.name} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        <section>
          <div className="flex flex-wrap items-center justify-between gap-3 mb-3">
            <h2 className="text-lg font-semibold text-nx-primary">{t('business_hours.day_night')}</h2>
            <button type="button" className="nx-btn-primary" onClick={() => setEditing(null)}>{t('business_hours.add_day_night')}</button>
          </div>
          {editing !== undefined && <DayNightEditor key={editing?.id ?? 'new'} profile={editing} extensions={extensions} onDone={() => setEditing(undefined)} />}
          {toggleError && <p role="alert" className="nx-error mb-3">{toggleError}</p>}
          {dayNight.length === 0 ? <p className="text-nx-secondary text-sm">{t('business_hours.no_day_night')}</p> : (
            <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.business_hours')}>
              <table className="w-full text-sm">
                <thead className="bg-white/5 text-nx-secondary text-xs uppercase">
                  <tr>
                    <th className="px-4 py-3 text-start">{t('business_hours.name')}</th>
                    <th className="px-4 py-3 text-start">{t('business_hours.mode')}</th>
                    <th className="px-4 py-3 text-start">{t('business_hours.day_destination')}</th>
                    <th className="px-4 py-3 text-start">{t('business_hours.night_destination')}</th>
                    <th className="px-4 py-3"/>
                  </tr>
                </thead>
                <tbody className="divide-y divide-white/5">
                  {dayNight.map(d => (
                    <tr key={d.id} className="hover:bg-white/5">
                      <td className="px-4 py-3 text-nx-primary">{d.name}</td>
                      <td className="px-4 py-3">
                        <button type="button" onClick={() => toggle(d.id)} disabled={toggling}
                          aria-label={t('business_hours.toggle_mode', { mode: t(`business_hours.${d.mode}_mode`) })}
                          className={`text-xs px-3 py-1 rounded font-medium ${d.mode === 'day' ? 'bg-yellow-500/20 text-yellow-300' : 'bg-indigo-500/20 text-indigo-300'}`}>
                          {t(`business_hours.${d.mode}_mode`)}
                        </button>
                        {(!d.enabled || !d.day_destination || !d.night_destination) && (
                          <span className="block text-xs text-nx-secondary">{t('business_hours.routing_inactive')}</span>
                        )}
                      </td>
                      <td className="px-4 py-3 text-nx-secondary font-mono">{d.day_destination ?? '—'}</td>
                      <td className="px-4 py-3 text-nx-secondary font-mono">{d.night_destination ?? '—'}</td>
                      <td className="px-4 py-3 text-end space-x-3 rtl:space-x-reverse">
                        <button type="button" onClick={() => setEditing(d)} className="underline text-nx-primary text-xs">{t('business_hours.edit_day_night')}</button>
                        <ResourceDeleteAction url={`/pbx/business-hours/day-night/${d.id}`} subject={d.name} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

      </div>
    </AppLayout>
  );
}
