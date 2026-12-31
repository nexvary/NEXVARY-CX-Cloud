// Read-only partial Inertia refresh. Never replay a submission or a retry request.
export function follow<T extends {id: string; state: string}>(
  initial: T[], scope: string, update: (jobs: T[]) => void, stale: (offline: boolean) => void,
) {
  const target = location.href;
  let jobs = initial;
  let timer = 0;
  let active: AbortController | undefined;
  let stopped = false;
  let delay = 4000;
  const pending = () => jobs.some(job => ['queued', 'dispatching', 'submitted', 'uncertain'].includes(job.state));

  function schedule() {
    clearTimeout(timer);
    if (!stopped && pending() && !document.hidden && navigator.onLine) timer = window.setTimeout(refresh, delay);
  }

  async function refresh() {
    if (active || stopped || !pending() || location.href !== target || document.hidden || !navigator.onLine) return;
    active = new AbortController();
    const timeout = window.setTimeout(() => active?.abort(), 12000);
    try {
      const reply = await fetch(target, {
        cache: 'no-store', redirect: 'error', signal: active.signal,
        headers: {'X-Fax-Watch': jobs.map(job => job.id).join(','), 'X-Inertia': 'true', 'X-Inertia-Partial-Component': 'PBX/Fax/Outbox',
          'X-Inertia-Partial-Data': 'jobs,watchScope', 'X-Requested-With': 'XMLHttpRequest'},
      });
      if ([401, 403, 409].includes(reply.status)) stopped = true;
      if (!reply.ok || !reply.headers.has('X-Inertia')) throw Error();
      const {props, component} = await reply.json();
      if (component !== 'PBX/Fax/Outbox' || !scope || props.watchScope !== scope) {
        stopped = true;
        throw Error();
      }
      if (stopped || location.href !== target) return;
      const records: T[] = props.jobs.data;
      const next = jobs.map(job => records.find(record => record.id === job.id));
      if (next.some(item => !item)) throw Error();
      jobs = next as T[];
      update(jobs);
      delay = 4000;
      stale(false);
    } catch {
      if (!active.signal.aborted || !stopped) stale(true);
      delay = Math.min(delay * 2, 60000);
    } finally {
      clearTimeout(timeout);
      active = undefined;
      schedule();
    }
  }

  function network() {
    if (!navigator.onLine) stale(true);
    else if (!document.hidden) void refresh();
  }
  window.addEventListener('online', network);
  window.addEventListener('offline', network);
  document.addEventListener('visibilitychange', network);
  schedule();
  return () => {
    stopped = true;
    clearTimeout(timer);
    active?.abort();
    window.removeEventListener('online', network);
    window.removeEventListener('offline', network);
    document.removeEventListener('visibilitychange', network);
  };
}
