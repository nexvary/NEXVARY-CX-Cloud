import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ArrowLeft } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import AppLayout from '@/layouts/AppLayout';

interface Option { id: string; name: string }
interface Did {
  id: string;
  number: string;
  description: string | null;
  trunk_id: string | null;
  destination_type: string | null;
  destination_id: string | null;
  enabled: boolean;
}
interface Props {
  did: Did | null;
  readonly: boolean;
  trunks: Option[];
  destinations: Record<string, Option[]>;
}

export default function DidForm({ did, readonly, trunks, destinations }: Props) {
  const { t } = useTranslation();
  const title = t(readonly ? 'dids_page.view' : did ? 'dids_page.edit' : 'dids_page.create');
  const { data, setData, post, patch, errors, processing } = useForm({
    number: did?.number ?? '',
    description: did?.description ?? '',
    trunk_id: did?.trunk_id ?? '',
    destination_type: did?.destination_type ?? '',
    destination_id: did?.destination_id ?? '',
    enabled: did?.enabled ?? true,
  });
  const options = destinations[data.destination_type] ?? [];

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (readonly) return;
    if (did) patch('/pbx/dids/' + did.id);
    else post('/pbx/dids');
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="max-w-2xl space-y-4 p-4 sm:p-6">
        <div className="flex items-center gap-3">
          <Link href="/pbx/dids" className="nx-btn-ghost p-1.5" aria-label={t('dids_page.back')}>
            <ArrowLeft className="size-4 rtl:rotate-180" />
          </Link>
          <h1 className="nx-page-title">{title}</h1>
        </div>
        <form onSubmit={submit} className="nx-card space-y-4 p-4 sm:p-6">
          <fieldset disabled={readonly || processing} className="grid gap-4">
            <label className="nx-label">
              {t('dids_page.number')}
              <input className="nx-input font-mono" dir="ltr" type="tel" value={data.number} maxLength={30}
                onChange={event => setData('number', event.target.value)} required />
              {errors.number && <span role="alert" className="nx-error">{errors.number}</span>}
            </label>
            <label className="nx-label">
              {t('dids_page.description')}
              <input className="nx-input" value={data.description} maxLength={255}
                onChange={event => setData('description', event.target.value)} />
              {errors.description && <span role="alert" className="nx-error">{errors.description}</span>}
            </label>
            <label className="nx-label">
              {t('dids_page.gateway')}
              <select className="nx-input" value={data.trunk_id} onChange={event => setData('trunk_id', event.target.value)}>
                <option value="">{t('dids_page.no_gateway')}</option>
                {data.trunk_id && !trunks.some(trunk => trunk.id === data.trunk_id) && (
                  <option value={data.trunk_id}>{t('dids_page.unavailable')}</option>
                )}
                {trunks.map(trunk => <option key={trunk.id} value={trunk.id}>{trunk.name}</option>)}
              </select>
              {errors.trunk_id && <span role="alert" className="nx-error">{errors.trunk_id}</span>}
            </label>
            <label className="nx-label">
              {t('dids_page.route_to')}
              <select className="nx-input" value={data.destination_type}
                onChange={event => setData({ ...data, destination_type: event.target.value, destination_id: '' })}>
                <option value="">{t('dids_page.no_destination')}</option>
                {data.destination_type && !Object.hasOwn(destinations, data.destination_type) && (
                  <option value={data.destination_type}>{t('dids_page.unavailable')}</option>
                )}
                {Object.keys(destinations).map(type => <option key={type} value={type}>{t('dids_page.' + type)}</option>)}
              </select>
              {errors.destination_type && <span role="alert" className="nx-error">{errors.destination_type}</span>}
            </label>
            {data.destination_type && (
              <label className="nx-label">
                {t('dids_page.destination')}
                <select className="nx-input" value={data.destination_id} onChange={event => setData('destination_id', event.target.value)}>
                  <option value="">{t('dids_page.select_destination')}</option>
                  {data.destination_id && !options.some(option => option.id === data.destination_id) && (
                    <option value={data.destination_id}>{t('dids_page.unavailable')}</option>
                  )}
                  {options.map(option => <option key={option.id} value={option.id}>{option.name}</option>)}
                </select>
                {errors.destination_id && <span role="alert" className="nx-error">{errors.destination_id}</span>}
              </label>
            )}
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={data.enabled} onChange={event => setData('enabled', event.target.checked)} />
              {t('common.enabled')}
            </label>
          </fieldset>
          <div className="flex flex-wrap gap-3">
            {!readonly && (
              <button type="submit" className="nx-btn-primary" disabled={processing}>
                {t(processing ? 'common.loading' : 'common.save')}
              </button>
            )}
            <Link href="/pbx/dids" className="nx-btn-ghost">{t(readonly ? 'dids_page.back' : 'common.cancel')}</Link>
          </div>
        </form>
      </div>
    </AppLayout>
  );
}
