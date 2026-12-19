import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/layouts/AppLayout';
import DestructiveActionDialog from '@/components/DestructiveActionDialog';

type Tenant = { id: string; name: string };
type Group = { id: string; tenant_id: string; name: string; role: 'admin' | 'agent' };
type User = { id: string; tenant_id: string | null; group_id: string | null; name: string; email: string; active: boolean; system_owner: number | null; roles: { name: string }[] };
type Label = (arabic: string, english: string) => string;

interface Props {
  users: {
    data: User[];
    prev_page_url: string | null;
    next_page_url: string | null;
  };
  canCreate: boolean;
  fusionPbx: boolean;
  tenants: Tenant[];
  groups: Group[];
}

function roleLabel(role: string, label: Label, owner = false) {
  if (role === 'admin') return label('مسؤول المؤسسة', 'Organization administrator');
  if (role === 'supervisor') return label('مشغّل الاتصالات', 'Operator');
  if (role === 'superadmin') return owner ? label('مالك النظام', 'System Owner') : label('مسؤول رئيسي', 'Super Admin');

  return label('موظف', 'Agent');
}

function MembershipFields({ groups, groupId, role, setGroup, setRole, label }: {
  groups: Group[]; groupId: string; role: string; setGroup: (id: string) => void; setRole: (role: string) => void; label: Label;
}) {
  return <>
    <label className="grid gap-1">
      {label('المجموعة', 'Group')}
      <select className="nx-input" value={groupId} onChange={event => setGroup(event.target.value)}>
        <option value="">{label('بدون مجموعة', 'No group')}</option>
        {groups.map(group => <option key={group.id} value={group.id}>{group.name}</option>)}
      </select>
    </label>
    {!groupId && <label className="grid gap-1">
      {label('الدور', 'Role')}
      <select className="nx-input" value={role} onChange={event => setRole(event.target.value)}>
        <option value="agent">{roleLabel('agent', label)}</option>
        <option value="supervisor">{roleLabel('supervisor', label)}</option>
        <option value="admin">{roleLabel('admin', label)}</option>
      </select>
    </label>}
  </>;
}

function GroupForm({ group, tenants, label, done }: { group?: Group; tenants: Tenant[]; label: Label; done: () => void }) {
  const form = useForm({ tenant_id: group?.tenant_id ?? '', name: group?.name ?? '', role: group?.role ?? 'agent' });
  const url = group ? `/settings/users/groups/${group.id}` : '/settings/users/groups';

  return <form className="grid gap-3 sm:grid-cols-2" onSubmit={event => {
    event.preventDefault();
    if (group) form.patch(url, { onSuccess: done });
    else form.post(url, { onSuccess: done });
  }}>
    {!group && <label className="grid gap-1 sm:col-span-2">
      {label('المؤسسة', 'Organization')}
      <select required className="nx-input" value={form.data.tenant_id} onChange={event => form.setData('tenant_id', event.target.value)}>
        <option value="">{label('اختر مؤسسة', 'Select an organization')}</option>
        {tenants.map(tenant => <option key={tenant.id} value={tenant.id}>{tenant.name}</option>)}
      </select>
    </label>}
    <label className="grid gap-1">
      {label('اسم المجموعة', 'Group name')}
      <input required className="nx-input" value={form.data.name} onChange={event => form.setData('name', event.target.value)} />
    </label>
    <label className="grid gap-1">
      {label('دور أعضاء المجموعة', 'Group member role')}
      <select className="nx-input" value={form.data.role} onChange={event => form.setData('role', event.target.value as Group['role'])}>
        <option value="agent">{roleLabel('agent', label)}</option>
        <option value="admin">{roleLabel('admin', label)}</option>
      </select>
    </label>
    {Object.entries(form.errors).map(([field, error]) => <p key={field} role="alert" className="sm:col-span-2">{error}</p>)}
    <div className="flex flex-wrap gap-2 sm:col-span-2">
      <button type="submit" className="nx-btn-primary" disabled={form.processing}>{label('حفظ', 'Save')}</button>
      <button type="button" className="nx-btn-secondary" onClick={done}>{label('إلغاء', 'Cancel')}</button>
      {group && <button type="button" className="nx-btn-secondary" disabled={form.processing} onClick={() => form.delete(url, { onSuccess: done })}>
        {label('حذف المجموعة', 'Delete group')}
      </button>}
    </div>
  </form>;
}

function MembershipEditor({ user, groups, label, done }: { user: User; groups: Group[]; label: Label; done: () => void }) {
  const [confirming, setConfirming] = useState(false);
  const form = useForm({ group_id: user.group_id ?? '', tenant_role: user.roles.find(role => ['admin', 'supervisor', 'agent'].includes(role.name))?.name ?? 'agent' });

  return <form className="grid gap-2" onSubmit={event => {
    event.preventDefault();
    form.clearErrors();
    setConfirming(true);
  }}>
    <MembershipFields groups={groups} groupId={form.data.group_id} role={form.data.tenant_role}
      setGroup={id => form.setData('group_id', id)} setRole={role => form.setData('tenant_role', role)} label={label} />
    {Object.entries(form.errors).map(([field, error]) => <p key={field} role="alert">{error}</p>)}
    <div className="flex flex-wrap gap-2">
      <button type="submit" className="nx-btn-primary" disabled={form.processing}>{label('حفظ', 'Save')}</button>
      <button type="button" className="nx-btn-secondary" onClick={done}>{label('إلغاء', 'Cancel')}</button>
    </div>
    {confirming && <DestructiveActionDialog
      title={label('تأكيد تعديل الصلاحيات', 'Confirm access change')}
      body={label(`سيُحدّث الوصول إلى النظام للمستخدم ${user.name}.`, `This will update system access for ${user.name}.`)}
      cancelLabel={label('إلغاء', 'Cancel')} confirmLabel={label('حفظ', 'Save')}
      workingLabel={label('جارٍ الحفظ…', 'Saving…')} retryLabel={label('إعادة المحاولة', 'Try again')}
      working={form.processing} error={Object.values(form.errors)[0]}
      onCancel={() => setConfirming(false)}
      onConfirm={() => form.patch(`/settings/users/${user.id}/membership`, { onSuccess: done })} />}
  </form>;
}

export default function UsersSettings({ users, canCreate, fusionPbx, tenants, groups }: Props) {
  const ar = usePage().props.locale === 'ar';
  const label = (arabic: string, english: string) => ar ? arabic : english;
  const title = label('مستخدمو لوحة Nexvary', 'Nexvary users');
  const [creating, setCreating] = useState(false);
  const [editingGroup, setEditingGroup] = useState<string | null>(null);
  const [editingUser, setEditingUser] = useState<string | null>(null);
  const form = useForm({ name: '', email: '', tenant_id: '', password: '', password_confirmation: '', group_id: '', tenant_role: 'agent' });

  const fields = [
    { key: 'name', title: label('الاسم', 'Name'), type: 'text' },
    { key: 'email', title: label('البريد الإلكتروني', 'Email'), type: 'email' },
    { key: 'password', title: label('كلمة المرور', 'Password'), type: 'password' },
    { key: 'password_confirmation', title: label('تأكيد كلمة المرور', 'Confirm password'), type: 'password' },
  ] as const;

  return (
    <AppLayout title={title}>
      <Head title={title} />
      <div className="p-6 space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h1 className="text-xl font-bold">{title}</h1>
          {canCreate && tenants.length > 0 && !creating && (
            <button type="button" className="nx-btn-primary" onClick={() => setCreating(true)}>
              {label('مستخدم جديد', 'New user')}
            </button>
          )}
        </div>
        {fusionPbx ? <p className="text-sm text-nx-muted">
          {label('حسابات SIP تُدار من FusionPBX عبر الحسابات ← الامتدادات.', 'Manage SIP accounts in FusionPBX under Accounts → Extensions.')}
        </p> : <Link href="/pbx/extensions" className="text-sm text-nx-muted underline">{label('إدارة امتدادات SIP', 'Manage SIP extensions')}</Link>}
        {canCreate && tenants.length === 0 && <Link href="/settings/organization" className="text-sm text-nx-muted underline">
          {label('إنشاء مؤسسة لإضافة مستخدمين', 'Create an organization to add users')}
        </Link>}
        {creating && (
          <form className="nx-card p-4 grid gap-3 sm:grid-cols-2" onSubmit={event => {
            event.preventDefault();
            form.post('/settings/users', {
              onSuccess: () => { form.reset(); setCreating(false); },
              onError: () => form.reset('password', 'password_confirmation'),
            });
          }}>
            <label className="grid gap-1 sm:col-span-2">
              {label('المؤسسة', 'Organization')}
              <select required className="nx-input" value={form.data.tenant_id} onChange={event => form.setData({ ...form.data, tenant_id: event.target.value, group_id: '' })}>
                <option value="">{label('اختر مؤسسة', 'Select an organization')}</option>
                {tenants.map(tenant => <option key={tenant.id} value={tenant.id}>{tenant.name}</option>)}
              </select>
              {form.errors.tenant_id && <span role="alert">{form.errors.tenant_id}</span>}
            </label>
            <MembershipFields groups={groups.filter(group => group.tenant_id === form.data.tenant_id)} groupId={form.data.group_id} role={form.data.tenant_role}
              setGroup={id => form.setData('group_id', id)} setRole={role => form.setData('tenant_role', role)} label={label} />
            {(form.errors.group_id || form.errors.tenant_role) && <p role="alert">{form.errors.group_id || form.errors.tenant_role}</p>}
            {fields.map(field => (
              <label key={field.key} className="grid gap-1">
                {field.title}
                <input required className="nx-input" type={field.type} autoComplete={field.type === 'password' ? 'new-password' : undefined}
                  value={form.data[field.key]} onChange={event => form.setData(field.key, event.target.value)} />
                {form.errors[field.key] && <span role="alert">{form.errors[field.key]}</span>}
              </label>
            ))}
            <div className="flex gap-2 sm:col-span-2">
              <button type="submit" disabled={form.processing} className="nx-btn-primary">{label('إنشاء مستخدم', 'Create user')}</button>
              <button type="button" className="nx-btn-secondary" onClick={() => {
                form.reset();
                form.clearErrors();
                setCreating(false);
              }}>{label('إلغاء', 'Cancel')}</button>
            </div>
          </form>
        )}
        <div className="nx-card overflow-x-auto">
          <table className="w-full text-start">
            <thead><tr>
              <th className="p-3 text-start">{label('الاسم', 'Name')}</th>
              <th className="p-3 text-start">{label('البريد الإلكتروني', 'Email')}</th>
              <th className="p-3 text-start">{label('الحالة', 'Status')}</th>
              <th className="p-3 text-start">{label('العضوية', 'Membership')}</th>
            </tr></thead>
            <tbody>{users.data.map(user => <tr key={user.id} className="border-t border-nx">
              <td className="p-3">{user.name}</td>
              <td className="p-3" dir="ltr">{user.email}</td>
              <td className="p-3">{user.active ? label('نشط', 'Active') : label('معطّل', 'Disabled')}</td>
              <td className="p-3">
                {editingUser === user.id ? <MembershipEditor user={user} groups={groups.filter(group => group.tenant_id === user.tenant_id)}
                  label={label} done={() => setEditingUser(null)} /> : <div className="flex flex-wrap items-center gap-2">
                  <span>{groups.find(group => group.id === user.group_id)?.name ?? (user.roles.length ? roleLabel(user.roles[0].name, label, user.system_owner === 1) : '—')}</span>
                  {canCreate && tenants.some(tenant => tenant.id === user.tenant_id) && !user.roles.some(role => role.name === 'superadmin') &&
                    <button type="button" className="nx-btn-secondary" onClick={() => setEditingUser(user.id)}>{label('تعديل العضوية', 'Edit membership')}</button>}
                </div>}
              </td>
            </tr>)}</tbody>
          </table>
          {users.data.length === 0 && <p className="p-3 text-nx-muted">{label('لا توجد حسابات.', 'No users found.')}</p>}
        </div>
        <div className="flex gap-2">
          {users.prev_page_url && <Link className="nx-btn-secondary" href={users.prev_page_url}>{label('السابق', 'Previous')}</Link>}
          {users.next_page_url && <Link className="nx-btn-secondary" href={users.next_page_url}>{label('التالي', 'Next')}</Link>}
        </div>
        <section className="nx-card p-4 space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-lg font-semibold">{label('مجموعات المستخدمين', 'User groups')}</h2>
            {canCreate && tenants.length > 0 && editingGroup !== 'new' &&
              <button type="button" className="nx-btn-secondary" onClick={() => setEditingGroup('new')}>{label('مجموعة جديدة', 'New group')}</button>}
          </div>
          {editingGroup === 'new' && <GroupForm tenants={tenants} label={label} done={() => setEditingGroup(null)} />}
          {groups.map(group => <div key={group.id} className="border-t border-nx pt-3">
            {editingGroup === group.id ? <GroupForm group={group} tenants={tenants} label={label} done={() => setEditingGroup(null)} /> :
              <div className="flex flex-wrap items-center gap-3">
                <strong>{group.name}</strong>
                {canCreate && <span>{tenants.find(tenant => tenant.id === group.tenant_id)?.name}</span>}
                <span>{roleLabel(group.role, label)}</span>
                {canCreate && tenants.some(tenant => tenant.id === group.tenant_id) &&
                  <button type="button" className="nx-btn-secondary" onClick={() => setEditingGroup(group.id)}>{label('تعديل المجموعة', 'Edit group')}</button>}
              </div>}
          </div>)}
        </section>
      </div>
    </AppLayout>
  );
}
