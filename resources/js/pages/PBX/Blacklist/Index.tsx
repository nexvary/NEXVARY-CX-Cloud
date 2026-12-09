import ResourceDeleteAction from '@/components/ResourceDeleteAction';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';
import { useTranslation } from 'react-i18next';

interface Entry {
  id: string;
  pattern: string;
  pattern_type: 'exact' | 'prefix' | 'regex';
  direction: 'inbound' | 'outbound' | 'both';
  description: string | null;
  enabled: boolean;
}

interface Props { entries: Entry[] }

export default function BlacklistIndex({ entries }: Props) {
  const { t } = useTranslation();


  return (
    <AppLayout>
      <Head title={t('nav.blacklist')} />
      <div className="p-6 max-w-5xl mx-auto space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h1 className="text-xl font-semibold text-nx-primary">{t('nav.blacklist')}</h1>
          <Link href="/pbx/blacklist/create" className="nx-btn-primary text-sm px-4 py-2">
            + {t('common.add')}
          </Link>
        </div>

        {entries.length === 0 ? (
          <p className="text-nx-secondary text-sm">{t('common.no_records')}</p>
        ) : (
          <div className="nx-card overflow-x-auto" tabIndex={0} role="region" aria-label={t('nav.blacklist')}>
            <table className="w-full text-sm">
              <thead className="bg-white/5 text-nx-secondary text-xs uppercase">
                <tr>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.pattern')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.type')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.direction')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.description')}</th>
                  <th className="px-4 py-3 text-start">{t('pbx_catalog.status')}</th>
                  <th className="px-4 py-3"/>
                </tr>
              </thead>
              <tbody className="divide-y divide-white/5">
                {entries.map(e => (
                  <tr key={e.id} className="hover:bg-white/5">
                    <td className="px-4 py-3 font-mono text-nx-primary">{e.pattern}</td>
                    <td className="px-4 py-3 text-nx-secondary">{t('operation_forms.' + e.pattern_type)}</td>
                    <td className="px-4 py-3">
                      <span className="nx-badge nx-badge-blue">
                        {t('call_records.' + e.direction, { defaultValue: t('operation_forms.both') })}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-nx-secondary">{e.description ?? '—'}</td>
                    <td className="px-4 py-3">
                      <span className={`text-xs px-2 py-0.5 rounded ${e.enabled ? 'bg-green-500/20 text-[var(--nx-success-text)]' : 'bg-gray-500/20 text-nx-secondary'}`}>
                        {e.enabled ? t('pbx_catalog.active') : t('pbx_catalog.inactive')}
                      </span>
                    </td>
                    <td className="px-4 py-3 text-end space-x-3 rtl:space-x-reverse">
                      <Link href={`/pbx/blacklist/${e.id}/edit`} className="underline text-nx-primary text-xs">{t('pbx_catalog.edit')}</Link>
                      <ResourceDeleteAction url={`/pbx/blacklist/${e.id}`} subject={e.pattern} />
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
