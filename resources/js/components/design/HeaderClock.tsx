import { useEffect, useMemo, useState } from 'react';
import { defaultClock, NxDigitalClock, validTimeZone, type ServerClockSample } from './NxDigitalClock';

const initialZones = ['Africa/Cairo', 'UTC', 'Asia/Riyadh', 'Asia/Dubai', 'Europe/London', 'America/New_York'];

export default function HeaderClock({ locale }: { locale: 'en' | 'ar' }) {
    const ar = locale === 'ar';
    const [open, setOpen] = useState(false);
    const [serverEnabled, setServerEnabled] = useState(false);
    const [sample, setSample] = useState<ServerClockSample>();
    const [failed, setFailed] = useState(false);
    const [zone, setZone] = useState(() => {
        const stored = typeof window === 'undefined' ? null : localStorage.getItem('nx-clock-zone');
        return stored && validTimeZone(stored) ? stored : defaultClock.timeZone;
    });
    const zones = [...new Set([...initialZones, Intl.DateTimeFormat().resolvedOptions().timeZone, zone])];
    const options = useMemo(() => ({ ...defaultClock, timeZone: zone }), [zone]);

    useEffect(() => {
        if (!open || !serverEnabled) return;
        const controller = new AbortController();
        async function update() {
            try {
                const response = await fetch('/settings/clock', {
                    signal: controller.signal, credentials: 'same-origin', cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) throw new Error('Clock unavailable');
                const reply = await response.json() as Pick<ServerClockSample, 'timestampMs' | 'timeZone'>;
                if (!Number.isFinite(reply.timestampMs) || !reply.timeZone || !validTimeZone(reply.timeZone)) throw new Error('Invalid clock');
                if (controller.signal.aborted) return;
                setSample({ ...reply, receivedAtMs: Date.now() });
                setFailed(false);
            } catch {
                if (!controller.signal.aborted) { setSample(undefined); setFailed(true); }
            }
        }
        void update();
        const timer = window.setInterval(() => { if (!document.hidden) void update(); }, 15_000);
        return () => { controller.abort(); window.clearInterval(timer); };
    }, [open, serverEnabled]);

    return (
        <details className="nx-header-clock md:relative shrink-0" onToggle={event => setOpen(event.currentTarget.open)}>
            <summary className="nx-btn-ghost !p-1.5 sm:!p-2 list-none cursor-pointer"
                aria-label={ar ? 'الساعة والتوقيت' : 'Clock and time zone'}>
                <NxDigitalClock locale={locale} options={options} compact />
            </summary>
            {open && <div className="nx-card nx-clock-options absolute md:start-0 top-full z-50 mt-2 w-56 space-y-3 p-3 text-start text-sm">
                <label className="block">
                    <span>{ar ? 'المنطقة الزمنية' : 'Time zone'}</span>
                    <select aria-label={ar ? 'المنطقة الزمنية' : 'Time zone'} className="nx-input mt-1" dir="ltr" value={zone} onChange={event => {
                        setZone(event.target.value);
                        localStorage.setItem('nx-clock-zone', event.target.value);
                    }}>
                        {zones.map(item => <option key={item}>{item}</option>)}
                    </select>
                </label>
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={serverEnabled} onChange={e => {
                        setServerEnabled(e.target.checked); setSample(undefined); setFailed(false);
                    }} />
                    {ar ? 'عرض توقيت الخادم' : 'Show server time'}
                </label>
                <NxDigitalClock locale={locale} options={options} server={serverEnabled ? sample : undefined} />
                {serverEnabled && !sample && <p role="status" className="text-nx-secondary">
                    {failed ? (ar ? 'توقيت الخادم غير متاح' : 'Server time unavailable') : (ar ? 'جارٍ جلب توقيت الخادم' : 'Fetching server time')}
                </p>}
            </div>}
        </details>
    );
}
