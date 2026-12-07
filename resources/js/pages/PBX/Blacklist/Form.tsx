import { useTranslation } from 'react-i18next';
import { Head } from '@inertiajs/react';
import { useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';

interface Entry {
  id?: string;
  pattern: string;
  pattern_type: 'exact' | 'prefix' | 'regex';
  direction: 'inbound' | 'outbound' | 'both';
  description: string;
  enabled: boolean;
}

export default function BlacklistForm({ entry }: { entry: Entry | null }) {
  const { t } = useTranslation();
  const { data, setData, post, patch, processing, errors } = useForm({
    pattern:      entry?.pattern      ?? '',
    pattern_type: entry?.pattern_type ?? 'exact',
    direction:    entry?.direction    ?? 'inbound',
    description:  entry?.description  ?? '',
    enabled:      entry?.enabled      ?? true,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (entry?.id) {
      patch(`/pbx/blacklist/${entry.id}`);
    } else {
      post('/pbx/blacklist');
    }
  };

  return (
    <AppLayout>
      <Head title={entry ? t('operation_forms.edit_blacklist') : t('operation_forms.add_blacklist')} />
      <div className="p-4 sm:p-6 max-w-lg mx-auto">
        <h1 className="text-xl font-semibold text-nx-primary mb-6">{entry ? t('operation_forms.edit_blacklist') : t('operation_forms.add_blacklist')}</h1>
        <form onSubmit={submit} className="space-y-4">
          <div>
            <label className="nx-label" htmlFor="blacklist-pattern">{t('pbx_catalog.pattern')}</label>
            <input id="blacklist-pattern" className={`nx-input ${errors.pattern ? 'error' : ''}`} value={data.pattern}
              onChange={e => setData('pattern', e.target.value)} dir="ltr" placeholder="+15550001234"/>
            {errors.pattern && <p role="alert" className="nx-error mt-1">{errors.pattern}</p>}
          </div>

          <div>
            <label className="nx-label" htmlFor="blacklist-pattern_type">{t('operation_forms.pattern_type')}</label>
            <select id="blacklist-pattern_type" className="nx-input" value={data.pattern_type} onChange={e => setData('pattern_type', e.target.value as 'exact' | 'prefix' | 'regex')}>
              <option value="exact">{t('operation_forms.exact')}</option>
              <option value="prefix">{t('operation_forms.prefix')}</option>
              <option value="regex">{t('operation_forms.regex')}</option>
            </select>
          </div>

          <div>
            <label className="nx-label" htmlFor="blacklist-direction">{t('pbx_catalog.direction')}</label>
            <select id="blacklist-direction" className="nx-input" value={data.direction} onChange={e => setData('direction', e.target.value as 'inbound' | 'outbound' | 'both')}>
              <option value="inbound">{t('operation_forms.incoming')}</option>
              <option value="outbound">{t('operation_forms.outgoing')}</option>
              <option value="both">{t('operation_forms.both')}</option>
            </select>
          </div>

          <div>
            <label className="nx-label" htmlFor="blacklist-description">{t('operation_forms.optional_description')}</label>
            <input id="blacklist-description" className="nx-input" value={data.description}
              onChange={e => setData('description', e.target.value)}/>
          </div>

          <label className="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" checked={data.enabled} onChange={e => setData('enabled', e.target.checked)} className="rounded"/>
            <span className="text-nx-secondary text-sm">{t('common.enabled')}</span>
          </label>

          <div className="flex gap-3 pt-2">
            <button type="submit" disabled={processing} className="nx-btn-primary px-6 py-2 text-sm">
              {processing ? t('common.loading') : t('common.save')}
            </button>
            <a href="/pbx/blacklist" className="nx-btn-secondary px-6 py-2 text-sm">{t('common.cancel')}</a>
          </div>
          {Object.entries(errors).filter(([field]) => field !== 'pattern').map(([field, error]) =>
            <p key={field} role="alert" className="nx-error">{error}</p>)}
        </form>
      </div>
    </AppLayout>
  );
}
