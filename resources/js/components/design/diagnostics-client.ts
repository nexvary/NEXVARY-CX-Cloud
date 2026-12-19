import type { DiagnosticsAdapter, DiagnosticsReport } from './SecurityDiagnostics';

type Scope = { organization: string; workspace: string };
const modes = ['local', 'agent'] as const;
const states = ['completed', 'review', 'denied', 'unavailable', 'timed-out', 'canceled'];
const severities = ['Critical', 'High', 'Medium', 'Low', 'Informational', 'Unknown'];

function record(value: unknown): value is Record<string, unknown> {
  return !!value && typeof value === 'object' && !Array.isArray(value);
}
function isReport(report: unknown, mode: DiagnosticsAdapter['mode'], preset: string): report is DiagnosticsReport {
  return record(report) && report.scope === mode && report.preset === preset && typeof report.durationMs === 'number' &&
    Number.isFinite(report.durationMs) && report.durationMs >= 0 && Array.isArray(report.checks) &&
    report.checks.length <= 16 && report.checks.every((check: unknown) => record(check) &&
      typeof check.id === 'string' && /^[a-z-]{1,64}$/.test(check.id) &&
      typeof check.status === 'string' && states.includes(check.status) &&
      typeof check.severity === 'string' && severities.includes(check.severity) &&
      (check.confidence === 'bounded' || check.confidence === 'unknown') &&
      (check.evidence === undefined || record(check.evidence)));
}

export async function connectDiagnostics(path: string, scope: Scope, csrf: () => string, signal: AbortSignal,
  fetcher = fetch): Promise<DiagnosticsAdapter[]> {
  if (!/^\/[a-z0-9_-]+(?:\/[a-z0-9_-]+)*$/i.test(path)) throw new Error('Expected a same-origin diagnostic endpoint.');
  const fixedScope = { organization: scope.organization, workspace: scope.workspace };
  async function post(operation: 'capabilities' | 'run', cancellation: AbortSignal, mode?: DiagnosticsAdapter['mode'], preset?: string): Promise<unknown> {
    cancellation.throwIfAborted();
    const response = await fetcher(path, {
      method: 'POST', cache: 'no-store', credentials: 'same-origin', mode: 'same-origin', redirect: 'error',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf() },
      body: JSON.stringify({ ...fixedScope, operation, mode, preset }), signal: cancellation,
    });
    if (!response.ok || !/^application\/json(?:\s*;|$)/i.test(response.headers.get('content-type') ?? '')) {
      throw new Error('Diagnostic service unavailable.');
    }
    return response.json();
  }

  const capabilities = await post('capabilities', signal);
  if (!record(capabilities)) throw new Error('Diagnostic service response invalid.');
  const adapters: DiagnosticsAdapter[] = [];
  for (const mode of modes) {
    const ids = capabilities[mode];
    if (!Array.isArray(ids) || ids.length > 32 || ids.some((id) => typeof id !== 'string' || !/^[a-z-]{1,64}$/.test(id))) {
      throw new Error('Diagnostic capabilities invalid.');
    }
    if (!ids.length) continue;
    const authorizedPresetIds = Object.freeze([...new Set<string>(ids)]);
    adapters.push({
      mode, authorizedPresetIds,
      async run(id, cancellation) {
        if (!authorizedPresetIds.includes(id)) throw new Error('Diagnostic preset unavailable.');
        const report = await post('run', cancellation, mode, id);
        if (!isReport(report, mode, id)) throw new Error('Diagnostic report invalid.');
        return report;
      },
    });
  }
  return adapters;
}
