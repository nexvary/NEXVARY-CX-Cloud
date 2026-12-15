import { useEffect, useState } from 'react';
import axios from 'axios';
import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronRight, ArrowRight, ArrowLeft } from 'lucide-react';
import { Plus } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';
import { ProductIcon, type ProductIconName } from '@/components/icons/ProductIcon';

interface Trunk { id: string; name: string; host: string; enabled: boolean }
interface Services { freeswitch: boolean; database: boolean; redis: boolean }

interface Props {
    updateStatus?: {installed?:string;channel:string};
    fusionPbx?: boolean;
    organization_selected: boolean;
    stats: {
        extensions: number | null; trunks: number | null; calls_today: number | null; open_tickets: number | null;
        active_calls: number | null; available_trunks: number | null; unread_sms: number | null; today_call_minutes: number | null;
    };
    pbx_health: { connected: boolean; version?: string };
    trunks: Trunk[] | null;
    services: Services;
}

// ── Module card definitions ───────────────────────────────────────────────────

const useModules = () => {
    const { t } = useTranslation();
    return [
        {
            key: 'call_center',
            title: t('nav.call_center'),
            desc: t('dashboard.hub_call_center_desc'),
            icon: 'contactCenter',
            href: '/call-center/live',
            color: 'var(--nx-blue)',
            glow: 'var(--nx-glow-blue-e)',
            muted: 'var(--nx-blue-muted)',
        },
        {
            key: 'pbx',
            title: t('nav.pbx'),
            desc: t('dashboard.hub_telephony_desc'),
            icon: 'telephony',
            href: '/pbx/extensions',
            color: 'var(--nx-pink)',
            glow: 'var(--nx-glow-pink)',
            muted: 'var(--nx-pink-muted)',
        },
        {
            key: 'sms',
            title: t('nav.sms'),
            desc: t('dashboard.hub_messages_desc'),
            icon: 'messages',
            href: '/sms',
            color: 'var(--nx-blue)',
            glow: 'var(--nx-glow-blue-e)',
            muted: 'var(--nx-blue-muted)',
        },
        {
            key: 'crm',
            title: t('nav.crm'),
            desc: t('dashboard.hub_crm_desc'),
            icon: 'crm',
            href: '/crm/contacts',
            color: 'var(--nx-pink)',
            glow: 'var(--nx-glow-pink)',
            muted: 'var(--nx-pink-muted)',
        },
        {
            key: 'billing',
            title: t('nav.billing'),
            desc: t('dashboard.hub_billing_desc'),
            icon: 'billing',
            href: '/billing/accounts',
            color: 'var(--nx-green)',
            glow: 'var(--nx-glow-green)',
            muted: 'var(--nx-green-muted)',
        },
        {
            key: 'collaboration',
            title: t('nav.call_center') + ' — WebRTC',
            desc: t('dashboard.hub_collaboration_desc'),
            icon: 'video',
            href: '/rtc/browser',
            color: '#8b5cf6',
            glow: '0 0 20px rgba(139,92,246,0.3)',
            muted: 'rgba(139,92,246,0.12)',
        },
        {
            key: 'voice_ai',
            title: t('nav.voice_ai'),
            desc: t('dashboard.hub_voice_ai_desc'),
            icon: 'voiceAi',
            href: '/voice-ai',
            color: 'var(--nx-pink)',
            glow: 'var(--nx-glow-pink)',
            muted: 'var(--nx-pink-muted)',
        },
        {
            key: 'settings',
            title: t('nav.settings'),
            desc: t('dashboard.hub_system_desc'),
            icon: 'settings',
            href: '/settings/server',
            color: 'var(--nx-blue)',
            glow: 'var(--nx-glow-blue-e)',
            muted: 'var(--nx-blue-muted)',
        },
    ] as const;
};

// ── Dot status indicator ──────────────────────────────────────────────────────

const StatusDot: React.FC<{ ok: boolean }> = ({ ok }) => (
    <span
        className="inline-block w-2.5 h-2.5 rounded-full shrink-0"
        style={{
            background: ok ? 'var(--nx-green)' : 'var(--nx-error)',
            boxShadow: ok ? 'var(--nx-glow-green)' : 'var(--nx-glow-crimson)',
        }}
    />
);

// ── SIP Gateways Panel ────────────────────────────────────────────────────────

const SipPanel: React.FC<{ trunks: Trunk[] | null; services: Services }> = ({ trunks, services }) => {
    const { t, i18n } = useTranslation();
    const isRtl = i18n.dir() === 'rtl';
    const NavArrow = isRtl ? ArrowLeft : ArrowRight;

    return (
        <aside className="flex min-w-0 flex-col gap-3">
            {/* SIP Gateways */}
            <div className="nx-card overflow-hidden">
                <div
                    className="flex items-center justify-between px-4 py-3 border-b"
                    style={{ borderColor: 'var(--nx-border)', background: 'var(--nx-bg-elevated)' }}
                >
                    <span className="text-sm font-semibold" style={{ color: 'var(--nx-silver)' }}>
                        {t('dashboard.sip_gateways')}
                    </span>
                    <Link
                        href="/pbx/trunks"
                        className="flex items-center gap-1 text-xs rounded-md px-2 py-1 transition-colors hover:bg-nx-card"
                        style={{ color: 'var(--nx-blue)', border: '1px solid var(--nx-blue-muted)' }}
                    >
                        <Plus className="w-3 h-3" />
                        {t('dashboard.add_gateway')}
                    </Link>
                </div>

                {trunks === null ? (
                    <p className="px-4 py-6 text-center text-xs" style={{ color: 'var(--nx-text-muted)' }}>
                        {t('dashboard.service_unavailable')}
                    </p>
                ) : trunks.length === 0 ? (
                    <div className="px-4 py-6 text-center text-xs" style={{ color: 'var(--nx-text-muted)' }}>
                        {t('dashboard.not_configured')}
                    </div>
                ) : (
                    <ul className="divide-y" style={{ borderColor: 'var(--nx-border)' }}>
                        {trunks.map(trunk => (
                            <li key={trunk.id} className="flex items-center gap-3 px-4 py-2.5">
                                <StatusDot ok={trunk.enabled} />
                                <div className="flex-1 min-w-0">
                                    <p className="text-xs font-medium truncate" style={{ color: 'var(--nx-text-primary)' }}>
                                        {trunk.name}
                                    </p>
                                    <p className="text-xs truncate" style={{ color: 'var(--nx-text-muted)' }}>
                                        {trunk.host || t('dashboard.not_configured')}
                                    </p>
                                </div>
                                <span
                                    className="text-xs rounded px-1.5 py-0.5"
                                    style={{
                                        background: trunk.enabled ? 'var(--nx-green-muted)' : 'rgba(100,100,120,0.2)',
                                        color: trunk.enabled ? 'var(--nx-green)' : 'var(--nx-text-muted)',
                                    }}
                                >
                                    {trunk.enabled ? t('management.enabled') : t('management.disabled')}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}

                {/* Quick nav */}
                <div className="border-t" style={{ borderColor: 'var(--nx-border)' }}>
                    {[
                        { label: t('dashboard.inbound_numbers'), href: '/pbx/dids', icon: 'inbound' as const },
                        { label: t('dashboard.outbound_routes_link'), href: '/pbx/outbound-routes', icon: 'outbound' as const },
                    ].map(item => (
                        <Link
                            key={item.href}
                            href={item.href}
                            className="flex items-center justify-between px-4 py-2 text-xs transition-colors hover:bg-nx-card"
                            style={{ color: 'var(--nx-text-secondary)', borderBottom: '1px solid var(--nx-border)' }}
                        >
                            <span className="flex items-center gap-1.5"><ProductIcon name={item.icon} size={16} />{item.label}</span>
                            <NavArrow className="w-3 h-3" />
                        </Link>
                    ))}
                </div>
            </div>

            {/* Service Monitoring */}
            <div className="nx-card overflow-hidden">
                <div
                    className="px-4 py-3 border-b"
                    style={{ borderColor: 'var(--nx-border)', background: 'var(--nx-bg-elevated)' }}
                >
                    <span className="text-sm font-semibold" style={{ color: 'var(--nx-silver)' }}>
                        {t('dashboard.service_monitoring')}
                    </span>
                </div>
                <div className="p-4 flex flex-col gap-3">
                    {([
                        { icon: 'telephony', label: 'FreeSWITCH', ok: services.freeswitch },
                        { icon: 'database', label: 'PostgreSQL', ok: services.database },
                        { icon: 'memory', label: 'Redis', ok: services.redis },
                    ] satisfies { icon: ProductIconName; label: string; ok: boolean }[]).map(({ icon, label, ok }) => (
                        <div key={label} className="flex items-center gap-3">
                            <div
                                className="w-8 h-8 rounded-lg flex items-center justify-center shrink-0"
                                style={{ background: ok ? 'var(--nx-green-muted)' : 'rgba(224,32,32,0.1)' }}
                            >
                                <ProductIcon name={icon} size={18} />
                            </div>
                            <span className="flex-1 text-sm" style={{ color: 'var(--nx-text-primary)' }}>{label}</span>
                            <span className="text-xs" style={{ color: 'var(--nx-text-secondary)' }}>
                                {t(ok ? 'dashboard.service_available' : 'dashboard.service_unavailable')}
                            </span>
                            <StatusDot ok={ok} />
                        </div>
                    ))}
                </div>
            </div>
        </aside>
    );
};

// ── Module Card ───────────────────────────────────────────────────────────────

const ModuleCard: React.FC<{
    title: string; desc: string; icon: ProductIconName;
    href: string; color: string; glow?: string; muted: string;
}> = ({ title, desc, icon, href, color, muted }) => (
    <Link
        href={href}
        className="nx-card group relative overflow-hidden flex items-center gap-4 p-4 transition-all hover:scale-[1.02]"
        style={{ minHeight: '90px' }}
    >
        {/* Left colored accent bar */}
        <span
            className="absolute start-0 top-0 bottom-0 w-1 rounded-s-2xl"
            style={{ background: color }}
            aria-hidden="true"
        />
        {/* Hover glow overlay */}
        <span
            className="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none"
            style={{ background: `radial-gradient(circle at 20% 50%, ${muted}, transparent 70%)` }}
            aria-hidden="true"
        />

        {/* Icon */}
        <div
            className="relative z-10 shrink-0 w-11 h-11 rounded-xl flex items-center justify-center transition-all group-hover:scale-110"
            style={{ background: muted, boxShadow: `inset 0 1px 0 rgba(255,255,255,0.08)` }}
        >
            <ProductIcon name={icon} />
        </div>

        {/* Text */}
        <div className="relative z-10 flex-1 min-w-0">
            <h2
                className="text-sm font-semibold leading-tight wrap-break-word transition-colors"
                style={{ color: 'var(--nx-text-primary)' }}
            >
                {title}
            </h2>
            <p className="text-xs mt-0.5 wrap-break-word" style={{ color: 'var(--nx-text-muted)' }}>{desc}</p>
        </div>

        {/* Arrow */}
        <ChevronRight
            className="relative z-10 w-4 h-4 shrink-0 opacity-0 group-hover:opacity-100 transition-opacity rtl:rotate-180"
            style={{ color }}
        />
    </Link>
);

// ── Main Dashboard ────────────────────────────────────────────────────────────

export default function Dashboard({ updateStatus, fusionPbx, organization_selected, stats, pbx_health, trunks = [], services }: Props) {
    const { t, i18n } = useTranslation();
    const ar=i18n.language==='ar';
    const [available,setAvailable]=useState('');
    const [operation,setOperation]=useState('');
    useEffect(()=>{
        if(!updateStatus?.channel) return;
        const controller=new AbortController();
        const signal=controller.signal;
        void axios.get('/settings/operations/releases',{params:{channel:updateStatus.channel},signal})
          .then(({data})=>{ if(typeof data.available==='string') setAvailable(data.available); }).catch(()=>undefined);
        void axios.get('/settings/operations/managed',{signal}).then(({data})=>{
            const op=data.operation;
            if(op?.action==='update' && typeof op.state==='string') setOperation(op.state);
        }).catch(()=>undefined);
        return ()=>controller.abort();
    },[updateStatus?.channel]);
    const { auth, browserRegistration } = usePage<{
        auth: { systemOwner?:boolean; roles?: string[]; tenantAssigned?: boolean }; browserRegistration?: boolean;
    }>().props;
    const platform = auth.tenantAssigned === false && (auth.roles ?? []).includes('superadmin');
    const admin = (auth.roles ?? []).some(role => role === 'admin' || role === 'superadmin');
    const canManagePbx = !fusionPbx && organization_selected && admin && auth.tenantAssigned !== false;
    const platformDestinations: Record<string, string> = {
        pbx: '/admin/extensions', sms: '/admin/sms', crm: '/admin/contacts',
        billing: '/admin/billing', voice_ai: '/admin/voice', settings: '/settings/server',
    };
    const modules = useModules().flatMap(module => {
        if (platform) {
            const href = platformDestinations[module.key];
            return href && !(fusionPbx && module.key === 'pbx') ? [{ ...module, href }] : [];
        }
        if (module.key === 'collaboration' && !browserRegistration) return [];
        if (!admin && ['pbx', 'billing', 'voice_ai', 'settings'].includes(module.key)) return [];
        if (fusionPbx && ['pbx', 'call_center', 'collaboration'].includes(module.key)) return [];
        return [module];
    });

    return (
        <AppLayout title={t('dashboard.title')}>
            {/* Platform title */}
            <div className="mx-4 mt-4 mb-5 sm:mx-6 sm:mt-6">
                <h1 className="flex items-center gap-2 text-xl font-bold" style={{ color: 'var(--nx-silver)' }}>
                  <ProductIcon name="dashboard" size={24} />
                    {t('dashboard.platform_title')}
                </h1>
                <div className="flex flex-wrap gap-4 mt-2 text-xs" style={{ color: 'var(--nx-text-muted)' }}>
                    {!fusionPbx && <>
                        <span>
                            <span style={{ color: pbx_health.connected ? 'var(--nx-green)' : 'var(--nx-error)' }}>●</span>
                            {' '}FreeSWITCH{pbx_health.version ? ` ${pbx_health.version}` : ''}
                            {' · '}{t(pbx_health.connected ? 'dashboard.service_available' : 'dashboard.service_unavailable')}
                        </span>
                        <span>
                            <span style={{ color: 'var(--nx-blue)' }}>●</span>
                            {' '}{t('dashboard.active_calls')} {stats.active_calls ?? t('dashboard.service_unavailable')}
                        </span>
                    </>}
                    <span>{t('dashboard.today_calls')} {stats.calls_today ?? t('dashboard.service_unavailable')}</span>
                    <span>
                        <span style={{ color: 'var(--nx-pink)' }}>●</span>
                        {' '}{t('dashboard.unread_sms')} {stats.unread_sms ?? t('dashboard.service_unavailable')}
                    </span>
                    <span>
                        <span style={{ color: 'var(--nx-warning)' }}>●</span>
                        {' '}{t('dashboard.open_tickets')} {stats.open_tickets ?? t('dashboard.service_unavailable')}
                    </span>
                </div>
            </div>

            {/* Two-column body */}
            <div className={`mx-4 mb-6 grid grid-cols-1 items-start gap-4 sm:mx-6 ${canManagePbx ? 'xl:grid-cols-[260px_minmax(0,1fr)]' : ''}`}>
                {/* LEFT: SIP + Services panel */}
                {canManagePbx && <SipPanel trunks={trunks} services={services ?? { freeswitch: pbx_health.connected, database: false, redis: false }} />}

                {/* RIGHT: Module cards grid */}
                <div className="grid gap-3 mb-4 sm:grid-cols-2" data-testid="centers">
                    {admin && !fusionPbx && (organization_selected ?
                        <Link href="/pbx/sip-center" className="nx-card p-5 flex items-center gap-4 border-s-4 border-s-sky-500">
                            <ProductIcon name="gateway" size={34}/><div><strong>SIP CENTER</strong><p className="text-sm text-nx-secondary">{ar?'إدارة SIP والبوابات والمسارات':'Gateways, routes and caller privacy'}</p></div>
                        </Link> : <Link className="nx-card p-5" href="/settings/organization">SIP CENTER · {t('management.select_tenant_prompt')}</Link>)}
                    {auth.systemOwner && <Link href="/settings/operations" className="nx-card p-5 flex gap-4 items-center border-s-4 border-s-emerald-500">
                        <ProductIcon name="terminal" size={34}/><div><strong>UPDATE CENTER</strong><p className="text-sm text-nx-secondary">{ar?'مركز التحديثات وإدارة الإصدارات':'Updates and release management'}</p>
                        {updateStatus && <p className="text-xs break-all" dir="ltr">{[updateStatus.channel,updateStatus.installed?.slice(0,7),available,operation].filter(Boolean).join(' · ')}</p>}</div>
                    </Link>}
                </div>
                <div data-testid="dashboard-modules" className="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2">
                    {modules.map(m => (
                        <ModuleCard
                            key={m.key}
                            title={m.title}
                            desc={m.desc}
                            icon={m.icon}
                            href={m.href}
                            color={m.color}
                            glow={m.glow}
                            muted={m.muted}
                        />
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
