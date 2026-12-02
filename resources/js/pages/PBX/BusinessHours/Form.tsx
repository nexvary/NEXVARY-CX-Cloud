import { Head } from '@inertiajs/react';
import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

const DAYS = ['sunday','monday','tuesday','wednesday','thursday','friday','saturday'];
const STANDARD_DAYS = ['1','2','3','4','5','6','7','2-6','1-7'];
const TIMEZONES = ['UTC','America/New_York','America/Chicago','America/Denver','America/Los_Angeles','Europe/London','Europe/Paris','Asia/Riyadh','Asia/Dubai'];

interface Slot { day: string; open_time: string; close_time: string }
interface Schedule {
  id?: string;
  name: string;
  schedule: Slot[];
  holidays: string[];
  timezone: string;
  enabled: boolean;
  open_destination: string | null;
  closed_destination: string | null;
}

interface ExtensionChoice { number: string; description: string | null }

export default function BusinessHoursForm({ schedule, extensions }: { schedule: Schedule | null; extensions: ExtensionChoice[] }) {
  const { t } = useTranslation();
  const title = t(schedule ? 'business_hours.edit' : 'business_hours.create');
  const { data, setData, post, patch, processing, errors } = useForm({
    name:     schedule?.name     ?? '',
    schedule: Array.isArray(schedule?.schedule) ? schedule.schedule.filter(slot => slot && typeof slot === 'object') : [] as Slot[],
    holidays: schedule?.holidays ?? [] as string[],
    timezone: schedule?.timezone ?? 'UTC',
    enabled:  schedule?.enabled  ?? true,
    open_destination: schedule?.open_destination ?? '',
    closed_destination: schedule?.closed_destination ?? '',
  });

  const addSlot = () => setData('schedule', [...data.schedule, { day: '2', open_time: '09:00', close_time: '17:00' }]);
  const removeSlot = (i: number) => setData('schedule', data.schedule.filter((_, idx) => idx !== i));
  const updateSlot = (i: number, k: keyof Slot, v: string) =>
    setData('schedule', data.schedule.map((s, idx) => idx === i ? { ...s, [k]: v } : s));

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (schedule?.id) {
      patch(`/pbx/business-hours/${schedule.id}`);
    } else {
      post('/pbx/business-hours');
    }
  };

  return (
    <AppLayout>
      <Head title={title} />
      <div className="p-6 max-w-2xl mx-auto">
        <h1 className="text-xl font-semibold text-white mb-6">{title}</h1>
        <form onSubmit={submit} className="space-y-5">
          <div>
            <label className="nx-label" htmlFor="schedule-name">{t('business_hours.name')}</label>
            <input id="schedule-name" required maxLength={128} className={`nx-input ${errors.name ? 'error' : ''}`} value={data.name}
              onChange={e => setData('name', e.target.value)}/>
            {errors.name && <p className="text-red-400 text-xs mt-1">{errors.name}</p>}
          </div>

          <div className="grid gap-4 sm:grid-cols-2">
            {(['open_destination', 'closed_destination'] as const).map(field => (
              <div key={field}>
                <label className="nx-label" htmlFor={field}>{t(`business_hours.${field}`)}</label>
                <select id={field} className="nx-input" value={data[field]} onChange={e => setData(field, e.target.value)}>
                  <option value="">{t('business_hours.no_destination')}</option>
                  {data[field] && !extensions.some(extension => extension.number === data[field]) && (
                    <option value={data[field]}>{t('business_hours.unavailable_destination', { number: data[field] })}</option>
                  )}
                  {extensions.map(extension => (
                    <option key={extension.number} value={extension.number}>
                      {extension.number}{extension.description ? ` · ${extension.description}` : ''}
                    </option>
                  ))}
                </select>
              </div>
            ))}
          </div>

          <div>
            <label className="nx-label" htmlFor="schedule-zone">{t('business_hours.timezone')}</label>
            <select id="schedule-zone" className="nx-input" value={data.timezone} onChange={e => setData('timezone', e.target.value)}>
              {!TIMEZONES.includes(data.timezone) && <option value={data.timezone}>{data.timezone}</option>}
              {TIMEZONES.map(tz => <option key={tz} value={tz}>{tz}</option>)}
            </select>
          </div>

          <div>
            <div className="flex items-center justify-between mb-2">
              <label className="nx-label mb-0">{t('business_hours.slots')}</label>
              <button type="button" onClick={addSlot} className="text-blue-400 text-xs hover:text-blue-300">{t('business_hours.add_slot')}</button>
            </div>
            <div className="space-y-2">
              {data.schedule.map((slot, i) => (
                <div key={i} className="flex items-center gap-2">
                  <select aria-label={t('business_hours.day')} className="nx-input flex-1" value={slot.day} onChange={e => updateSlot(i, 'day', e.target.value)}>
                    {!STANDARD_DAYS.includes(slot.day) && <option value={slot.day}>{slot.day}</option>}
                    {DAYS.map((d, idx) => <option key={d} value={String(idx+1)}>{t(`business_hours.days.${d}`)}</option>)}
                    <option value="2-6">{t('business_hours.weekdays')}</option>
                    <option value="1-7">{t('business_hours.every_day')}</option>
                  </select>
                  <input type="time" step="1" aria-label={t('business_hours.opens')} className="nx-input w-32" value={slot.open_time} onChange={e => updateSlot(i, 'open_time', e.target.value)}/>
                  <span className="text-gray-500">–</span>
                  <input type="time" step="1" aria-label={t('business_hours.closes')} className="nx-input w-32" value={slot.close_time} onChange={e => updateSlot(i, 'close_time', e.target.value)}/>
                  <button type="button" aria-label={t('business_hours.remove_slot')} onClick={() => removeSlot(i)} className="text-red-400 text-xs">✕</button>
                </div>
              ))}
              {data.schedule.length === 0 && <p className="text-gray-500 text-xs">{t('business_hours.empty')}</p>}
            </div>
          </div>

          <div>
            <div className="flex items-center justify-between mb-2">
              <p className="nx-label mb-0">{t('business_hours.holidays')}</p>
              <button type="button" className="nx-btn-ghost" disabled={data.holidays.length >= 366}
                onClick={() => setData('holidays', [...data.holidays, ''])}>{t('business_hours.add_holiday')}</button>
            </div>
            <div className="space-y-2">
              {data.holidays.map((holiday, index) => (
                <div className="flex items-center gap-2" key={index}>
                  <input type="date" required aria-label={t('business_hours.holiday_date')} className="nx-input" value={holiday}
                    onChange={e => setData('holidays', data.holidays.map((date, at) => at === index ? e.target.value : date))} />
                  <button type="button" className="nx-btn-ghost" onClick={() => setData('holidays', data.holidays.filter((_, at) => at !== index))}>
                    {t('business_hours.remove_holiday')}
                  </button>
                </div>
              ))}
            </div>
          </div>

          <label className="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" checked={data.enabled} onChange={e => setData('enabled', e.target.checked)} className="rounded"/>
            <span className="text-gray-300 text-sm">{t('business_hours.enabled')}</span>
          </label>


          {Object.entries(errors).filter(([field]) => field !== 'name').map(([field, message]) => (
            <p key={field} role="alert" className="nx-error">{message}</p>
          ))}

          <div className="flex gap-3 pt-2">
            <button type="submit" disabled={processing} className="nx-btn-primary px-6 py-2 text-sm">
              {t(processing ? 'business_hours.saving' : 'business_hours.save')}
            </button>
            <a href="/pbx/business-hours" className="nx-btn-secondary px-6 py-2 text-sm">{t('business_hours.cancel')}</a>
          </div>
        </form>
      </div>
    </AppLayout>
  );
}
