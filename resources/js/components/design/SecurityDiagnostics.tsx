import { useEffect, useRef, useState } from 'react';
import { ProductIcon as Icon, type ProductIconName as IconName } from '@/components/icons/ProductIcon';
import catalog from './diagnostics-catalog.json';
import { NxCard, StatusBadge } from './primitives';

type Locale = 'en' | 'ar';
type ConnectedMode = 'local' | 'agent';
type Mode = 'demo' | 'manual' | ConnectedMode;
type ResultStatus = 'completed' | 'review' | 'denied' | 'unavailable' | 'timed-out' | 'canceled';
type Severity = 'Critical' | 'High' | 'Medium' | 'Low' | 'Informational' | 'Unknown';
export type DiagnosticsReport = {
  scope: ConnectedMode | 'demo';
  durationMs: number;
  freshness?: 'current' | 'stale';
  checks: readonly {
    id: string;
    status: ResultStatus;
    severity: Severity;
    confidence: 'bounded' | 'unknown';
    evidence?: Readonly<Record<string, unknown>>;
  }[];
};

export type DiagnosticsAdapter = {
  mode: ConnectedMode;
  authorizedPresetIds: readonly string[];
  run: (id: string, signal: AbortSignal) => Promise<DiagnosticsReport>;
};

const words = {
  en: {
    demo: 'Demo Mode', manual: 'Manual Diagnostics', local: 'Local Inspection', agent: 'Agent-Based Inspection',
    disconnected: 'No authorized inspection service is connected for this mode.',
    synthetic: 'Simulated data', connected: 'Authorized adapter connected', copy: 'Copy command', copied: 'Copied',
    copyError: 'Clipboard unavailable. Select and copy the command.', preset: 'Diagnostic preset',
    run: 'Run diagnostics', cancel: 'Cancel diagnostics', canceled: 'Diagnostics canceled.',
    executionError: 'Diagnostics could not be completed.', results: 'Results', scope: 'Scope',
    duration: 'Duration', success: 'Completed', review: 'Needs review', inaccessible: 'Unavailable or denied',
    confidence: 'Confidence', bounded: 'Bounded evidence', unknown: 'Unknown', stale: 'Stale report',
    reviewAdvice: 'Compare flagged results with the approved baseline before deciding on a response.',
    status: { completed: 'Completed', review: 'Needs review', denied: 'Denied', unavailable: 'Unavailable', 'timed-out': 'Timed out', canceled: 'Canceled' },
    severity: { Critical: 'Critical', High: 'High', Medium: 'Medium', Low: 'Low', Informational: 'Informational', Unknown: 'Unknown' },
    reviewLimit: 'A completed check describes the evidence it could read. It does not establish that a host is free of compromise.',
    permissions: 'Permissions', user: 'Local user', owner: 'Current account owner', risk: 'Risk', low: 'Low',
    readOnly: 'Read only', unsupported: 'This preset is unavailable in this mode.',
  },
  ar: {
    demo: 'الوضع التجريبي', manual: 'الفحص اليدوي', local: 'الفحص المحلي', agent: 'الفحص عبر وكيل',
    disconnected: 'لا توجد خدمة فحص مخوّلة متصلة بهذا الوضع.',
    synthetic: 'بيانات محاكية', connected: 'محول مخوّل متصل', copy: 'انسخ الأمر', copied: 'تم النسخ',
    copyError: 'الحافظة غير متاحة. يمكنك تحديد نص الأمر ونسخه.', preset: 'نوع الفحص',
    run: 'شغّل الفحص', cancel: 'ألغِ الفحص', canceled: 'تم إلغاء الفحص.',
    executionError: 'تعذر إكمال الفحص.', results: 'النتائج', scope: 'النطاق',
    duration: 'المدة', success: 'مكتملة', review: 'تتطلب مراجعة', inaccessible: 'متعذرة أو مرفوضة',
    confidence: 'مستوى الثقة', bounded: 'أدلة محدودة', unknown: 'غير معروف', stale: 'تقرير قديم',
    reviewAdvice: 'قارن النتائج المعلّمة بخط الأساس المعتمد قبل اتخاذ إجراء.',
    status: { completed: 'مكتمل', review: 'يتطلب مراجعة', denied: 'مرفوض', unavailable: 'غير متاح', 'timed-out': 'انتهت المهلة', canceled: 'أُلغي' },
    severity: { Critical: 'حرج', High: 'عالٍ', Medium: 'متوسط', Low: 'منخفض', Informational: 'معلوماتي', Unknown: 'غير معروف' },
    reviewLimit: 'يصف الفحص المكتمل الأدلة التي أمكن قراءتها. اكتماله لا يثبت خلو الجهاز من الاختراق.',
    permissions: 'الصلاحيات', user: 'مستخدم محلي', owner: 'مالك الحساب الحالي', risk: 'المخاطر', low: 'منخفض',
    readOnly: 'للقراءة فقط', unsupported: 'نوع الفحص غير متاح في هذا الوضع.',
  },
};

const reportLabels = {
  worldWritableAppFiles: { en: 'World-writable application files', ar: 'ملفات التطبيق المتاحة للكتابة للجميع' },
  webRuntimeIsRoot: { en: 'Web application runs as root', ar: 'تطبيق الويب يعمل بصلاحيات الجذر' },
  directoriesWritableByOthers: { en: 'Directory writable by others', ar: 'المجلد قابل للكتابة من الآخرين' },
  keyFileWritableByOthers: { en: 'Key file writable by others', ar: 'ملف المفاتيح قابل للكتابة من الآخرين' },
  uidZeroCount: { en: 'UID-zero accounts', ar: 'الحسابات ذات المعرّف الصفري' },
  tcpListenerCount: { en: 'TCP listeners', ar: 'مستمعو TCP' },
  unexpectedTcpPortCount: { en: 'Unexpected TCP ports', ar: 'منافذ TCP غير متوقعة' },
  inboundDefault: { en: 'Default inbound firewall policy', ar: 'سياسة جدار الحماية الافتراضية للاتصالات الواردة' },
  ruleCount: { en: 'Firewall rules in snapshot', ar: 'قواعد جدار الحماية في اللقطة' },
  configuredTlsCertificates: { en: 'Public TLS certificates reviewed', ar: 'شهادات TLS العامة التي روجعت' },
  invalidTlsCertificates: { en: 'Invalid certificate inputs', ar: 'مدخلات شهادات غير صالحة' },
  expiredTlsCertificates: { en: 'Expired certificates', ar: 'شهادات منتهية الصلاحية' },
  expiringTlsCertificates: { en: 'Certificates expiring within 30 days', ar: 'شهادات تنتهي صلاحيتها خلال ٣٠ يومًا' },
  notYetValidTlsCertificates: { en: 'Certificates not yet valid', ar: 'شهادات لم تبدأ صلاحيتها' },
  coverageIncomplete: { en: 'Incomplete input coverage', ar: 'تغطية المدخلات غير مكتملة' },
  oneMinuteLoad: { en: 'One-minute load', ar: 'الحمل خلال دقيقة' },
  certificateValidDays: { en: 'Certificate validity remaining (days)', ar: 'المدة المتبقية لصلاحية الشهادة (أيام)' },
  availableMemoryPercent: { en: 'Available memory (%)', ar: 'الذاكرة المتاحة (٪)' },
  loadAboveBaseline: { en: 'Load above baseline', ar: 'الحمل أعلى من خط الأساس' },
  memoryBelowBaseline: { en: 'Available memory below baseline', ar: 'الذاكرة المتاحة أقل من خط الأساس' },
  uptimeSeconds: { en: 'Uptime in seconds', ar: 'مدة التشغيل بالثواني' },
  compared: { en: 'Compared', ar: 'عدد العناصر المقارنة' },
  added: { en: 'New identifiers', ar: 'معرّفات جديدة' },
  missing: { en: 'Missing identifiers', ar: 'معرّفات مفقودة' },
  unparsed: { en: 'Unparsed entries', ar: 'مدخلات تعذر تفسيرها' },
  policyChanged: { en: 'Changed SSH controls', ar: 'ضوابط SSH متغيّرة' },
  policyMissing: { en: 'Missing SSH controls', ar: 'ضوابط SSH غير متاحة' },
  policyCompared: { en: 'SSH controls compared', ar: 'ضوابط SSH التي قورنت' },
  unexpectedUidZeroCount: { en: 'Unexpected UID-zero accounts', ar: 'حسابات غير متوقعة بالمعرّف الصفري' },
  missingUidZeroCount: { en: 'Missing approved UID-zero accounts', ar: 'حسابات معتمدة بالمعرّف الصفري غير متاحة' },
  unexpectedSshOwner: { en: 'Unexpected SSH path owner', ar: 'مالك غير متوقع لمسار SSH' },
  accountCoverageIncomplete: { en: 'Incomplete account review', ar: 'مراجعة الحسابات غير مكتملة' },
  changed: { en: 'Changed artifacts', ar: 'عناصر تغيّرت' },
  unavailable: { en: 'Unavailable artifacts', ar: 'عناصر غير متاحة' },
  executableAnonymous: { en: 'Anonymous executable mappings', ar: 'خرائط مجهولة قابلة للتنفيذ' },
  observedPrivileges: { en: 'Observed privilege assignments', ar: 'تعيينات الصلاحيات المرصودة' },
  deniedFiles: { en: 'File checks denied', ar: 'فحوص الملفات المرفوضة' },
  observedServices: { en: 'Observed services', ar: 'الخدمات المرصودة' },
  observedScheduledTasks: { en: 'Observed scheduled tasks', ar: 'المهام المجدولة المرصودة' },
  legacyTlsEnabled: { en: 'Legacy TLS enabled', ar: 'بروتوكول TLS قديم مفعّل' },
  malwareIndicators: { en: 'Reported scanner indicators', ar: 'مؤشرات مُبلّغ عنها من أداة الفحص' },
  unavailableScans: { en: 'Scanner results unavailable', ar: 'نتائج فحص غير متاحة' },
  executableDeleted: { en: 'Deleted executable mappings', ar: 'خرائط قابلة للتنفيذ لملفات محذوفة' },
};
const firewallLabels = {
  deny: { en: 'Deny', ar: 'رفض' }, allow: { en: 'Allow', ar: 'سماح' }, unknown: { en: 'Unknown', ar: 'غير معروف' },
};

function Evidence({ evidence, locale }: { evidence: Readonly<Record<string, unknown>>; locale: Locale }) {
  const items = Object.entries(reportLabels).flatMap(([key, label]) => {
    const value = evidence[key];
    if (typeof value === 'number' && Number.isFinite(value)) return [[label[locale], new Intl.NumberFormat(locale).format(value)]];
    if (typeof value === 'boolean') return [[label[locale], locale === 'ar' ? (value ? 'نعم' : 'لا') : (value ? 'Yes' : 'No')]];
    if (key === 'inboundDefault' && (value === 'deny' || value === 'allow' || value === 'unknown')) {
      return [[label[locale], firewallLabels[value][locale]]];
    }
    return [];
  });
  if (!items.length) return null;
  return <dl className="diagnostic-evidence">{items.map(([label, value]) => <div key={label}><dt>{label}</dt><dd>{value}</dd></div>)}</dl>;
}

const diagnosticIcons: Readonly<Partial<Record<string, IconName>>> = {
  'system-health': 'pulse', 'ssh-baseline': 'terminal', 'privilege-review': 'roles', 'file-permissions': 'folder', 'tls-certificate': 'shield',
  'runtime-baseline': 'clock', 'memory-indicators': 'memory', 'persistence-baseline': 'history', 'service-inventory': 'service',
  'network-baseline': 'network', 'firewall-posture': 'firewall', 'tls-posture': 'certificate', 'software-integrity': 'integrity',
  accounts: 'users', ssh: 'key', network: 'network', runtime: 'clock', quick: 'shield',
};

const modes: Mode[] = ['demo', 'manual', 'local', 'agent'];

const illustration: DiagnosticsReport = {
  scope: 'demo',
  durationMs: 180,
  checks: [
    { id: 'accounts', status: 'completed', severity: 'Informational', confidence: 'bounded' },
    { id: 'ssh', status: 'review', severity: 'Medium', confidence: 'bounded' },
    { id: 'network', status: 'unavailable', severity: 'Unknown', confidence: 'unknown' },
  ],
};

export function SecurityDiagnostics({ locale, adapters = [], categoryExamples = false, connectedOnly = false }: {
  locale: Locale;
  adapters?: readonly DiagnosticsAdapter[];
  categoryExamples?: boolean;
  connectedOnly?: boolean;
}) {
  const [mode, setMode] = useState<Mode>(connectedOnly ? 'local' : 'demo');
  const [preset, setPreset] = useState('quick');
  const [report, setReport] = useState<DiagnosticsReport>();
  const [pending, setPending] = useState(false);
  const [feedback, setFeedback] = useState('');
  const request = useRef<AbortController | null>(null);
  const t = words[locale];
  const number = new Intl.NumberFormat(locale, { style: 'unit', unit: 'millisecond' });
  const adapter = adapters.find((entry) => entry.mode === mode);
  const permitted = mode === 'demo' ? (preset === 'quick' || categoryExamples && catalog.categories.some(({ id }) => id === preset)) : Boolean(adapter?.authorizedPresetIds.includes(preset));

  useEffect(() => () => request.current?.abort(), []);

  function clear() {
    request.current?.abort();
    request.current = null;
    setPending(false);
    setReport(undefined);
    setFeedback('');
  }

  async function run() {
    if (!permitted || request.current) return;
    setFeedback('');
    setReport(undefined);
    if (mode === 'demo') {
      setReport(preset === 'quick' ? illustration : { scope: 'demo', durationMs: 0,
        checks: [{ id: preset, status: 'review', severity: 'Informational', confidence: 'unknown' }] });
      return;
    }
    if (!adapter) return;
    const controller = new AbortController();
    request.current = controller;
    setPending(true);
    try {
      const received = await adapter.run(preset, controller.signal);
      if (request.current === controller && !controller.signal.aborted) {
        if (received.scope === mode) setReport(received);
        else setFeedback(t.executionError);
      }
    } catch {
      if (request.current === controller && !controller.signal.aborted) setFeedback(t.executionError);
    } finally {
      if (request.current === controller) {
        request.current = null;
        setPending(false);
      }
    }
  }

  async function copy(value: string) {
    try {
      await navigator.clipboard.writeText(value);
      setFeedback(t.copied);
    } catch {
      setFeedback(t.copyError);
    }
  }

  return <div className="diagnostic-stack">
    <NxCard className="diagnostic-card">
      <div className="diagnostic-modes">
        {modes.filter((entry) => !connectedOnly || adapters.some((adapter) => adapter.mode === entry)).map((entry) => <button type="button" className="icon-button" key={entry}
          aria-pressed={mode === entry} onClick={() => { clear(); setMode(entry); setPreset('quick'); }}>{t[entry]}</button>)}
      </div>
      {mode !== 'manual' && <>
        <p className="description">{mode === 'demo' ? t.synthetic : adapter ? t.connected : t.disconnected}</p>
        <label className="diagnostic-select"><span><Icon name={diagnosticIcons[preset] ?? 'shield'} size={16} /> {t.preset}</span>
          <select value={preset} disabled={pending} onChange={(event) => { clear(); setPreset(event.target.value); }}>
            {catalog.presets.filter((item) => !connectedOnly || adapter?.authorizedPresetIds.includes(item.id)).map((item) => <option key={item.id} value={item.id}>{item[locale]}</option>)}
            {catalog.categories.filter((item) => (categoryExamples && mode === 'demo') || adapter?.authorizedPresetIds.includes(item.id))
              .map((item) => <option value={item.id} key={item.id}>{item[locale]}</option>)}
          </select>
        </label>
        {!permitted && <p className="description">{t.unsupported}</p>}
        <div className="diagnostic-modes">
          <button type="button" className="primary-button" disabled={!permitted || pending} onClick={() => void run()}>
            <Icon name="pulse" size={18} />{t.run}
          </button>
          {pending && <button type="button" className="icon-button" onClick={() => { clear(); setFeedback(t.canceled); }}>{t.cancel}</button>}
        </div>
      </>}
      <p role="status">{feedback}</p>
    </NxCard>
    {mode === 'manual' && <div className="diagnostic-manual">
      {catalog.commands.map((command) => <NxCard className="diagnostic-card" key={command.id}>
        <h2>{command[locale]}</h2>
        <p className="description">{command.purpose[locale]}</p>
        <p><bdi>{command.systems}</bdi> · {t.permissions} · {command.permission === 'owner' ? t.owner : t.user}</p>
        <p>{t.risk} · {t.low} · {t.readOnly}</p>
        <pre dir="ltr"><code>{command.command}</code></pre>
        <button type="button" className="icon-button" onClick={() => void copy(command.command)}><Icon name="copy" size={16} />{t.copy}</button>
        <p>{command.result[locale]}</p>
        <p className="description">{command.limits[locale]}</p>
      </NxCard>)}
    </div>}
    {report && <NxCard className="diagnostic-card">
      <div className="diagnostic-summary"><Icon name="shield" size={18} /><h2>{t.results}</h2>
        <StatusBadge>{report.scope === 'demo' ? t.synthetic : t[report.scope]}</StatusBadge>
        {report.freshness === 'stale' && <StatusBadge tone="attention">{t.stale}</StatusBadge>}
      </div>
      <p>{t.scope} · {t[report.scope]} · {t.duration} · {number.format(report.durationMs)}</p>
      <p>{t.success} {report.checks.filter((check) => check.status === 'completed').length} · {t.review} {report.checks.filter((check) => check.status === 'review').length} · {t.inaccessible} {report.checks.filter((check) => !['completed', 'review'].includes(check.status)).length}</p>
      <ul className="diagnostic-results">{report.checks.map((check, index) => <li key={`${check.id}-${index}`}>
        <strong><Icon name={diagnosticIcons[check.id] ?? 'shield'} size={16} /> {[...catalog.categories, ...catalog.presets].find((item) => item.id === check.id)?.[locale] ?? t.unknown}</strong>
        <span>{t.status[check.status] ?? t.unknown} · {t.severity[check.severity] ?? t.unknown} · {t.confidence} {t[check.confidence] ?? t.unknown}</span>
        {check.evidence && <Evidence evidence={check.evidence} locale={locale} />}
      </li>)}</ul>
      <p className="description">{t.reviewLimit}</p>
      {report.checks.some((check) => check.status === 'review') && <p className="description">{t.reviewAdvice}</p>}
    </NxCard>}
  </div>;
}
