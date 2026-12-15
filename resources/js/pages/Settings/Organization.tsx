import React, { useState } from 'react';
import { useTranslation } from 'react-i18next';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import { Save } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

interface OrgProps {
  organization: {
    name?: string;
    timezone?: string;
    locale?: string;
    country?: string;
  } | null;
  canManageTenants: boolean;
  canChangeLifecycle: boolean;
  tenants: { id: string; name: string; slug: string; sipDomain: string; status: string }[];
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

function TenantLifecycle({ tenant, arabic, enabled }: { tenant: OrgProps['tenants'][number]; arabic: boolean; enabled: boolean }) {
  const { t } = useTranslation();
  const [confirmSuspend, setConfirmSuspend] = useState(false);
  const form = useForm({ confirmation: '', current_password: '' });
  const status: Record<string, string> = arabic
    ? { active: 'نشطة', suspending: 'جارٍ التعليق', suspended: 'معلّقة', reactivating: 'جارٍ التفعيل', decommissioned: 'خارج الخدمة' }
    : { active: 'Active', suspending: 'Suspending', suspended: 'Suspended', reactivating: 'Reactivating', decommissioned: 'Decommissioned' };

  function change(action: 'suspend' | 'reactivate' | 'decommission') {
    form.transform(data => ({ ...data, action }));
    form.post(`/settings/organization/tenants/${tenant.id}/lifecycle`, {
      onSuccess: () => setConfirmSuspend(false),
      onFinish: () => form.reset('current_password'),
    });
  }

  return <div className="space-y-2">
    <p className="text-sm" role="status">{status[tenant.status] ?? tenant.status}</p>
    {enabled && tenant.status === 'active' && <button className="nx-btn-secondary" disabled={form.processing} onClick={() => { form.clearErrors(); setConfirmSuspend(true); }}>
      {arabic ? 'تعليق المؤسسة' : 'Suspend organization'}
    </button>}
    {enabled && tenant.status === 'suspended' && <>
      <button className="nx-btn-secondary" disabled={form.processing} onClick={() => change('reactivate')}>
        {arabic ? 'إعادة التفعيل' : 'Reactivate'}
      </button>
      <details>
        <summary>{arabic ? 'إخراج المؤسسة من الخدمة' : 'Decommission organization'}</summary>
        <form className="grid gap-2 mt-2" onSubmit={event => { event.preventDefault(); change('decommission'); }}>
          <label className="grid gap-1">
            <span>{arabic ? 'أدخل معرّف المؤسسة الظاهر أدناه للتأكيد. ستبقى بياناتها محفوظة.' : 'Confirm the organization identifier shown below. Its data will be retained.'}</span>
            <code dir="ltr">{tenant.slug}</code>
            <input className="nx-input" dir="ltr" value={form.data.confirmation} onChange={event => form.setData('confirmation', event.target.value)} required />
          </label>
          <label className="grid gap-1">
            <span>{arabic ? 'كلمة المرور الحالية' : 'Current password'}</span>
            <input className="nx-input" type="password" autoComplete="current-password" value={form.data.current_password} onChange={event => form.setData('current_password', event.target.value)} required />
          </label>
          <button type="submit" className="nx-btn-secondary" disabled={form.processing || form.data.confirmation !== tenant.slug}>
            {arabic ? 'تأكيد الإخراج من الخدمة' : 'Confirm decommissioning'}
          </button>
        </form>
      </details>
    </>}
    {confirmSuspend && <DestructiveActionDialog title={arabic ? 'تعليق المؤسسة' : 'Suspend organization'}
      body={arabic ? 'ستستمر المكالمات المتصلة.' : 'Connected calls will continue.'}
      cancelLabel={t('common.cancel')} confirmLabel={t('common.confirm')} workingLabel={t('common.loading')}
      retryLabel={t('queue_page.retry')} working={form.processing} error={Object.values(form.errors)[0]}
      onCancel={() => { form.clearErrors(); setConfirmSuspend(false); }} onConfirm={() => change('suspend')} />}
    {!confirmSuspend && Object.values(form.errors).map((error, index) => <p role="alert" key={index}>{error}</p>)}
  </div>;
}

const OrganizationSettings: React.FC<OrgProps> = ({ organization, canManageTenants, canChangeLifecycle, tenants }) => {
  const { t } = useTranslation();
  const arabic = usePage().props.locale === 'ar';
  const create = useForm({ name: '', slug: '', sip_domain: '' });
  const { data, setData, post, processing, errors, recentlySuccessful } = useForm({
    name:     organization?.name     ?? '',
    country:  organization?.country  ?? '',
    locale:   organization?.locale   ?? 'en',
    timezone: organization?.timezone ?? 'UTC',
  });

  return (
    <AppLayout title={t('v1_forms.organization_settings')}>
      <Head title={t('v1_forms.organization_settings')} />

      <div className="nx-page-header">
        <h1 className="nx-page-title">{t('v1_forms.organization_settings')}</h1>
        <p className="nx-page-subtitle">{t('v1_forms.organization_help')}</p>
      </div>

      <div className="p-4 sm:p-6 max-w-2xl space-y-6 nx-animate-in">
        {organization && <form onSubmit={e => { e.preventDefault(); post('/settings/organization'); }} className="space-y-6">
          <div className="nx-card p-4 sm:p-6 space-y-4">
            <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2">
              <Building2 className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
              {t('v1_forms.organization_profile')}
            </h2>
            <div>
              <label className="nx-label" htmlFor="organization-name">{t('v1_forms.organization_name')}</label>
              <input id="organization-name" required className="nx-input" value={data.name} onChange={e => setData('name', e.target.value)} />
            </div>
            <div>
              <label className="nx-label" htmlFor="organization-country">{t('v1_forms.country')}</label>
              <input id="organization-country"
                className="nx-input"
                value={data.country}
                onChange={e => setData('country', e.target.value)}
                placeholder="US"
              />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label className="nx-label" htmlFor="organization-locale">{t('v1_forms.default_language')}</label>
                <select id="organization-locale" className="nx-select" value={data.locale} onChange={e => setData('locale', e.target.value)}>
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
                <label className="nx-label" htmlFor="organization-timezone">{t('v1_forms.timezone')}</label>
                <input id="organization-timezone" className="nx-input" value={data.timezone} onChange={e => setData('timezone', e.target.value)} placeholder="UTC" />
              </div>
            </div>
          </div>

          {Object.entries(errors).map(([field, error]) => <p key={field} role="alert" className="nx-error">{error}</p>)}
          {recentlySuccessful && <p role="status">{t('common.success')}</p>}
          <button type="submit" disabled={processing} className="nx-btn-primary">
            {processing ? <span className="nx-spinner" /> : <Save className="w-4 h-4" />}
            {t('common.save')}
          </button>
        </form>}
        {canManageTenants && <section className="nx-card p-4 sm:p-6 space-y-4">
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
          {tenants.map(tenant => <div key={tenant.id} className="space-y-3">
            {tenant.status==='active' && <button className="nx-btn-secondary" onClick={()=>router.post('/admin/select-tenant',{tenant_id:tenant.id,from_header:true},{preserveState:false})}>{arabic?'إدارة المؤسسة':'Manage organization'}</button>}
            <RenameTenant tenant={tenant} arabic={arabic} />
            <TenantLifecycle tenant={tenant} arabic={arabic} enabled={canChangeLifecycle} />
          </div>)}
        </section>}
      </div>
    </AppLayout>
  );
};

export default OrganizationSettings;
