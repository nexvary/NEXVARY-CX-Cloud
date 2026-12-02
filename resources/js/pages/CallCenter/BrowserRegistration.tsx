import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import type { UserAgent } from 'sip.js';
import AppLayout from '@/layouts/AppLayout';

type Phase = 'idle' | 'connecting' | 'registered' | 'disconnected' | 'failed';
interface Extension { id: string; number: string }
interface Grant { socket: string; address: string; ice_servers?: RTCIceServer[] }

export default function BrowserRegistration({ extensions }: { extensions: Extension[] }) {
  const { t } = useTranslation();
  const [extension, setExtension] = useState(extensions[0]?.id ?? '');
  const [password, setPassword] = useState('');
  const [phase, setPhase] = useState<Phase>('idle');
  const current = useRef<UserAgent | null>(null);
  const generation = useRef(0);
  const connected = phase === 'connecting' || phase === 'registered';

  useEffect(() => () => {
    generation.current++;
    void current.current?.stop().catch(() => {});
    current.current = null;
  }, []);

  function stop() {
    generation.current++;
    const agent = current.current;
    current.current = null;
    setPhase('idle');
    if (agent) void agent.stop().catch(() => {});
  }

  async function register(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (connected || !extension || !password) return;
    const attempt = ++generation.current;
    const credential = password;
    setPassword('');
    setPhase('connecting');

    let agent: UserAgent | null = null;
    try {
      const [{ data }, sip] = await Promise.all([
        axios.post<Grant>('/rtc/registration', { extension_id: extension }),
        import('sip.js'),
      ]);
      if (attempt !== generation.current) return;
      const socket = new URL(data.socket);
      const address = sip.UserAgent.makeURI(data.address);
      if (!address?.user || socket.protocol !== 'wss:' || socket.host !== window.location.host
        || socket.pathname !== '/rtc/register' || socket.username || socket.password || socket.search || socket.hash) {
        throw new Error('Invalid browser registration response');
      }
      const session = new sip.UserAgent({
        uri: address,
        authorizationUsername: address.user,
        authorizationPassword: credential,
        transportOptions: { server: socket.toString() },
        sessionDescriptionHandlerFactoryOptions: { peerConnectionConfiguration: { iceServers: data.ice_servers ?? [] } },
        logBuiltinEnabled: false,
        delegate: {
          onDisconnect: () => {
            if (attempt !== generation.current || current.current !== session) return;
            current.current = null;
            setPhase('disconnected');
            void session.stop().catch(() => {});
          },
        },
      });
      agent = session;
      current.current = session;
      const registrar = new sip.Registerer(session, { expires: 120 });
      registrar.stateChange.addListener(state => {
        if (attempt !== generation.current || current.current !== session) return;
        if (state === sip.RegistererState.Registered) setPhase('registered');
        if (state === sip.RegistererState.Unregistered) {
          current.current = null;
          setPhase('failed');
          void session.stop().catch(() => {});
        }
      });
      await session.start();
      if (attempt !== generation.current || current.current !== session) {
        await session.stop();
        return;
      }
      await registrar.register();
    } catch {
      if (attempt === generation.current) {
        current.current = null;
        setPhase('failed');
      }
      if (agent) await agent.stop().catch(() => {});
    }
  }

  return (
    <AppLayout title={t('rtc.title')}>
      <Head title={t('rtc.title')} />
      <div className="nx-page-header"><h1 className="nx-page-title">{t('rtc.title')}</h1></div>
      <div className="max-w-lg p-6">
        {extensions.length === 0 ? <p>{t('rtc.no_extension')}</p> : (
          <form className="nx-card p-6 space-y-4" onSubmit={register}>
            <label className="nx-label">
              {t('rtc.extension')}
              <select className="nx-input" value={extension} disabled={connected} onChange={event => setExtension(event.target.value)}>
                {extensions.map(item => <option key={item.id} value={item.id}>{item.number}</option>)}
              </select>
            </label>
            {!connected && (
              <label className="nx-label">
                {t('rtc.sip_password')}
                <input className="nx-input" type="password" autoComplete="off" value={password} required
                  onChange={event => setPassword(event.target.value)} />
              </label>
            )}
            {phase !== 'idle' && <p role={phase === 'failed' ? 'alert' : 'status'} className="text-sm text-nx-secondary">{t('rtc.'+phase)}</p>}
            {connected
              ? <button className="nx-btn-secondary" type="button" onClick={stop}>{t('rtc.disconnect')}</button>
              : <button className="nx-btn-primary" type="submit">{t('rtc.connect')}</button>}
          </form>
        )}
      </div>
    </AppLayout>
  );
}
