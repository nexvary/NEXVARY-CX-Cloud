import { Link } from '@inertiajs/react';
import { createPortal } from 'react-dom';
import { openPanel } from './Workspace';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ArrowUpRight, Star, X, PanelsTopLeft } from 'lucide-react';
import { ProductIcon } from '@/components/icons/ProductIcon';
import { groupTools, type Destination } from './sections';

type Props = {
  items: Destination[];
  userId?: string;
  active?: string;
  selected: string | null;
  select: (id: string | null) => void;
};

function readPaths(session: boolean, key: string) {
  try {
    const value: unknown = JSON.parse((session ? sessionStorage : localStorage).getItem(key) ?? '[]');
    return Array.isArray(value) ? value.filter((path): path is string => typeof path === 'string') : [];
  } catch {
    return [];
  }
}

export default function SectionNavigator({ items, userId, active, selected, select }: Props) {
  const { t, i18n } = useTranslation();
  const dialog = useRef<HTMLDivElement>(null);
  const search = useRef<HTMLInputElement>(null);
  const [query, setQuery] = useState('');
  const closeSearch = () => { setQuery(''); select(null); };
  const [storageError, setStorageError] = useState(false);
  const favoriteKey = 'nx-favorites-' + userId;
  const recentKey = 'nx-recent-' + userId;
  const [favorites, setFavorites] = useState(() => userId ? readPaths(false, favoriteKey) : []);
  const recent = userId ? readPaths(true, recentKey) : [];
  const sections = groupTools(items);
  const current = sections.find(home => home.id === selected);
  const title = selected === 'all' || selected === 'unread' || current ? selected : null;

  useEffect(() => {
    if (!userId || !active || active === '/dashboard') return;
    const next = [active, ...readPaths(true, recentKey).filter(path => path !== active)].slice(0, 6);
    try { sessionStorage.setItem(recentKey, JSON.stringify(next)); } catch { /* Session history is optional. */ }
  }, [active, recentKey, userId]);

  useEffect(() => {
    const panel = dialog.current;
    if (!panel) return;
    if (title) {

      panel.scrollTop = 0;
      search.current?.focus();
    }
  }, [title]);

  const toggle = (path: string) => {
    const next = favorites.includes(path) ? favorites.filter(value => value !== path) : [...favorites, path];
    setFavorites(next);
    try { localStorage.setItem(favoriteKey, JSON.stringify(next)); setStorageError(false); }
    catch { setStorageError(true); }
  };

  const all = sections.flatMap(home => home.items.map(item => ({ ...item, home })));
  const term = query.trim().toLocaleLowerCase();
  const results = all.filter(item =>
    (!current || current.id === item.home.id) && (title !== 'unread' || item.badge) &&
    [item.label, t('workspace.' + item.home.id)].some(value => value.toLocaleLowerCase().includes(term)));
  const shortcuts = (paths: string[], label: string) => {
    const links = results.filter(item => paths.includes(item.href))
      .sort((a, b) => paths.indexOf(a.href) - paths.indexOf(b.href));
    return links.length > 0 && <div className="mb-4 flex flex-wrap items-center gap-2 text-sm">
      <span className="text-nx-secondary">{label}</span>
      {links.map(item => <Link key={item.href} href={item.href} onClick={() => closeSearch()}
        className="rounded-full border border-nx px-3 py-1 hover:underline">{item.label}</Link>)}
    </div>;
  };

  return <>
    {sections.map(home => {
      const label = t('workspace.' + home.id);
      const count = home.items.reduce((sum, item) => sum + (item.badge ?? 0), 0);
      const isActive = home.items.some(item => item.href === active);
      const content = <>
        <ProductIcon name={home.icon} size={22} />
        <span className="flex-1">{label}</span>
        {count > 0 && <span className="nx-badge nx-badge-red">{count}</span>}
      </>;
      const style = 'nx-nav-item text-start w-full ' + (isActive ? 'active' : '');
      const href=home.id==='pbx' && items.some(i=>i.href==='/pbx/sip-profiles') ? '/pbx/sip-center' : home.items[0].href;
      return <Link key={home.id} href={href} className={style} data-section={home.id}
          aria-current={isActive?'page':undefined}>{content}</Link>;
    })}
    {createPortal(<div ref={dialog} hidden={!title} data-tool-search role="search" aria-labelledby="nx-section-heading"
      onKeyDown={e=>{if(e.key==='Escape'){e.stopPropagation();closeSearch();}}}
      className="fixed z-[250] top-16 inset-x-2 mx-auto max-h-[80dvh] max-w-4xl overflow-y-auto rounded-xl border border-nx bg-nx-base text-nx-primary shadow-2xl">
      {title && <div className="p-4 sm:p-7">
        <div className="mb-5 flex items-center gap-3">
          <ProductIcon name={current?.icon ?? 'dashboard'} size={36} />
          <h2 id="nx-section-heading" className="flex-1 text-xl font-semibold">{t('workspace.' + title)}</h2>
          <button className="nx-btn-ghost" type="button" aria-label={t('common.close')} onClick={() => closeSearch()}><X size={20}/></button>
        </div>
        <input ref={search} type="search" className="nx-input mb-5 w-full" value={query}
          aria-label={t('common.search_navigation')} placeholder={t('common.search_navigation')}
          onKeyDown={event => {
            if (event.key === 'Enter' && results.length === 1 && !event.nativeEvent.isComposing) {
              dialog.current?.querySelector<HTMLAnchorElement>('a[data-tool]')?.click();
            }
          }} onChange={event => setQuery(event.target.value)} />
        {title === 'all' && !term && <>
          {shortcuts(favorites, t('workspace.favorites'))}
          {shortcuts(recent, t('workspace.recent'))}
          <h3 className="mb-3 font-semibold">{t('workspace.tools')}</h3>
        </>}
        {storageError && <p role="alert">{t('workspace.saveError')}</p>}
        {results.length === 0 && <p role="status">{t(title === 'unread' && !term ? 'workspace.empty' : 'common.no_navigation_results')}</p>}
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {results.map(item => {
            const saved = favorites.includes(item.href);
            const accent = item.home.color;
            return <div key={item.href} className="relative flex rounded-xl border border-nx bg-nx-card shadow-sm motion-safe:transition-shadow hover:shadow-md"
              style={{ backgroundImage: 'linear-gradient(140deg,' + accent + '28,transparent 88%)', borderInlineStart: '3px solid ' + accent }}>
              <Link data-tool={item.href} aria-current={item.href === active ? 'page' : undefined} href={item.href} onClick={() => closeSearch()}
                className="flex min-h-28 flex-1 flex-col items-start justify-between gap-3 rounded-xl p-4 pe-11 text-sm font-semibold hover:underline">
                <ProductIcon name={item.icon} size={36} />
                <span>{item.label}{!!item.badge && <span className="nx-badge nx-badge-red ms-2">{item.badge}</span>}</span>
                <ArrowUpRight aria-hidden="true" size={16} className="absolute bottom-4 end-3 rtl:-scale-x-100"/>
              </Link>
              {/^\/(pbx|call-center|rtc|billing|crm|sms|email|settings|admin)(\/[a-z0-9-]+)*$/.test(item.href) && <button type="button" className="absolute end-0 top-10 p-3" data-open-panel={item.href}
                aria-label={(i18n.language==='ar'?'فتح في نافذة عمل ':'Open in workspace ')+item.label} onClick={()=>{openPanel(item.href,item.label);closeSearch();}}><PanelsTopLeft size={18}/></button>}
              {userId && <button type="button" className="absolute end-0 top-0 rounded-lg p-3" aria-pressed={saved}
                aria-label={t(saved ? 'workspace.unpin' : 'workspace.pin') + ' ' + item.label} onClick={() => toggle(item.href)}>
                <Star size={18} fill={saved ? 'currentColor' : 'none'}/>
              </button>}
            </div>;
          })}
        </div>
      </div>}
    </div>,document.body)}
  </>;
}
