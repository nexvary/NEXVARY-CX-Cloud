import { Head, Link, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, ArrowRight } from 'lucide-react';
import { Plus, Save, Trash2 } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

type Entry = { digit: string; action: string; param: string | null };
interface IvrMenu {
  id: string;
  name: string;
  greeting_file: string | null;
  prompt_locale: 'ar' | 'en';
  invalid_file: string | null;
  exit_file: string | null;
  timeout_ms: number;
  max_retries: number;
  enabled: boolean;
  entries: Entry[];
}
interface Props {
  menu?: IvrMenu | null;
  readonly?: boolean;
  extensions: { number: string; description: string | null }[];
  menus: { id: string; name: string }[];
  ringGroups: { id: string; name: string }[];
  queues: { id: string; name: string }[];
}

const actions = ['hangup', 'transfer', 'ivr', 'ring_group', 'queue'];

export default function IvrForm({ menu, readonly = false, extensions, menus, ringGroups, queues }: Props) {
  const { t, i18n } = useTranslation();
  const rtl = i18n.dir() === 'rtl';
  const BackArrow = rtl ? ArrowRight : ArrowLeft;
  const label = (key: string) => t(`ivr_editor.${key}`);
  const title = label(readonly ? 'view' : menu ? 'edit' : 'new');
  const namedDestinations: Partial<Record<string, Props['menus']>> = { ivr: menus, ring_group: ringGroups, queue: queues };
  const { data, setData, transform, post, patch, processing, errors } = useForm({
    name: menu?.name ?? '',
    greeting_file: menu?.greeting_file ?? '',
    prompt_locale: menu?.prompt_locale ?? 'en',
    invalid_file: menu?.invalid_file ?? '',
    exit_file: menu?.exit_file ?? '',
    timeout_ms: menu?.timeout_ms ?? 10000,
    max_retries: menu?.max_retries ?? 3,
    enabled: menu?.enabled ?? true,
    entries: (menu?.entries ?? []).map(({ digit, action, param }) => ({ digit, action, param })),
  });
  const fieldError = (field: string) => {
    const message = (errors as Record<string, string | undefined>)[field];
    return message && <p role="alert" className="nx-error">{message}</p>;
  };

  const changeEntry = (index: number, entry: Entry) => {
    setData('entries', data.entries.map((previous, current) => current === index ? entry : previous));
  };

  const handleSubmit = (event: React.FormEvent) => {
    event.preventDefault();
    if (readonly) return;
    transform(payload => {
      // Preserve historical entries on unrelated edits, including entries from older clients.
      if (!menu || JSON.stringify(payload.entries) !== JSON.stringify(menu.entries.map(({ digit, action, param }) => ({ digit, action, param })))) {
        return payload;
      }
      const { entries: omittedEntries, ...settings } = payload;
      void omittedEntries;
      return settings;
    });
    if (menu) patch(`/pbx/ivr/${menu.id}`);
    else post('/pbx/ivr');
  };

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="p-4 sm:p-6 max-w-3xl space-y-6">
        <div className="flex items-center gap-3">
          <Link href="/pbx/ivr" className="nx-btn-ghost p-1.5" aria-label={t('nav.ivr')}>
            <BackArrow className="w-4 h-4" aria-hidden="true" />
          </Link>
          <h1 className="text-xl font-bold text-nx-primary">{title}</h1>
        </div>

        <form onSubmit={handleSubmit} className="nx-card p-4 sm:p-6 space-y-5">
          <fieldset disabled={readonly} className="space-y-5">
            <div>
              <label className="nx-label" htmlFor="ivr-name">{label('name')}</label>
              <input id="ivr-name" className="nx-input" value={data.name} onChange={e => setData('name', e.target.value)} required />
              {fieldError('name')}
            </div>
            <div>
              <label className="nx-label" htmlFor="ivr-prompt-locale">{label('prompt_locale')}</label>
              <select id="ivr-prompt-locale" className="nx-input" value={data.prompt_locale}
                      onChange={e => setData('prompt_locale', e.target.value === 'ar' ? 'ar' : 'en')}>
                <option value="en">{label('english')}</option>
                <option value="ar">{label('arabic')}</option>
              </select>
              {fieldError('prompt_locale')}
            </div>
            <div>
              <label className="nx-label" htmlFor="ivr-greeting">{label('greeting')}</label>
              <input id="ivr-greeting" className="nx-input" dir="ltr" required={data.prompt_locale === 'ar'} placeholder="ivr/ivr-enter_ext.wav"
                     value={data.greeting_file} onChange={e => setData('greeting_file', e.target.value)} />
              {fieldError('greeting_file')}
            </div>
            <div className="grid sm:grid-cols-2 gap-4">
              <div>
                <label className="nx-label" htmlFor="ivr-invalid">{label('invalid_prompt')}</label>
                <input id="ivr-invalid" className="nx-input" dir="ltr" value={data.invalid_file}
                       onChange={e => setData('invalid_file', e.target.value)} />
                {fieldError('invalid_file')}
              </div>
              <div>
                <label className="nx-label" htmlFor="ivr-exit">{label('exit_prompt')}</label>
                <input id="ivr-exit" className="nx-input" dir="ltr" value={data.exit_file}
                       onChange={e => setData('exit_file', e.target.value)} />
                {fieldError('exit_file')}
              </div>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div>
                <label className="nx-label" htmlFor="ivr-timeout">{label('timeout')}</label>
                <input id="ivr-timeout" type="number" className="nx-input" value={data.timeout_ms}
                       onChange={e => setData('timeout_ms', e.target.valueAsNumber)} min={1000} max={60000} required />
                {fieldError('timeout_ms')}
              </div>
              <div>
                <label className="nx-label" htmlFor="ivr-retries">{label('retries')}</label>
                <input id="ivr-retries" type="number" className="nx-input" value={data.max_retries}
                       onChange={e => setData('max_retries', e.target.valueAsNumber)} min={1} max={10} required />
                {fieldError('max_retries')}
              </div>
            </div>
            <div>
              <label className="flex items-center gap-2 text-sm text-nx-primary">
                <input type="checkbox" checked={data.enabled} onChange={e => setData('enabled', e.target.checked)} />
                {t('management.enabled')}
              </label>
              {fieldError('enabled')}
            </div>

            <section className="space-y-3" aria-labelledby="ivr-digit-routes">
              <div className="flex flex-wrap gap-2 items-center justify-between">
                <h2 id="ivr-digit-routes" className="font-semibold text-nx-primary">{label('routes')}</h2>
                {!readonly && <button type="button" className="nx-btn-ghost gap-2" disabled={data.entries.length >= 20}
                    onClick={() => setData('entries', [...data.entries, { digit: '', action: 'hangup', param: null }])}>
                    <Plus className="w-4 h-4" aria-hidden="true" /> {label('add')}
                </button>}
              </div>
              {fieldError('entries')}
              {data.entries.length === 0 && <p className="text-sm text-nx-muted">{label('empty')}</p>}
              {data.entries.map((entry, index) => {
                const destinations = entry.action === 'transfer'
                  ? extensions.map(item => ({ value: item.number, label: item.description ? `${item.number} — ${item.description}` : item.number }))
                  : (namedDestinations[entry.action] ?? []).map(item => ({ value: item.id, label: item.name }));
                return (
                  <div key={index} className="rounded-lg border border-nx-border p-3 grid sm:grid-cols-[5rem_1fr_1fr_auto] gap-3 items-start">
                    <label className="nx-label">{label('digit')}
                      <input className="nx-input" dir="ltr" inputMode="numeric" pattern="[0-9]{1,2}" maxLength={2}
                             value={entry.digit} onChange={e => changeEntry(index, { ...entry, digit: e.target.value })} required />
                      {fieldError(`entries.${index}.digit`)}
                    </label>
                    <label className="nx-label">{label('action')}
                      <select className="nx-input" value={entry.action}
                              onChange={e => changeEntry(index, { ...entry, action: e.target.value, param: null })}>
                        {actions.map(action => <option key={action} value={action}>{label(action)}</option>)}
                        {!actions.includes(entry.action) && <option value={entry.action}>{entry.action}</option>}
                      </select>
                      {fieldError(`entries.${index}.action`)}
                    </label>
                    {entry.action !== 'hangup' && actions.includes(entry.action) && <label className="nx-label">{label('destination')}
                      <select className="nx-input" value={entry.param ?? ''}
                              onChange={e => changeEntry(index, { ...entry, param: e.target.value })} required>
                        <option value="">{label('select')}</option>
                        {entry.param && !destinations.some(destination => destination.value === entry.param) &&
                          <option value={entry.param}>{label('unavailable')} ({entry.param})</option>}
                        {destinations.map(destination => <option key={destination.value} value={destination.value}>{destination.label}</option>)}
                      </select>
                      {fieldError(`entries.${index}.param`)}
                    </label>}
                    {!readonly && <button className="nx-btn-ghost sm:col-start-4 sm:mt-5" type="button" aria-label={label('remove')}
                        onClick={() => setData('entries', data.entries.filter((_, current) => current !== index))}>
                        <Trash2 className="w-4 h-4" aria-hidden="true" />
                    </button>}
                  </div>
                );
              })}
            </section>
          </fieldset>
          {!readonly && <button type="submit" disabled={processing} className="nx-btn-primary gap-2">
            <Save className="w-4 h-4" aria-hidden="true" /> {label('save')}
          </button>}
        </form>
      </div>
    </AppLayout>
  );
}
