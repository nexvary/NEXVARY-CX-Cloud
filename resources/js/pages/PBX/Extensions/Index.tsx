import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Head, Link, router } from '@inertiajs/react';
import { Phone, PhoneForwarded, MicOff } from 'lucide-react';
import { Plus, Edit, Trash2 } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';
import PbxDeleteDialog from '@/components/PbxDeleteDialog';

interface Extension {
  id: string;
  number: string;
  description: string | null;
  dnd_enabled: boolean;
  forward_enabled: boolean;
  forward_destination: string | null;
  enabled: boolean;
}

interface Props {
  extensions: {
    data: Extension[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
  };
}

export default function ExtensionsIndex({ extensions }: Props) {
  const { t } = useTranslation();
  const heading = useRef<HTMLHeadingElement>(null);
  const [selected, setSelected] = useState<Extension | null>(null);
  const title = t('nav.extensions');
  const prefix = '/pbx/extensions';

  function deleted() {
    setSelected(null);
    const options = { only: ['extensions'], onFinish: () => heading.current?.focus() };
    if (extensions.data.length === 1 && extensions.prev_page_url) {
      router.visit(extensions.prev_page_url, { ...options, preserveState: true });
      return;
    }
    router.reload(options);
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />

      <div className="nx-page-header flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 ref={heading} tabIndex={-1} className="nx-page-title">{title}</h1>
          <p className="nx-page-subtitle">{t('pbx_lists.extension_subtitle')}</p>
        </div>
        <Link href="/pbx/extensions/create" className="nx-btn-primary">
          <Plus className="w-4 h-4" />
          {t('pbx_lists.extension_add')}
        </Link>
      </div>

      <div className="p-4 sm:p-6 nx-animate-in">
        <div className="nx-card overflow-x-auto">
          <table className="nx-table">
            <thead>
              <tr>
                <th>{t('pbx_lists.extension')}</th>
                <th>{t('pbx_lists.name')}</th>
                <th>{t('pbx_lists.flags')}</th>
                <th>{t('queue_page.status')}</th>
                <th className="text-end pe-4">{t('queue_page.actions')}</th>
              </tr>
            </thead>
            <tbody>
              {extensions.data.length === 0 && (
                <tr>
                  <td colSpan={5} className="text-center py-12 text-nx-muted">
                    <Phone className="w-10 h-10 mx-auto mb-3 opacity-30" />
                    <p>{t('pbx_lists.extensions_empty')}</p>
                    <Link href="/pbx/extensions/create" className="nx-btn-primary mt-4 inline-flex">
                      <Plus className="w-4 h-4" /> {t('pbx_lists.extension_first')}
                    </Link>
                  </td>
                </tr>
              )}
              {extensions.data.map(ext => (
                <tr key={ext.id}>
                  <td>
                    <span className="font-mono text-lg font-semibold" style={{ color: 'var(--nx-success-text)' }}>
                      {ext.number}
                    </span>
                  </td>
                  <td className="font-medium text-nx-primary">{ext.description}</td>
                  <td>
                    <div className="flex items-center gap-1.5">
                      {ext.dnd_enabled && (
                        <span className="nx-badge nx-badge-yellow" title={t('pbx_lists.dnd')}>
                          <MicOff className="w-3 h-3 me-1" /> {t('pbx_lists.dnd')}
                        </span>
                      )}
                      {ext.forward_enabled && (
                        <span className="nx-badge nx-badge-blue" title={t('pbx_lists.forward_to', { destination: ext.forward_destination })}>
                          <PhoneForwarded className="w-3 h-3 me-1" /> {t('pbx_lists.forward')}
                        </span>
                      )}
                    </div>
                  </td>
                  <td>
                    <span className={`nx-badge ${ext.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      <span className={`nx-dot me-1.5 ${ext.enabled ? 'nx-dot-green' : 'nx-dot-red'}`} />
                      {t(ext.enabled ? 'common.enabled' : 'common.disabled')}
                    </span>
                  </td>
                  <td>
                    <div className="flex items-center justify-end gap-1 pe-2">
                      <Link
                        href={`/pbx/extensions/${ext.id}/edit`}
                        className="nx-btn-ghost p-1.5"
                        aria-label={t('pbx_lists.edit_named', { name: ext.number })}
                      >
                        <Edit className="w-3.5 h-3.5" />
                      </Link>
                      <button
                        type="button" onClick={() => setSelected(ext)}
                        className="nx-btn-ghost p-1.5 text-red-400 hover:text-red-300"
                        aria-label={t('pbx_lists.delete_extension', { name: ext.number })}
                      >
                        <Trash2 className="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>

        </div>
        {extensions.last_page > 1 && (
          <nav aria-label={title} className="mt-4 flex flex-wrap items-center gap-3 text-sm text-nx-muted">
            <span>{t('pbx_lists.pagination', { page: extensions.current_page, pages: extensions.last_page })}</span>
            {extensions.prev_page_url && <Link preserveScroll href={extensions.prev_page_url} className="nx-btn-secondary">{t('queue_page.previous')}</Link>}
            {extensions.next_page_url && <Link preserveScroll href={extensions.next_page_url} className="nx-btn-secondary">{t('queue_page.next')}</Link>}
          </nav>
        )}
      </div>
      {selected && <PbxDeleteDialog url={prefix + '/' + selected.id}
        title={t('pbx_lists.delete_extension', { name: selected.number })}
        onCancel={() => setSelected(null)} onDeleted={deleted} />}
    </AppLayout>
  );
}
