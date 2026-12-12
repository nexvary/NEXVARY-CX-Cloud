import HeaderClock from '@/components/design/HeaderClock';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, useEffect, useCallback, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { ChevronDown, LogOut, Menu, X, Sun, Moon } from 'lucide-react';
import { ProductIcon, Search, type ProductIconName } from '@/components/icons/ProductIcon';

interface PageProps {
  browserRegistration?: boolean;
  auth: {
    user: { id?: string; name: string; email?: string; role?: string };
    roles?: string[];
    managePlatformAdministrators?: boolean;
    systemOwner?: boolean;
    engineeringMfaUntil?: number;
    testLoginMfaPaused?: boolean;
    tenantAssigned?: boolean;
    tenantContext?: boolean;
  };
  fusionPbx?: boolean;
  managedGateways?: boolean;
  managedOutbound?: boolean;
  pbxStatus?: {
    connected: boolean;
    active_calls?: number | null;
    version?: string;
  };
  pbx?: PageProps['pbxStatus'];
  unread?: {
    sms: number;
    email: number;
    tickets: number;
  };
  flash?: {
    success?: string;
    error?: string;
  };
  [key: string]: unknown;
}

interface NavItem {
  label: string;
  href: string;
  icon: ProductIconName;
  badge?: number;
  roles?: string[];
  children?: NavItem[];
}

// ── Theme Hook (CX12) ────────────────────────────────────────────────────────
// Night = default glossy black; Day = light surfaces + silver accents
type Theme = 'night' | 'day';

const STORAGE_KEY = 'nx-theme';

const getInitialTheme = (): Theme => {
  if (typeof window === 'undefined') return 'night';
  const stored = localStorage.getItem(STORAGE_KEY) as Theme | null;
  if (stored === 'day' || stored === 'night') return stored;
  return window.matchMedia('(prefers-color-scheme: light)').matches ? 'day' : 'night';
};

const useTheme = (): [Theme, () => void] => {
  const [theme, setTheme] = useState<Theme>(getInitialTheme);

  useEffect(() => {
    document.documentElement.setAttribute('data-nx-theme', theme);
    localStorage.setItem(STORAGE_KEY, theme);
  }, [theme]);

  const toggle = useCallback(() => setTheme(t => t === 'night' ? 'day' : 'night'), []);

  return [theme, toggle];
};

// ── Navigation Config ─────────────────────────────────────────────────────

const useNavItems = (unread: { sms: number; email: number; tickets: number }, browserRegistration: boolean, managePlatformAdministrators: boolean, systemOwner: boolean): NavItem[] => {
  const { t, i18n } = useTranslation();
  return [
    {
      label: t('nav.dashboard'),
      href: '/dashboard',
      icon: 'dashboard',
    },
    {
      label: t('nav.administration'),
      href: '/admin',
      icon: 'security',
      roles: ['superadmin', 'admin'],
    },
    {
      label: t('nav.call_freeze'),
      href: '/admin/call-freeze',
      icon: 'telephony',
      roles: ['superadmin', 'admin'],
    },
    {
      label: t('nav.pbx'),
      href: '#pbx',
      icon: 'telephony',
      roles: ['superadmin', 'admin'],
      children: [
        { label: t('nav.extensions'), href: '/pbx/extensions', icon: 'extension' },
        { label: t('nav.trunks'), href: '/pbx/trunks', icon: 'gateway' },
        { label: t('nav.did_numbers'), href: '/pbx/dids', icon: 'extension' },
        { label: t('nav.inbound_routes'), href: '/pbx/inbound-routes', icon: 'inbound' },
        { label: t('nav.outbound_routes'), href: '/pbx/outbound-routes', icon: 'outbound' },
        { label: t('nav.ivr'), href: '/pbx/ivr', icon: 'ivr' },
        { label: t('nav.call_queues'), href: '/pbx/queues', icon: 'queue' },
        { label: t('nav.ring_groups'), href: '/pbx/ring-groups', icon: 'contactCenter' },
        { label: t('nav.voicemail'), href: '/pbx/voicemail', icon: 'recordings' },
        { label: t('nav.sip_profiles'), href: '/pbx/sip-profiles', icon: 'settings' },
        { label: t('nav.dialplan_rules'), href: '/pbx/dialplan-rules', icon: 'routing' },
        { label: t('pbx_flow.title'), href: '/pbx/flows', icon: 'routing' },
        { label: t('conference.title'), href: '/pbx/conference', icon: 'telephony' },
        { label: t('announcements.title'), href: '/pbx/announcements', icon: 'telephony' },
        { label: t('fax.title'), href: '/pbx/fax', icon: 'messages' },
        { label: t('nav.number_translations'), href: '/pbx/number-translations', icon: 'redirect' },
        { label: t('nav.device_provisions'), href: '/pbx/device-provisions', icon: 'device' },
        { label: t('nav.blacklist'), href: '/pbx/blacklist', icon: 'firewall' },
        { label: t('nav.business_hours'), href: '/pbx/business-hours', icon: 'clock' },
        { label: t('nav.moh'), href: '/pbx/moh', icon: 'recordings' },
        { label: t('nav.feature_codes'), href: '/pbx/feature-codes', icon: 'keyboard' },
        { label: t('nav.agents'), href: '/pbx/agents', icon: 'agents' },
      ],
    },
    {
      label: t('nav.call_center'),
      href: '#callcenter',
      icon: 'contactCenter',
      children: [
        { label: t('nav.live_calls'), href: '/call-center/live', icon: 'telephony' },
        ...(browserRegistration ? [{ label: t('rtc.title'), href: '/rtc/browser', icon: 'telephony' as const }] : []),
        { label: t('nav.call_records'), href: '/call-center/records', icon: 'audit' },
        { label: t('nav.recordings'), href: '/call-center/recordings', icon: 'recordings' },
        { label: t('nav.agents'), href: '/pbx/agents', icon: 'agents', roles: ['superadmin', 'admin'] },
      ],
    },
    {
      label: t('nav.sms'),
      href: '/sms',
      icon: 'messages',
      badge: unread.sms,
    },
    {
      label: t('nav.email'),
      href: '/email',
      icon: 'email',
      roles: ['superadmin', 'admin'],
    },
    {
      label: t('nav.crm'),
      href: '#crm',
      icon: 'crm',
      children: [
        { label: t('nav.contacts'), href: '/crm/contacts', icon: 'crm' },
        { label: t('nav.tickets'), href: '/crm/tickets', icon: 'checklist', badge: unread.tickets },
      ],
    },
    {
      label: t('nav.billing'),
      href: '#billing',
      icon: 'billing',
      roles: ['superadmin', 'admin'],
      children: [
        { label: t('nav.accounts'), href: '/billing/accounts', icon: 'payment' },
        { label: t('nav.rate_tables'), href: '/billing/rates', icon: 'reports' },
        { label: t('nav.invoices'), href: '/billing/invoices', icon: 'invoice' },
        { label: t('nav.reports'), href: '/billing/reports', icon: 'reports' },
      ],
    },
    {
      label: t('nav.voice_ai'),
      href: '/voice-ai',
      icon: 'voiceAi',
      roles: ['superadmin', 'admin'],
    },
    {
      label: t('nav.reports'),
      href: '/reports',
      icon: 'reports',
    },
    {
      label: t('nav.settings'),
      href: '#settings',
      icon: 'settings',
      roles: ['superadmin', 'admin'],
      children: [
        { label: t('nav.organization'), href: '/settings/organization', icon: 'crm' },
        { label: t('nav.users'), href: '/settings/users', icon: 'users' },
        ...(managePlatformAdministrators ? [{
          label: i18n.language === 'ar' ? 'المسؤولون الرئيسيون' : 'Super Administrators',
          href: '/settings/super-administrators', icon: 'security' as const,
        }] : []),
        { label: t('nav.security'), href: '/settings/security', icon: 'security' },
        { label: t('nav.server'), href: '/settings/server', icon: 'server' },
        { label: t('nav.mfa_setup'), href: '/settings/mfa/enroll', icon: 'mfa' },
        { label: t('nav.mobile_pairing'), href: '/settings/devices/pair', icon: 'device' },
        { label: t('nav.integrations'), href: '/settings/integrations', icon: 'integration' },
        { label: t('nav.backup'), href: '/settings/backup', icon: 'backup' },
        ...(systemOwner ? [
          { label: i18n.language === 'ar' ? 'التشخيص والتحديثات' : 'Diagnostics and updates', href: '/settings/operations', icon: 'terminal' as const },
        ] : []),
      ],
    },
    {
      label: t('nav.info'),
      href: '#info',
      icon: 'info',
      children: [
        { label: t('nav.about_system'), href: '/info/about', icon: 'info' },
        { label: t('nav.help_faq'), href: '/info/help', icon: 'help' },
        { label: t('nav.about_developer'), href: '/info/developer', icon: 'developer' },
        { label: t('nav.contact_developer'), href: '/info/contact-developer', icon: 'email' },
      ],
    },
  ];
};

// ── Sidebar NavItem Component ─────────────────────────────────────────────

const NavItemComp: React.FC<{ item: NavItem; depth?: number; showMatches?: boolean }> = ({ item, depth = 0, showMatches = false }) => {
  const { url } = usePage();
  const [expanded, setExpanded] = useState(() =>
    item.children?.some(c => url.startsWith(c.href)) ?? false
  );

  const path = url.split('?')[0];
  const isActive = !item.children && (path === item.href || path.startsWith(`${item.href}/`));
  const hasChildren = (item.children?.length ?? 0) > 0;
  const icon = item.icon;

  if (hasChildren) {
    return (
      <div>
        <button
          type="button"
          aria-expanded={expanded || showMatches}
          onClick={() => setExpanded(!expanded)}
          disabled={showMatches}
          className={`nx-nav-item w-full text-start ${expanded ? 'text-nx-primary' : ''}`}
          style={{ paddingInlineStart: depth > 0 ? '2.5rem' : undefined }}
        >
          <ProductIcon name={icon} size={20} />
          <span className="flex-1">{item.label}</span>
          <ChevronDown
            className={`w-3.5 h-3.5 transition-transform ${expanded ? 'rotate-180' : ''}`}
          />
        </button>
        {(expanded || showMatches) && (
          <div className="mt-0.5">
            {item.children!.map(child => (
              <NavItemComp key={child.href} item={child} depth={depth + 1} showMatches={showMatches} />
            ))}
          </div>
        )}
      </div>
    );
  }

  return (
    <Link
      href={item.href}
      aria-current={isActive ? 'page' : undefined}
      className={`nx-nav-item ${isActive ? 'active' : ''}`}
      style={{ paddingInlineStart: depth > 0 ? '2.5rem' : undefined }}
    >
      <ProductIcon name={icon} size={20} />
      <span className="flex-1">{item.label}</span>
      {item.badge && item.badge > 0 ? (
        <span className="nx-badge nx-badge-red text-xs px-1.5 py-0 min-w-[18px] text-center">
          {item.badge > 99 ? '99+' : item.badge}
        </span>
      ) : null}
    </Link>
  );
};


// ── PBX Status Chip ───────────────────────────────────────────────────────

const PbxStatusChip: React.FC<{ status: NonNullable<PageProps['pbxStatus']> }> = ({ status }) => {
  const { t } = useTranslation();
  if (!status.connected) {
    return (
      <div className="flex items-center gap-1.5 text-xs px-2 py-1 rounded-full bg-red-500/10 text-[color:var(--nx-danger-text)]">
        <span className="nx-dot nx-dot-red" />
        {t('status.pbx_down')}
      </div>
    );
  }
  return (
    <div className="flex items-center gap-3 text-xs">
      <div className="flex items-center gap-1.5 px-2 py-1 rounded-full bg-green-500/10 text-[color:var(--nx-success-text)]">
        <span className="nx-dot nx-dot-green" />
        {t('status.pbx_up')}
      </div>
      {(status.active_calls ?? 0) > 0 && (
        <span className="nx-badge nx-badge-blue">
          <ProductIcon name="telephony" size={14} className="me-1" />
          {status.active_calls}
        </span>
      )}
    </div>
  );
};

// ── Main Layout ───────────────────────────────────────────────────────────

interface AppLayoutProps {
  children: React.ReactNode;
  title?: string;
}

const AppLayout: React.FC<AppLayoutProps> = ({ children, title }) => {
  const { t, i18n } = useTranslation();
  const page = usePage();
  const rawProps = page.props as unknown as PageProps;
  const currentPath = page.url.split('?')[0];
  const { auth, flash } = rawProps;
  const pbxStatus = rawProps.pbxStatus ?? rawProps.pbx;
  const unread = rawProps.unread ?? { sms: 0, email: 0, tickets: 0 };
  const navItems = useNavItems(unread, rawProps.browserRegistration === true, auth.managePlatformAdministrators === true, auth.systemOwner === true);
  const roles = auth.roles ?? [];
  const managedPbxPages = ['/pbx/trunks', '/pbx/inbound-routes', '/pbx/dids'];
  if (rawProps.managedOutbound) managedPbxPages.push('/pbx/outbound-routes');
  const canSee = (item: NavItem) => {
    if (item.roles && !item.roles.some(role => roles.includes(role))) return false;
    if (auth.tenantAssigned === false) {
      const path = item.href;
      if (path === '/pbx/flows' || (managedPbxPages.includes(path) && rawProps.managedGateways)) return auth.tenantContext === true;
      if (path === '/pbx/feature-codes') return true;
      if (path.startsWith('/pbx/') || path.startsWith('/crm/') || path.startsWith('/call-center/') ||
          ['/billing/accounts', '/billing/invoices', '/reports', '/sms', '/voice-ai'].includes(path)) return false;
    }
    return true;
  };
  const permittedNavItems = navItems.filter(canSee).map(item => ({
    ...item,
    children: item.children?.filter(canSee),
  }));
  const visibleNavItems = rawProps.fusionPbx
    ? permittedNavItems.filter(item => (item.href !== '/admin/call-freeze' || rawProps.managedOutbound) && (item.href !== '#pbx' || rawProps.managedGateways)).map(item => ({
        ...item,
        children: item.children?.filter(child => item.href === '#pbx' ? managedPbxPages.includes(child.href) : !['/call-center/live', '/pbx/agents'].includes(child.href)),
      }))
    : permittedNavItems;
  const destinations = visibleNavItems
    .flatMap(item => item.children ?? [item])
    .filter(item => item.href.startsWith('/') && (currentPath === item.href || currentPath.startsWith(item.href + '/')));
  const section = destinations.reduce<NavItem | undefined>(
    (best, item) => !best || item.href.length > best.href.length ? item : best, undefined,
  );
  const currentIcon = section?.icon ?? (currentPath === '/dashboard' ? 'dashboard' : currentPath === '/profile' ? 'user' : undefined);
  const [query, setQuery] = useState('');
  const navigationToggle = useRef<HTMLButtonElement>(null);
  const searchTerm = query.trim().toLocaleLowerCase();
  const matches = (label: string) => label.toLocaleLowerCase().includes(searchTerm);
  const filteredNavItems = visibleNavItems.flatMap(item => {
    if (item.children?.length === 0) return [];
    if (!searchTerm || matches(item.label)) return [item];
    const children = item.children?.filter(child => matches(child.label));
    return children?.length ? [{ ...item, children }] : [];
  });
  const [sidebarOpen, setSidebarOpen] = useState(() =>
    typeof window !== 'undefined' ? window.innerWidth >= 768 : true
  );
  const [userMenuOpen, setUserMenuOpen] = useState(false);
  const [theme, toggleTheme] = useTheme();
  const [savingLocale, setSavingLocale] = useState(false);
  const [localeError, setLocaleError] = useState(false);
  const saveLocale = async (value: string) => {
    setSavingLocale(true);
    setLocaleError(false);
    try {
      const { data } = await axios.patch<{ locale: 'ar' | 'en' }>('/settings/preferences/locale', { locale: value });
      await i18n.changeLanguage(data.locale);
      router.replaceProp('locale', data.locale);
    } catch {
      setLocaleError(true);
    } finally {
      setSavingLocale(false);
    }
  };

  // Set document direction from locale
  useEffect(() => {
    const rtlLocales = ['ar', 'fa', 'ur', 'he'];
    document.documentElement.dir = rtlLocales.includes(i18n.language) ? 'rtl' : 'ltr';
    document.documentElement.lang = i18n.language;
  }, [i18n.language]);

  const languages = [
    { code: 'ar', label: 'العربية' },
    { code: 'en', label: 'English' },
  ];

  return (
    <div className="min-h-screen bg-nx-base nx-design-background">
      {title && <Head title={title} />}
      <a href="#app-main" className="sr-only focus:not-sr-only focus:fixed focus:start-2 focus:top-2 focus:z-[100] nx-btn-primary">
        {t('common.skip_to_content')}
      </a>
      {/* ── Header ──────────────────────────────────────────────── */}
      <header className="nx-app-header flex items-center px-2 gap-1.5 sm:px-4 sm:gap-3">
        {/* Logo + Toggle */}
        <div className="flex shrink-0 items-center gap-1.5 sm:gap-3 lg:w-56">
          <button
            ref={navigationToggle}
            onClick={() => setSidebarOpen(!sidebarOpen)}
            className="nx-btn-ghost !p-1.5 sm:-ms-1.5"
            aria-label={t('common.navigation')}
            aria-controls="app-navigation"
            aria-expanded={sidebarOpen}
          >
            {sidebarOpen ? <X className="w-4 h-4" /> : <Menu className="w-4 h-4" />}
          </button>
          <Link href="/dashboard" className="flex items-center gap-1.5 sm:gap-2.5">
            <img
              src="/images/design/nexvary-corporate-seal.webp"
              alt="NEXVARY Inc."
              className="w-8 h-8 rounded-full object-cover shrink-0"
              style={{ boxShadow: '0 0 10px rgba(200,165,80,0.4)' }}
            />
            <span className="hidden min-[360px]:inline whitespace-nowrap font-semibold text-xs tracking-wide sm:text-sm" style={{ color: 'var(--nx-silver)' }}>
              NEXVARY <span style={{ color: 'var(--nx-success-text)' }}>CX</span>
            </span>
          </Link>
        </div>

        {/* PBX Status */}
        <div className="hidden md:flex">
          {!rawProps.fusionPbx && typeof pbxStatus?.connected === 'boolean' && <PbxStatusChip status={pbxStatus} />}
        </div>

        {title && currentIcon && (
          <div className="hidden min-w-0 items-center gap-2 text-sm text-nx-secondary lg:flex">
            <ProductIcon name={currentIcon} size={20} />
            <span className="truncate">{title}</span>
          </div>
        )}

        {/* Spacer */}
        <div className="flex-1" />

        <HeaderClock locale={i18n.resolvedLanguage === 'ar' ? 'ar' : 'en'} />

        {/* Day / Night theme toggle */}
        <button
          onClick={toggleTheme}
          className="nx-btn-ghost !p-1.5 sm:!p-2"
          aria-label={theme === 'night' ? t('common.switch_to_day') : t('common.switch_to_night')}
          title={theme === 'night' ? t('common.switch_to_day') : t('common.switch_to_night')}
        >
          {theme === 'night' ? <Sun className="w-4 h-4" /> : <Moon className="w-4 h-4" />}
        </button>

        {/* Language */}
        <div className="relative">
          <select
            className="nx-btn-ghost gap-1.5 !px-1.5 sm:!px-3 text-xs bg-transparent border-0 cursor-pointer"
            value={i18n.language}
            disabled={savingLocale}
            onChange={e => void saveLocale(e.target.value)}
            aria-label={t('common.language')}
          >
            {languages.map(lang => (
              <option key={lang.code} value={lang.code}>{lang.label}</option>
            ))}
          </select>
          {localeError && <span role="alert" className="absolute end-0 top-full z-50 min-w-36 rounded-lg border border-nx-border bg-nx-card p-2 text-xs text-nx-primary">{t('common.language_save_error')}</span>}
        </div>

        {/* User Menu */}
        <div className="relative">
          <button
            onClick={() => setUserMenuOpen(!userMenuOpen)}
            aria-label={t('common.account_menu')}
            aria-expanded={userMenuOpen}
            className="flex items-center gap-2 px-1 sm:px-2 py-1.5 rounded-lg transition-colors hover:bg-nx-card"
          >
            <div
              className="w-7 h-7 rounded-full flex items-center justify-center text-xs font-semibold"
              style={{ background: 'var(--nx-crimson-muted)', color: 'var(--nx-crimson-light)' }}
            >
              <ProductIcon name="user" size={20} />
            </div>
            <div className="hidden md:block text-start">
              <div className="text-xs font-medium text-nx-primary leading-tight">{auth.user.name}</div>
              <div className="text-xs text-nx-muted capitalize">{auth.roles?.[0] ?? auth.user.role ?? ''}</div>
            </div>
            <ChevronDown className="w-3.5 h-3.5 text-nx-muted hidden md:block" />
          </button>

          {userMenuOpen && (
            <div
              className="absolute end-0 top-full mt-1 w-48 py-1 rounded-lg border border-nx shadow-xl z-50"
              style={{ background: 'var(--nx-bg-modal)' }}
            >
              <Link
                href="/profile"
                className="flex items-center gap-2.5 px-3 py-2 text-sm hover:bg-nx-card text-nx-secondary hover:text-nx-primary"
              >
                <ProductIcon name="user" size={16} /> {t('nav.profile')}
              </Link>
              <Link
                href="/logout"
                method="post"
                as="button"
                className="w-full flex items-center gap-2.5 px-3 py-2 text-sm text-[color:var(--nx-danger-text)] hover:bg-nx-card"
              >
                <LogOut className="w-4 h-4" /> {t('auth.logout')}
              </Link>
            </div>
          )}
        </div>
      </header>

      {/* ── Sidebar ─────────────────────────────────────────────── */}
      <aside
        id="app-navigation"
        onKeyDown={event => {
          if (event.key !== 'Escape' || window.matchMedia('(min-width: 768px)').matches) return;
          event.preventDefault();
          setSidebarOpen(false);
          navigationToggle.current?.focus();
        }}
        className={`nx-sidebar overflow-y-auto transition-transform ${sidebarOpen ? '' : 'invisible -translate-x-full rtl:translate-x-full'}`}
      >
        <nav aria-label={t('common.navigation')} className="py-3">
          <div className="relative mx-3 mb-3">
            <Search aria-hidden="true" className="pointer-events-none absolute start-3 top-3.5 size-4 text-nx-muted" />
            <input
              type="search"
              className="nx-input ps-9"
              aria-label={t('common.search_navigation')}
              placeholder={t('common.search_navigation')}
              value={query}
              onChange={event => setQuery(event.target.value)}
            />
          </div>
          {filteredNavItems.map(item => (
            <NavItemComp key={item.href} item={item} showMatches={Boolean(searchTerm)} />
          ))}
          {filteredNavItems.length === 0 && (
            <p role="status" className="px-4 text-sm text-nx-muted">{t('common.no_navigation_results')}</p>
          )}
        </nav>

        {/* Version + Logout */}
        <div className="px-4 pb-4 mt-4 border-t border-nx pt-4">
          <div className="text-xs text-nx-muted mb-3 flex items-center gap-2">
            <img src="/images/design/nexvary-corporate-seal.webp" alt="" aria-hidden="true" className="w-5 h-5 rounded-full object-cover opacity-60" />
            NEXVARY CX Cloud v1.0
          </div>
          <Link
            href="/logout"
            method="post"
            as="button"
            data-action="logout"
            className="nx-nav-item text-[color:var(--nx-danger-text)] w-full text-start"
          >
            <LogOut className="w-4 h-4 shrink-0" />
            <span className="flex-1">{t('auth.logout')}</span>
          </Link>
        </div>
      </aside>

      {/* ── Main Content ─────────────────────────────────────────── */}
      <main id="app-main" tabIndex={-1} className={`${sidebarOpen ? 'md:ms-60' : ''} pt-14 min-h-screen`}>
        {section && currentPath !== '/dashboard' && (
          <nav aria-label={t('common.breadcrumbs')} className="px-4 pt-3 text-sm text-nx-secondary sm:px-6">
            <ol className="flex flex-wrap items-center gap-x-2 gap-y-1">
              <li><Link className="hover:underline" href="/dashboard">{t('nav.dashboard')}</Link></li>
              <li aria-hidden="true">/</li>
              {currentPath === section.href ? (
                <li className="flex items-center gap-1.5" aria-current="page"><ProductIcon name={section.icon} size={16} />{section.label}</li>
              ) : (
                <>
                  <li><Link className="flex items-center gap-1.5 hover:underline" href={section.href}><ProductIcon name={section.icon} size={16} />{section.label}</Link></li>
                  {title && <><li aria-hidden="true">/</li><li aria-current="page">{title}</li></>}
                </>
              )}
            </ol>
          </nav>
        )}
        {auth.testLoginMfaPaused && <p role="status" className="mx-4 mt-3 rounded border border-amber-500 p-2 text-sm text-nx-secondary">
          {i18n.language === 'ar' ? 'بيئة اختبار — طلب المصادقة الثنائية عند الدخول معلّق مؤقتًا' : 'Test environment — login MFA is temporarily paused'}
        </p>}
        {auth.engineeringMfaUntil && <p role="status" className="mx-4 mt-3 rounded border border-nx p-2 text-sm text-nx-secondary">
          {i18n.language === 'ar' ? 'جلسة اختبار محلية مؤقتة حتى' : 'Temporary local engineering session until'}{' '}
          <bdi>{new Date(auth.engineeringMfaUntil * 1000).toLocaleTimeString(i18n.language)}</bdi>
        </p>}
        {/* Flash Messages */}
        {flash?.success && (
          <div role="status" className="mx-6 mt-4 p-3 rounded-lg bg-green-500/10 border border-green-500/30 text-green-400 text-sm flex items-center gap-2">
            <span className="nx-dot nx-dot-green" />
            {t(flash.success, { defaultValue: flash.success })}
          </div>
        )}
        {flash?.error && (
          <div role="alert" className="mx-6 mt-4 p-3 rounded-lg bg-red-500/10 border border-red-500/30 text-red-400 text-sm flex items-center gap-2">
            <span className="nx-dot nx-dot-red" />
            {flash.error}
          </div>
        )}

        {children}
      </main>
    </div>
  );
};

export default AppLayout;
