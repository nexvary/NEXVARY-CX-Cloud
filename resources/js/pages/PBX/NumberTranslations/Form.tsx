import { useTranslation } from 'react-i18next';
import React from 'react';
import { Head, useForm, Link } from '@inertiajs/react';
import { ArrowLeft, ArrowLeftRight } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface NumberTranslation {
  id?: string; name?: string; direction?: string; pattern?: string; replace?: string;
  strip_prefix?: string; add_prefix?: string; caller_id_override?: string;
  privacy_enabled?: boolean; enabled?: boolean; priority?: number;
}
interface Props { translation?: NumberTranslation; }

const NumberTranslationForm: React.FC<Props> = ({ translation }) => {
  const { t } = useTranslation();
  const isEdit = Boolean(translation?.id);
  const { data, setData, post, patch, processing, errors } = useForm({
    name:               translation?.name ?? '',
    direction:          translation?.direction ?? 'both',
    pattern:            translation?.pattern ?? '',
    replace:            translation?.replace ?? '',
    strip_prefix:       translation?.strip_prefix ?? '',
    add_prefix:         translation?.add_prefix ?? '',
    caller_id_override: translation?.caller_id_override ?? '',
    privacy_enabled:    translation?.privacy_enabled ?? false,
    priority:           translation?.priority ?? 100,
    enabled:            translation?.enabled ?? true,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (isEdit) patch(`/pbx/number-translations/${translation!.id}`);
    else post('/pbx/number-translations');
  };

  return (
    <AppLayout title={isEdit ? t('v1_forms.edit_translation') : t('v1_forms.new_translation')}>
      <Head title={isEdit ? t('v1_forms.edit_translation') : t('v1_forms.new_translation')} />
      <div className="nx-page-header flex items-center gap-3">
        <Link href="/pbx/number-translations" aria-label={t('common.back')} className="nx-btn-ghost p-1.5"><ArrowLeft aria-hidden="true" className="w-4 h-4 rtl:rotate-180" /></Link>
        <div>
          <h1 className="nx-page-title">{isEdit ? t('v1_forms.edit_translation') : t('v1_forms.new_translation')}</h1>
          <p className="nx-page-subtitle">{t('v1_forms.translation_description')}</p>
        </div>
      </div>
      <div className="p-4 sm:p-6 max-w-2xl nx-animate-in">
        <form onSubmit={submit} className="space-y-6">
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
              <ArrowLeftRight className="w-4 h-4" style={{ color: 'var(--nx-green)' }} /> {t('v1_forms.translation_rule')}
            </h2>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className="nx-label" htmlFor="numbertranslations-name">{t('v1_forms.rule_name')}</label>
                <input id="numbertranslations-name" className={`nx-input ${errors.name ? 'error' : ''}`} value={data.name}
                  onChange={e => setData('name', e.target.value)} placeholder="e.g. strip-country-code" />
                {errors.name && <p role="alert" className="nx-error mt-1">{errors.name}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="numbertranslations-direction">{t('v1_forms.direction')}</label>
                <select id="numbertranslations-direction" className="nx-input" value={data.direction} onChange={e => setData('direction', e.target.value)}>
                  <option value="both">{t('v1_forms.both')}</option>
                  <option value="inbound">{t('v1_forms.inbound')}</option>
                  <option value="outbound">{t('v1_forms.outbound')}</option>
                </select>
              </div>
              <div className="sm:col-span-2">
                <label className="nx-label" htmlFor="numbertranslations-pattern">{t('v1_forms.match_pattern')}</label>
                <input id="numbertranslations-pattern" className={`nx-input font-mono ${errors.pattern ? 'error' : ''}`}
                  value={data.pattern} onChange={e => setData('pattern', e.target.value)}
                  placeholder="^(\d{10})$" />
                {errors.pattern && <p role="alert" className="nx-error mt-1">{errors.pattern}</p>}
              </div>
              <div className="sm:col-span-2">
                <label className="nx-label" htmlFor="translation-replacement">{t('v1_forms.replacement')}</label>
                <input id="translation-replacement" className="nx-input font-mono" dir="ltr" value={data.replace}
                  onChange={e => setData('replace', e.target.value)} placeholder="$0" />
                {errors.replace && <p role="alert" className="nx-error mt-1">{errors.replace}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="translation-strip-prefix">{t('v1_forms.strip_prefix')}</label>
                <input id="translation-strip-prefix" className="nx-input font-mono" dir="ltr" value={data.strip_prefix}
                  onChange={e => setData('strip_prefix', e.target.value)} />
                {errors.strip_prefix && <p role="alert" className="nx-error mt-1">{errors.strip_prefix}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="numbertranslations-add_prefix">{t('v1_forms.add_prefix')}</label>
                <input id="numbertranslations-add_prefix" className="nx-input font-mono" value={data.add_prefix}
                  onChange={e => setData('add_prefix', e.target.value)} placeholder="e.g. +1" />
                {errors.add_prefix && <p role="alert" className="nx-error mt-1">{errors.add_prefix}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="numbertranslations-caller_id_override">{t('v1_forms.caller_id_override')}</label>
                <input id="numbertranslations-caller_id_override" className="nx-input font-mono" value={data.caller_id_override}
                  onChange={e => setData('caller_id_override', e.target.value)} placeholder={t('v1_forms.optional')} />
                {errors.caller_id_override && <p role="alert" className="nx-error mt-1">{errors.caller_id_override}</p>}
              </div>
              <div>
                <label className="nx-label" htmlFor="numbertranslations-priority">{t('v1_forms.priority')}</label>
                <input id="numbertranslations-priority" type="number" className="nx-input" value={data.priority as number}
                  onChange={e => setData('priority', parseInt(e.target.value))} />
              </div>
              <div className="flex items-center gap-6 sm:col-span-2">
                <label className="flex items-center gap-2 cursor-pointer">
                  <input id="numbertranslations-privacy" type="checkbox" className="nx-checkbox" checked={data.privacy_enabled as boolean}
                    onChange={e => setData('privacy_enabled', e.target.checked)} />
                  <span className="nx-label mb-0">{t('v1_forms.enable_privacy')}</span>
                </label>
                <label className="flex items-center gap-2 cursor-pointer">
                  <input type="checkbox" className="nx-checkbox" checked={data.enabled as boolean}
                    onChange={e => setData('enabled', e.target.checked)} />
                  <span className="nx-label mb-0">{t('v1_forms.enable_rule')}</span>
                </label>
              </div>
            </div>
          </div>
          <div className="flex gap-3">
            <button type="submit" disabled={processing} className="nx-btn-primary">
              <Save className="w-4 h-4" /> {processing ? t('common.loading') : t('common.save')}
            </button>
            <Link href="/pbx/number-translations" className="nx-btn-ghost">{t('common.cancel')}</Link>
          </div>
        </form>
      </div>
    </AppLayout>
  );
};
export default NumberTranslationForm;
