import agents from './assets/agents.svg';
import billing from './assets/billing.svg';
import contactCenter from './assets/contact-center.svg';
import crm from './assets/crm.svg';
import dashboard from './assets/dashboard.svg';
import email from './assets/email.svg';
import gateway from './assets/gateway.svg';
import messages from './assets/messages.svg';
import recordings from './assets/recordings.svg';
import reports from './assets/reports.svg';
import routing from './assets/routing.svg';
import security from './assets/security.svg';
import settings from './assets/settings.svg';
import telephony from './assets/telephony.svg';
import video from './assets/video.svg';
import voiceAi from './assets/voice-ai.svg';

export const iconSource = {
    library: 'Microsoft Fluent UI System Icons — Color',
    version: '1.1.347',
    license: 'MIT',
    themes: ['day', 'night'],
    sizes: [16, 20, 24],
} as const;

export const productIcons = {
    agents: { asset: agents, category: 'contact-center', labelKey: 'nav.agents' },
    billing: { asset: billing, category: 'billing', labelKey: 'nav.billing' },
    contactCenter: { asset: contactCenter, category: 'contact-center', labelKey: 'nav.call_center' },
    crm: { asset: crm, category: 'crm', labelKey: 'nav.crm' },
    dashboard: { asset: dashboard, category: 'navigation', labelKey: 'nav.dashboard' },
    email: { asset: email, category: 'messaging', labelKey: 'nav.email' },
    gateway: { asset: gateway, category: 'telephony', labelKey: 'nav.trunks' },
    messages: { asset: messages, category: 'messaging', labelKey: 'nav.sms' },
    recordings: { asset: recordings, category: 'contact-center', labelKey: 'nav.recordings' },
    reports: { asset: reports, category: 'analytics', labelKey: 'nav.reports' },
    routing: { asset: routing, category: 'telephony', labelKey: 'nav.dialplan_rules' },
    security: { asset: security, category: 'administration', labelKey: 'nav.security' },
    settings: { asset: settings, category: 'administration', labelKey: 'nav.settings' },
    telephony: { asset: telephony, category: 'telephony', labelKey: 'nav.pbx' },
    video: { asset: video, category: 'telephony', labelKey: 'nav.call_center' },
    voiceAi: { asset: voiceAi, category: 'analytics', labelKey: 'nav.voice_ai' },
} as const;

export type ProductIconName = keyof typeof productIcons;

export function ProductIcon({ name, size = 24, label }: {
    name: ProductIconName;
    size?: (typeof iconSource.sizes)[number];
    label?: string;
}) {
    return <img
        src={productIcons[name].asset}
        alt={label ?? ''}
        width={size}
        height={size}
        className="shrink-0"
        draggable={false}
        data-product-icon={name}
    />;
}
