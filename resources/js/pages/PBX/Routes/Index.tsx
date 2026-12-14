import { useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Head, Link, router } from '@inertiajs/react';
import { GitBranch } from 'lucide-react';
import { Plus, Edit, Trash2 } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';
import PbxDeleteDialog from '@/components/PbxDeleteDialog';

interface Route { id: string; name: string; did?: string; dial_pattern?: string; destination?: string; trunk?: { name: string } | null; priority: number; enabled: boolean }
interface Props { type: 'inbound' | 'outbound'; routes: Route[] }

function OutboundPattern({ pattern, enabled }: { pattern?: string; enabled: boolean }) {
  const { t } = useTranslation();
  const [result, setResult] = useState<'copied' | 'copy_error'>();
  // Only a single literal international destination is safe to copy. Never expand a regex.
  const literal = enabled && pattern?.match(/^\^?\\\+([1-9][0-9]{6,14})\$?$/);
  async function copyDestination() {
    if (!literal) return;
    try {
      await navigator.clipboard.writeText('+' + literal[1]);
      setResult('copied');
    } catch {
      setResult('copy_error');
    }
  }
  return (
    <>
      <bdi dir="ltr">{pattern || '—'}</bdi>
      {literal && (
        <button type="button" className="nx-btn-ghost block text-xs" onClick={copyDestination}>
          {t('pbx_lists.copy_destination')}
        </button>
      )}
      <span role="status">{result && t('pbx_lists.destination_' + result)}</span>
    </>
  );
}

export default function RoutesIndex({ type, routes }: Props) {
  const { t } = useTranslation();
  const heading = useRef<HTMLHeadingElement>(null);
  const [selected, setSelected] = useState<Route | null>(null);
  const isInbound = type === 'inbound';
  const title = t(isInbound ? 'nav.inbound_routes' : 'nav.outbound_routes');
  const prefix = isInbound ? '/pbx/inbound-routes' : '/pbx/outbound-routes';

  function deleted() {
    setSelected(null);
    const options = { only: ['routes'], onFinish: () => heading.current?.focus() };
    router.reload(options);
  }

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="p-4 sm:p-6 space-y-6">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h1 ref={heading} tabIndex={-1} className="text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>
              {title}
            </h1>
            <p className="text-sm text-nx-muted mt-0.5">{t('pbx_lists.route_count', { count: routes.length })}</p>
          </div>
          <Link href={`${prefix}/create`} className="nx-btn-primary gap-2">
            <Plus className="w-4 h-4" /> {t('pbx_lists.route_add')}
          </Link>
        </div>

        <div className="nx-card overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-nx text-nx-muted text-xs uppercase tracking-wider">
                <th className="text-start px-4 py-3">{t('pbx_lists.name')}</th>
                <th className="text-start px-4 py-3">{isInbound ? 'DID' : t('pbx_lists.dial_pattern')}</th>
                <th className="text-start px-4 py-3">{t(isInbound ? 'pbx_lists.destination' : 'nav.trunks')}</th>
                <th className="text-start px-4 py-3">{t('pbx_lists.priority')}</th>
                <th className="text-start px-4 py-3">{t('queue_page.status')}</th>
                <th className="px-4 py-3 text-end">{t('queue_page.actions')}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-nx">
              {routes.map(route => (
                <tr key={route.id} className="hover:bg-white/[0.02] transition-colors">
                  <td className="px-4 py-3 font-medium" style={{ color: 'var(--nx-silver)' }}>
                    <div className="flex items-center gap-2">
                      <GitBranch className="w-4 h-4 text-nx-primary shrink-0" />
                      {route.name}
                    </div>
                  </td>
                  <td className="px-4 py-3 font-mono text-nx-muted">
                    {isInbound ? (route.did || t('pbx_lists.any')) : <OutboundPattern key={route.dial_pattern} pattern={route.dial_pattern} enabled={route.enabled} />}
                  </td>
                  <td className="px-4 py-3 text-nx-muted">{(isInbound ? route.destination : route.trunk?.name) || '—'}</td>
                  <td className="px-4 py-3 text-nx-muted">{route.priority}</td>
                  <td className="px-4 py-3">
                    <span className={`nx-badge ${route.enabled ? 'nx-badge-green' : 'nx-badge-red'}`}>
                      {t(route.enabled ? 'common.enabled' : 'common.disabled')}
                    </span>
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex items-center gap-2 justify-end">
                      <Link href={`${prefix}/${route.id}/edit`} className="nx-btn-ghost p-1.5"
                        aria-label={t('pbx_lists.edit_named', { name: route.name })}>
                        <Edit className="w-4 h-4" />
                      </Link>
                      <button type="button" onClick={() => setSelected(route)} className="nx-btn-ghost p-1.5 text-red-400"
                        aria-label={t('pbx_lists.delete_route', { name: route.name })}>
                        <Trash2 className="w-4 h-4" />
                      </button>
                    </div>
                  </td>
                </tr>
              ))}
              {routes.length === 0 && (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-nx-muted">
                    {t(isInbound ? 'pbx_lists.inbound_empty' : 'pbx_lists.outbound_empty')}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </div>
      {selected && <PbxDeleteDialog url={prefix + '/' + selected.id}
        title={t('pbx_lists.delete_route', { name: selected.name })}
        onCancel={() => setSelected(null)} onDeleted={deleted} />}
    </AppLayout>
  );
}
