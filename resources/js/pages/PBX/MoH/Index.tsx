import { useTranslation } from 'react-i18next';
import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';

interface MohClass {
  id: string;
  name: string;
  source: 'files' | 'stream_url';
  stream_url: string | null;
  shuffle: boolean;
  enabled: boolean;
}

export default function MohIndex({ classes }: { classes: MohClass[] }) {
  const { t } = useTranslation();
  const [adding, setAdding] = useState(false);
  const { data, setData, post, processing, reset, errors } = useForm({
    name: '', source: 'files' as 'files' | 'stream_url', stream_url: '', shuffle: false, enabled: true,
  });

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    post('/pbx/moh', { onSuccess: () => { setAdding(false); reset(); } });
  };

  return (
    <AppLayout>
      <Head title={t('pbx_catalog.music_on_hold')} />
      <div className="p-6 max-w-4xl mx-auto space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h1 className="text-xl font-semibold text-nx-primary">{t('pbx_catalog.music_on_hold')}</h1>
          <button onClick={() => setAdding(!adding)} className="nx-btn-primary text-sm px-4 py-2">
            {adding ? t('pbx_catalog.cancel') : t('pbx_catalog.new_class')}
          </button>
        </div>

        {adding && (
          <form onSubmit={submit} className="nx-card p-4 space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div>
                <label htmlFor="moh-name" className="nx-label">{t('pbx_catalog.name')}</label>
                <input id="moh-name" className="nx-input" value={data.name} onChange={e => setData('name', e.target.value)} required/>
              </div>
              <div>
                <label htmlFor="moh-source" className="nx-label">{t('pbx_catalog.source')}</label>
                <select id="moh-source" className="nx-input" value={data.source} onChange={e => setData('source', e.target.value as 'files' | 'stream_url')}>
                  <option value="files">{t('pbx_catalog.local_files')}</option>
                  <option value="stream_url">{t('pbx_catalog.stream_url')}</option>
                </select>
              </div>
            </div>
            {data.source === 'stream_url' && (
              <div>
                <label htmlFor="moh-stream_url" className="nx-label">{t('pbx_catalog.stream_url')}</label>
                <input id="moh-stream_url" className="nx-input" value={data.stream_url} onChange={e => setData('stream_url', e.target.value)} placeholder="example.com/stream.mp3"/>
              </div>
            )}
            <div className="flex items-center gap-4">
              <label className="flex items-center gap-2 text-sm text-nx-secondary cursor-pointer">
                <input type="checkbox" checked={data.shuffle} onChange={e => setData('shuffle', e.target.checked)} className="rounded"/>
                {t('pbx_catalog.shuffle_files')}
              </label>
              <label className="flex items-center gap-2 text-sm text-nx-secondary cursor-pointer">
                <input type="checkbox" checked={data.enabled} onChange={e => setData('enabled', e.target.checked)} className="rounded"/>
                {t('pbx_catalog.enabled')}
              </label>
            </div>
            {Object.entries(errors).map(([key, error]) => <p key={key} role="alert" className="nx-error">{error}</p>)}
            <button type="submit" disabled={processing} className="nx-btn-primary text-sm px-5 py-1.5">
              {processing ? t('pbx_catalog.saving') : t('pbx_catalog.create')}
            </button>
          </form>
        )}

        {classes.length === 0 ? (
          <p className="text-nx-secondary text-sm">{t('pbx_catalog.no_moh_classes_configured')}</p>
        ) : (
          <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('pbx_catalog.music_on_hold')}>
            <table className="w-full text-sm">
              <thead className="bg-white/5 text-nx-secondary text-xs uppercase">
                <tr>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.name')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.source')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.shuffle')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.status')}</th>
                  <th className="px-4 py-3"/>
                </tr>
              </thead>
              <tbody className="divide-y divide-white/5">
                {classes.map(c => (
                  <tr key={c.id} className="hover:bg-white/5">
                    <td className="px-4 py-3 text-nx-primary">{c.name}</td>
                    <td className="px-4 py-3 text-nx-secondary">
                      {c.source === 'stream_url' ? <span className="font-mono text-xs">{c.stream_url}</span> : t('pbx_catalog.local_files')}
                    </td>
                    <td className="px-4 py-3 text-nx-secondary">{c.shuffle ? t('trunk_list.yes') : t('trunk_list.no')}</td>
                    <td className="px-4 py-3">
                      <span className={`text-xs px-2 py-0.5 rounded ${c.enabled ? 'bg-green-500/20 text-green-400' : 'bg-gray-500/20 text-nx-secondary'}`}>
                        {c.enabled ? t('pbx_catalog.active') : t('pbx_catalog.inactive')}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-end">
                      <ResourceDeleteAction url={`/pbx/moh/${c.id}`} subject={c.name} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </AppLayout>
  );
}
