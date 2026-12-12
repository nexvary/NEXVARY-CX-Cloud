import { useEffect, useMemo, useState } from 'react';
import { ProductIcon as Icon } from '@/components/icons/ProductIcon';

export type ClockOptions = {
  visible: boolean;
  hourCycle: 'h12' | 'h23';
  timeZone: string;
  showSeconds: boolean;
  showDate: boolean;
};

export type ServerClockSample = {
  timestampMs: number;
  receivedAtMs: number;
  maxAgeMs?: number;
  timeZone?: string;
  source?: string;
};

export const defaultClock: ClockOptions = {
  visible: true, hourCycle: 'h23', timeZone: 'Africa/Cairo', showSeconds: true, showDate: true,
};

const copy = {
  en: { local: 'Local clock', server: 'Server clock' },
  ar: { local: 'الساعة المحلية', server: 'ساعة الخادم' },
};

export function validTimeZone(zone: string): boolean {
  try {
    new Intl.DateTimeFormat('en', { timeZone: zone || undefined });
    return true;
  } catch {
    return false;
  }
}

function clockFormat(locale: keyof typeof copy, options: ClockOptions, timeZone: string | undefined) {
  return new Intl.DateTimeFormat(locale, {
    hour: '2-digit', minute: '2-digit', second: options.showSeconds ? '2-digit' : undefined,
    hourCycle: options.hourCycle, timeZone: timeZone || undefined,
  });
}

export function resolveServerTime(sample: ServerClockSample | undefined, now: number): number | undefined {
  if (!sample || !Number.isFinite(sample.timestampMs) || !Number.isFinite(sample.receivedAtMs)) return undefined;
  const age = now - sample.receivedAtMs;
  const maximum = sample.maxAgeMs ?? 30_000;
  const estimate = sample.timestampMs + age;
  return age >= 0 && age <= maximum && Number.isFinite(maximum) && maximum > 0 && Math.abs(estimate) <= 8.64e15 ? estimate : undefined;
}

export function NxDigitalClock(props: {
  locale: keyof typeof copy;
  options: ClockOptions;
  server?: ServerClockSample;
  compact?: boolean;
}) {
  return props.options.visible ? <RunningClock {...props} /> : null;
}

function RunningClock({ locale, options, server, compact }: {
  compact?: boolean;
  locale: keyof typeof copy; options: ClockOptions; server?: ServerClockSample;
}) {
  const [now, setNow] = useState(Date.now);
  const step = options.showSeconds || server ? 1000 : 60_000;
  const localZone = validTimeZone(options.timeZone) ? options.timeZone : undefined;
  const timer = useMemo(() => clockFormat(locale, options, localZone), [locale, options, localZone]);
  const zone = timer.resolvedOptions().timeZone;
  const date = useMemo(() => new Intl.DateTimeFormat(locale, {
    weekday: 'short', year: 'numeric', month: 'short', day: 'numeric', timeZone: zone,
  }), [locale, zone]);
  const serverZone = server?.timeZone && validTimeZone(server.timeZone) ? server.timeZone : 'UTC';
  const serverTimer = useMemo(() => clockFormat(locale, options, serverZone), [locale, options, serverZone]);

  useEffect(() => {
    let timeout: ReturnType<typeof setTimeout> | undefined;
    function tick() {
      if (timeout !== undefined) clearTimeout(timeout);
      const current = Date.now();
      setNow(current);
      if (!document.hidden) timeout = setTimeout(tick, step - current % step);
    }
    tick();
    document.addEventListener('visibilitychange', tick);
    return () => {
      if (timeout !== undefined) clearTimeout(timeout);
      document.removeEventListener('visibilitychange', tick);
    };
  }, [step]);

  const serverNow = resolveServerTime(server, now);
  const instant = new Date(now);
  if (compact) return <time className="nx-header-time" dir="ltr" title={zone}
    dateTime={instant.toISOString()}>{timer.format(instant)}</time>;
  return <div className="nx-clock">
    <Icon name="clock" size={16} />
    <div>
      <span>{copy[locale].local} · <bdi>{zone}</bdi></span>
      <time dateTime={instant.toISOString()}><bdi>{timer.format(instant)}</bdi></time>
      {options.showDate && <small><bdi>{date.format(instant)}</bdi></small>}
    </div>
    {serverNow !== undefined && <div className="nx-clock-server">
      <span>{copy[locale].server} · <bdi>{serverZone}</bdi>
        {server?.source && server.source.length <= 160 && <> · <bdi>{server.source}</bdi></>}</span>
      <time dateTime={new Date(serverNow).toISOString()}><bdi>{serverTimer.format(serverNow)}</bdi></time>
    </div>}
  </div>;
}
