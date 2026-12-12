import type { ProductIconName } from '@/components/icons/ProductIcon';

export interface Destination {
  href: string;
  label: string;
  icon: ProductIconName;
  badge?: number;
}

export const homes = [
  { id: 'dashboard', icon: 'dashboard', color: '#285bce', paths: ['/dashboard'] },
  { id: 'calls', icon: 'telephony', color: '#148357', paths: ['/call-center/live', '/rtc/browser', '/call-center/records', '/call-center/recordings', '/pbx/voicemail'] },
  { id: 'pbx', icon: 'gateway', color: '#1975bf', paths: ['/pbx/extensions', '/pbx/trunks', '/pbx/dids', '/pbx/sip-profiles', '/pbx/inbound-routes', '/pbx/outbound-routes', '/pbx/dialplan-rules', '/pbx/number-translations', '/pbx/device-provisions', '/pbx/feature-codes', '/pbx/blacklist', '/pbx/business-hours', '/pbx/moh', '/pbx/announcements'] },
  { id: 'center', icon: 'contactCenter', color: '#8648ca', paths: ['/pbx/agents', '/pbx/queues', '/pbx/ring-groups', '/pbx/ivr', '/pbx/flows'] },
  { id: 'messaging', icon: 'messages', color: '#048ca6', paths: ['/sms'] },
  { id: 'fax', icon: 'device', color: '#c66014', paths: ['/pbx/fax/outbox', '/pbx/fax'] },
  { id: 'email', icon: 'email', color: '#c94045', paths: ['/email'] },
  { id: 'crm', icon: 'crm', color: '#0d8b87', paths: ['/crm/contacts', '/crm/tickets'] },
  { id: 'meetings', icon: 'video', color: '#4a58c9', paths: ['/pbx/conference'] },
  { id: 'ai', icon: 'voiceAi', color: '#a447c9', paths: ['/voice-ai'] },
  { id: 'reports', icon: 'reports', color: '#aa7511', paths: ['/billing/reports', '/billing/accounts', '/billing/rates', '/billing/invoices'] },
  { id: 'security', icon: 'security', color: '#a22e48', paths: ['/settings/security', '/settings/mfa/enroll', '/admin/call-freeze'] },
  { id: 'server', icon: 'server', color: '#426a92', paths: ['/settings/server', '/settings/operations', '/settings/backup'] },
  { id: 'settings', icon: 'settings', color: '#667180', paths: ['/admin', '/settings/organization', '/settings/users', '/settings/super-administrators', '/settings/devices/pair', '/settings/integrations'] },
  { id: 'info', icon: 'info', color: '#31538a', paths: ['/info/about', '/info/help', '/info/developer', '/info/contact-developer'] },
] satisfies { id: string; icon: ProductIconName; color: string; paths: string[] }[];

// Never create a link from a path alone. Use the tenant- and role-filtered catalog.
export function groupTools(permitted: Destination[]) {
  const available = new Map(permitted.map(item => [item.href, item]));
  return homes.map(home => ({
    ...home,
    items: home.paths.flatMap(path => {
      const item = available.get(path);
      return item ? [item] : [];
    }),
  })).filter(home => home.items.length);
}
