import React from 'react';
import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Code2, Package, ExternalLink, Terminal, BookOpen } from 'lucide-react';
import { ProductIcon, SocialIcon, type SocialBrand } from '@/components/icons/ProductIcon';
import AppLayout from '@/layouts/AppLayout';

const links: { brand?: SocialBrand; href: string; display: string }[] = [
  { href: 'https://nexvary.com', display: 'nexvary.com' },
  { brand: 'github', href: 'https://github.com/nexvary/NEXVARY-CX-Cloud', display: 'GitHub' },
  { brand: 'facebook', href: 'https://www.facebook.com/share/14p9krEn5ij/', display: 'Facebook' },
  { brand: 'youtube', href: 'https://www.youtube.com/@NexvaryInc', display: 'YouTube' },
  { brand: 'x', href: 'https://x.com/Nexvary', display: 'X' },
];

const techStack = [
  { name: 'Laravel 12',               role: 'Backend framework', ar: 'إطار عمل الخادم', version: '^12.0' },
  { name: 'PHP 8.3',                   role: 'Runtime', ar: 'بيئة التشغيل', version: '8.3+' },
  { name: 'React 18',                  role: 'UI library', ar: 'مكتبة الواجهة', version: '^18.0' },
  { name: 'Inertia.js 2',              role: 'SPA bridge', ar: 'ربط الواجهة بالخادم', version: '^2.0' },
  { name: 'TypeScript',                role: 'Frontend type safety', ar: 'أنواع بيانات الواجهة', version: '^5.0' },
  { name: 'Tailwind CSS v4',           role: 'Styling', ar: 'تنسيق الواجهة', version: '^4.0' },
  { name: 'Vite 6',                    role: 'Frontend build', ar: 'بناء الواجهة', version: '^6.0' },
  { name: 'PostgreSQL 16',             role: 'Primary database', ar: 'قاعدة البيانات الرئيسية', version: '16+' },
  { name: 'Redis 7',                   role: 'Cache / queue', ar: 'التخزين المؤقت والطوابير', version: '7+' },
  { name: 'FreeSWITCH',               role: 'PBX engine (ESL)', ar: 'محرك الهاتفية (ESL)', version: '1.10+' },
  { name: 'Spatie Permission v6',      role: 'RBAC', ar: 'التحكم في الوصول بالأدوار', version: '^6.0' },
  { name: 'i18next',                   role: 'Internationalization (RTL/LTR)', ar: 'التعريب واتجاه القراءة', version: '^26.0' },
  { name: 'Recharts',                  role: 'Data visualization', ar: 'عرض البيانات', version: '^2.0' },
];

const DeveloperPage: React.FC = () => {
  const { i18n } = useTranslation();
  const ar = i18n.dir() === 'rtl';
  const title = ar ? 'حول المطور' : 'About the Developer';

  return (
  <AppLayout title={title}>
    <Head title={title} />

    <div className="nx-page-header">
      <h1 className="nx-page-title">{title}</h1>
      <p className="nx-page-subtitle">{ar ? 'معلومات المشروع والشيفرة والتقنيات المستخدمة' : 'Project information, source code, and technology stack'}</p>
    </div>

    <div className="p-6 space-y-6 nx-animate-in">
      {/* Developer card — Corporate Seal + Company Info */}
      <div className="nx-card p-8">
        <div className="flex items-start gap-6 flex-wrap">
          {/* Corporate Seal */}
          <div className="flex flex-col items-center gap-2 shrink-0">
            <img
              src="/images/design/nexvary-corporate-seal.webp"
              alt={ar ? 'شعار شركة Nexvary Inc.' : 'Nexvary Inc. corporate seal'}
              className="w-32 h-32 rounded-full object-cover"
              style={{ boxShadow: '0 0 30px rgba(200,165,80,0.4), 0 0 60px rgba(200,165,80,0.15)' }}
            />
            <span className="text-xs" style={{ color: 'var(--nx-silver-dim)' }}>NEXVARY INC.</span>
          </div>

          <div className="flex-1 basis-full min-w-0 sm:basis-0">
            <h2 className="text-xl font-bold text-nx-primary">Nexvary Inc.</h2>
            <p className="text-xs uppercase tracking-widest mt-0.5 mb-3" style={{ color: 'var(--nx-silver-dim)' }}>
              {ar ? 'شركة مسجّلة في وايومنغ، الولايات المتحدة الأمريكية' : 'Wyoming Corporation · United States of America'}
            </p>
            <p className="text-nx-secondary leading-relaxed">
              {ar ? 'تطور شركة Nexvary Inc. منصة NEXVARY CX Cloud للاتصالات ومراكز الاتصال ذاتية الاستضافة.'
                : 'Nexvary Inc. develops NEXVARY CX Cloud, a self-hosted platform for enterprise communications and contact centers.'}
            </p>
            <div className="flex flex-wrap gap-3 mt-5">
              {links.map(link => (
                <a
                  key={link.href}
                  href={link.href}
                  target="_blank"
                  rel="noopener noreferrer"
                  className="flex max-w-full min-w-0 items-center gap-2 px-4 py-2 rounded-xl text-sm font-medium transition-colors"
                  style={{
                    background: 'var(--nx-bg-elevated)',
                    border: `1px solid var(--nx-border-active)`,
                    color: 'var(--nx-text-primary)',
                  }}
                >
                  {link.brand ? <SocialIcon name={link.brand} /> : <ProductIcon name="globe" size={18} />}
                  <span className="min-w-0 break-all" dir="ltr">{link.display}</span>
                  <ExternalLink className="w-3 h-3 opacity-60 shrink-0" aria-hidden="true" />
                </a>
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Repository info */}
      <div className="nx-card p-6">
        <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2 mb-4">
          <Code2 className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
          {ar ? 'المستودع' : 'Repository'}
        </h2>
        <div className="space-y-3 text-sm">
          <div className="flex items-center gap-3 p-3 rounded-xl font-mono" style={{ background: 'var(--nx-bg-elevated)' }}>
            <Terminal className="w-4 h-4 text-nx-muted shrink-0" />
            <code dir="ltr" className="text-nx-primary break-all">git clone https://github.com/nexvary/NEXVARY-CX-Cloud.git</code>
          </div>
          <div className="grid grid-cols-2 md:grid-cols-3 gap-3">
            {[
              { label: ar ? 'ترخيص التطبيق' : 'Application license', value: ar ? 'ملكية خاصة' : 'Proprietary' },
              { label: ar ? 'اللغة' : 'Language', value: 'PHP / TypeScript' },
              { label: ar ? 'الفرع' : 'Branch', value: 'main' },
            ].map(item => (
              <div key={item.label} className="p-3 rounded-xl" style={{ background: 'var(--nx-bg-elevated)' }}>
                <p className="text-xs text-nx-muted uppercase tracking-wider mb-1">{item.label}</p>
                <p className="text-nx-primary font-medium">{item.value}</p>
              </div>
            ))}
          </div>
        </div>
      </div>

      {/* Tech stack table */}
      <div className="nx-card overflow-hidden">
        <div className="nx-page-header py-4 flex items-center gap-2">
          <Package className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
          <h3 className="text-sm font-semibold text-nx-primary">{ar ? 'التقنيات المستخدمة' : 'Technology Stack'}</h3>
        </div>
        <div className="overflow-x-auto">
        <table className="nx-table">
          <thead>
            <tr>
              <th scope="col">{ar ? 'الحزمة أو الأداة' : 'Package / Tool'}</th>
              <th scope="col">{ar ? 'الدور' : 'Role'}</th>
              <th scope="col">{ar ? 'الإصدار' : 'Version'}</th>
            </tr>
          </thead>
          <tbody>
            {techStack.map(dep => (
              <tr key={dep.name}>
                <td className="font-mono text-sm text-nx-primary">{dep.name}</td>
                <td className="text-nx-secondary text-sm">{ar ? dep.ar : dep.role}</td>
                <td>
                  <span className="nx-badge nx-badge-blue font-mono text-xs">{dep.version}</span>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </div>

      {/* Contributing */}
      <div className="nx-card p-6">
        <h2 className="text-sm font-semibold text-nx-primary flex items-center gap-2 mb-3">
          <BookOpen className="w-4 h-4" style={{ color: 'var(--nx-green)' }} />
          {ar ? 'التراخيص' : 'Licenses'}
        </h2>
        <p className="text-sm text-nx-secondary leading-relaxed">
          {ar ? 'يمكنك مراجعة مكونات الطرف الثالث وتراخيصها في مستودع المشروع.' : 'See the project repository for third-party components and license notices.'}{' '}
          <a
            href="https://github.com/nexvary/NEXVARY-CX-Cloud/blob/feature/cx-engineering-integration/docs/OPEN_SOURCE_COMPONENTS.md"
            target="_blank"
            rel="noopener noreferrer"
            className="underline hover:text-green-400 transition-colors"
          >
            {ar ? 'إشعارات التراخيص' : 'Third-party notices'}
          </a>
        </p>
      </div>
    </div>
  </AppLayout>
  );
};

export default DeveloperPage;
