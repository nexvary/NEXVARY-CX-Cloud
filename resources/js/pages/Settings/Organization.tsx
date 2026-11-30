import React from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Save, Building2 } from 'lucide-react';
import AppLayout from '@/layouts/AppLayout';

interface OrgProps {
  organization: {
    name?: string;
    timezone?: string;
    locale?: string;
    country?: string;
  } | null;
  canManageTenants: boolean;
  tenants: { id: string; name: string; slug: string; sipDomain: string }[];
}

function RenameTenant({ tenant, arabic }: { tenant: OrgProps['tenants'][number]; arabic: boolean }) {
  const form = useForm({ name: tenant.name });

  return <form className="grid gap-2 border-t border-nx pt-3" onSubmit={event => {
    event.preventDefault();
    form.patch(`/settings/organization/tenants/${tenant.id}`);
  }}>
    <label className="grid gap-1">
      <span>{arabic ? 'اسم المؤسسة' : 'Organization name'}</span>
      <input required className="nx-input" value={form.data.name} onChange={event => form.setData('name', event.target.value)} />
    </label>
    <div className="flex flex-wrap items-center gap-3">
      <span dir="ltr" className="text-sm text-nx-muted">{tenant.sipDomain}</span>
      <button type="submit" className="nx-btn-secondary" disabled={form.processing || form.data.name === tenant.name}>
        {arabic ? 'حفظ الاسم' : 'Save name'}
      </button>
    </div>
    {form.errors.name && <p role="alert">{form.errors.name}</p>}
  </form>;
}

const OrganizationSettings: React.FC<OrgProps> = ({ organization, canManageTenants, tenants }) => {
  const arabic = usePage().props.locale === 'ar';
  const create = useForm({ name: '', slug: '', sip_domain: '' });
  const { data, setData, post, processing } = useForm({
    name:     organization?.name     ?? '',
    country:  organization?.country  ?? '',
    locale:   organization?.locale   ?? 'en',
    timezone: organization?.timezone ?? 'UTC',
  });

  return (
    <AppLayout title="Organization Settings">
      <Head title="Organization Settings" />

      <div className="nx-page-header">
        <h1 className="nx-page-title">Organization Settings</h1>
        <p className="nx-page-subtitle">Configure your organization profile and defaults</p>
      </div>

      <div className="p-6 max-w-2xl space-y-6 nx-animate-in">
        {organization && <form onSubmit={e => { e.preventDefault(); post('/settings/organization'); }} className="space-y-6">
          <div className="nx-card p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
              <Building2 className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
              Organization Profile
            </h2>
            <div>
              <label className="nx-label">Organization Name *</label>
              <input className="nx-input" value={data.name} onChange={e => setData('name', e.target.value)} />
            </div>
            <div>
              <label className="nx-label">Country</label>
              <input
                className="nx-input"
                value={data.country}
                onChange={e => setData('country', e.target.value)}
                placeholder="US"
              />
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div>
                <label className="nx-label">Default Language</label>
                <select className="nx-select" value={data.locale} onChange={e => setData('locale', e.target.value)}>
                  <option value="en">English</option>
                  <option value="ar">العربية</option>
                  <option value="es">Español</option>
                  <option value="fr">Français</option>
                  <option value="de">Deutsch</option>
                  <option value="tr">Türkçe</option>
                  <option value="fa">فارسی</option>
                </select>
              </div>
              <div>
                <label className="nx-label">Timezone</label>
                <input className="nx-input" value={data.timezone} onChange={e => setData('timezone', e.target.value)} placeholder="UTC" />
              </div>
            </div>
          </div>

          <button type="submit" disabled={processing} className="nx-btn-primary">
            {processing ? <span className="nx-spinner" /> : <Save className="w-4 h-4" />}
            Save Settings
          </button>
        </form>}
        {canManageTenants && <section className="nx-card p-6 space-y-4">
          <h2 className="text-lg font-semibold">{arabic ? 'المؤسسات' : 'Organizations'}</h2>
          <form className="grid gap-3" onSubmit={event => {
            event.preventDefault();
            create.post('/settings/organization/tenants', { onSuccess: () => create.reset() });
          }}>
            <label className="grid gap-1">
              <span>{arabic ? 'اسم المؤسسة الجديدة' : 'New organization name'}</span>
              <input required className="nx-input" value={create.data.name} onChange={event => create.setData('name', event.target.value)} />
            </label>
            <label className="grid gap-1">
              <span>{arabic ? 'معرّف المؤسسة' : 'Organization identifier'}</span>
              <input required dir="ltr" className="nx-input" value={create.data.slug} onChange={event => create.setData('slug', event.target.value)} />
            </label>
            <label className="grid gap-1">
              <span>{arabic ? 'نطاق SIP (اختياري)' : 'SIP domain (optional)'}</span>
              <input dir="ltr" className="nx-input" value={create.data.sip_domain} onChange={event => create.setData('sip_domain', event.target.value)} />
            </label>
            {Object.entries(create.errors).map(([field, error]) => <p key={field} role="alert">{error}</p>)}
            <div><button type="submit" disabled={create.processing} className="nx-btn-primary">{arabic ? 'إنشاء مؤسسة' : 'Create organization'}</button></div>
          </form>
          {tenants.map(tenant => <RenameTenant key={tenant.id} tenant={tenant} arabic={arabic} />)}
        </section>}
      </div>
    </AppLayout>
  );
};

export default OrganizationSettings;
