import { useEffect, useRef, useState, type FormEvent, type MouseEvent } from 'react';
import { Head } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import type { Invitation, Inviter, UserAgent, Web } from 'sip.js';
import { AudioCheck, LiveAudio } from './CallQuality';
import AppLayout from '@/layouts/AppLayout';

type Phase = 'idle' | 'connecting' | 'registered' | 'reconnecting' | 'disconnected' | 'failed';
interface Extension { id: string; number: string }
interface Grant { socket: string; address: string; ice_servers?: RTCIceServer[]; calls_enabled?: boolean; incoming_enabled?: boolean }
type CallPhase = 'idle' | 'ringing' | 'calling' | 'connected' | 'failed';

export default function BrowserRegistration({ extensions, callQuality = false }: { extensions: Extension[]; callQuality?: boolean }) {
  const { t, i18n } = useTranslation();
  const ar=i18n.language?.startsWith('ar');
  const [identities,setIdentities]=useState<{id:string;label:string;number:string}[]>([]);
  const [choice,selectIdentity]=useState('');
  const [privateCall,setPrivateCall]=useState(false);
  const [error,setIdentityError]=useState(false);
  async function fetchOptions(){
    try{
      const {data}=await axios.get('/rtc/v1/identities',{params:{line:extension}});
      setIdentities(data.items);
      setIdentityError(false);
    }catch{setIdentities([]);setIdentityError(true)}
  }
  const [extension, setExtension] = useState(extensions[0]?.id ?? '');
  const [password, setPassword] = useState('');
  const [phase, setPhase] = useState<Phase>('idle');
  const [callsEnabled, setCallsEnabled] = useState(false);
  const [number, setNumber] = useState('');
  const [callPhase, setCallPhase] = useState<CallPhase>('idle');
  const [peer, setPeer] = useState<RTCPeerConnection>();
  const [caller, setCaller] = useState('');
  const [muted, setMuted] = useState(false);
  const [held, setHeld] = useState(false);
  const [holding, setHolding] = useState(false);
  const [holdFailed, setHoldFailed] = useState(false);
  const [toneFailed, setToneFailed] = useState(false);
  const current = useRef<UserAgent | null>(null);
  const call = useRef<Inviter | Invitation | null>(null);
  const remoteAudio = useRef<HTMLAudioElement | null>(null);
  const generation = useRef(0);
  const reconnectTimer = useRef<number | undefined>(undefined);
  const connected = ['connecting', 'registered', 'reconnecting'].includes(phase);

  useEffect(() => () => {
    generation.current++;
    window.clearTimeout(reconnectTimer.current);
    void current.current?.stop().catch(() => {});
    current.current = null;
    call.current = null;
  }, []);

  function stop(event: MouseEvent<HTMLButtonElement>) {
    event.preventDefault();
    generation.current++;
    window.clearTimeout(reconnectTimer.current);
    const agent = current.current;
    current.current = null;
    clearCall();
    setIdentities([]);selectIdentity("");setPrivateCall(false);
    setPhase('idle');
    if (agent) void agent.stop().catch(() => {});
  }

  function clearCall() {
    call.current = null;
    setCallPhase('idle');
    setCaller('');
    setPeer(undefined);
    setMuted(false);
    setHeld(false);
    setHolding(false);
    setHoldFailed(false);
    setToneFailed(false);
    if (remoteAudio.current) remoteAudio.current.srcObject = null;
  }

  async function dial(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const agent = current.current;
    if (!agent || phase !== 'registered' || !callsEnabled || callPhase === 'calling' || call.current || !/^\+?[0-9]{1,20}$/.test(number)) return;
    setCallPhase('calling');
    const attempt = generation.current;
    try {
      const sip = await import('sip.js');
      if (generation.current !== attempt || current.current !== agent) return;
      let dialNumber=number;
      const extraHeaders:string[]=[];
      if(choice||privateCall){
        const body={number,line:extension,mode:'external',flexible:true,privacy:privateCall,identity:choice||'default'};
        const {data:first}=await axios.post('/rtc/v1/identity-review',body);
        if(!first.caller||first.target!==number||first.provider!=='Telnyx'||Boolean(first.privacy)!==privateCall||
          !window.confirm([first.extension,first.caller,first.target,first.label,first.provider,first.estimate,
            privateCall?(ar?'طلب خصوصية دون ضمان العرض':'Privacy requested, display unconfirmed'):(ar?'اتصال عادي':'Normal call')].join('\n'))){
          setCallPhase('idle');return;
        }
        const {data:checked}=await axios.post('/rtc/v1/identity-review',body);
        if(current.current!==agent||generation.current!==attempt||call.current||
          !/^[a-f0-9]{32}$/.test(checked.ticket)||!/^[a-f0-9-]{36}$/.test(checked.route)||
          !/^\+?[1-9][0-9]{6,14}$/.test(checked.dial)||checked.dial.replace(/^\+/,'')!==number.replace(/^\+/,'')||
          JSON.stringify({...first,ticket:null})!==JSON.stringify({...checked,ticket:null}))throw new Error('Review changed');
        dialNumber=checked.dial;
        extraHeaders.push('X-Nexvary-Selection: '+checked.ticket);
        if(privateCall)extraHeaders.push('X-Nexvary-Privacy: id','X-Nexvary-Route: '+checked.route);
      }
      const address = sip.UserAgent.makeURI('sip:'+dialNumber+'@'+agent.configuration.uri.host);
      if (!address) throw new Error('Invalid SIP destination');
      const invite = new sip.Inviter(agent, address, {
        extraHeaders,
        sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } },
      });
      watchCall(invite, sip);
      await invite.invite({ requestDelegate: {
        onReject: () => {
          if (generation.current === attempt) setCallPhase('failed');
        },
      } });
    } catch {
      if (generation.current !== attempt) return;
      clearCall();
      setCallPhase('failed');
    }
  }

  function watchCall(active: Inviter | Invitation, sip: typeof import('sip.js')) {
    call.current = active;
    active.stateChange.addListener(state => {
      if (call.current !== active) return;
      if (state === sip.SessionState.Established) {
        const handler = active.sessionDescriptionHandler as Web.SessionDescriptionHandler | undefined;
        if (remoteAudio.current && handler?.remoteMediaStream) remoteAudio.current.srcObject = handler.remoteMediaStream;
        if (callQuality) setPeer(handler?.peerConnection);
        setCallPhase('connected');
      }
      if (state === sip.SessionState.Terminated) clearCall();
    });
  }

  async function answer() {
    const active = call.current;
    if (!active || !('accept' in active) || callPhase !== 'ringing') return;
    setCallPhase('calling');
    try {
      await active.accept({
        sessionDescriptionHandlerOptions: { constraints: { audio: true, video: false } },
      });
    } catch {
      if (call.current === active) {
        clearCall();
        setCallPhase('failed');
      }
    }
  }

  function toggleMute() {
    const handler = call.current?.sessionDescriptionHandler as Web.SessionDescriptionHandler | undefined;
    const tracks = handler?.localMediaStream?.getAudioTracks() ?? [];
    if (!tracks.length) return;
    const next = !muted;
    for (const track of tracks) track.enabled = !next && !held;
    setMuted(next);
  }

  async function toggleHold() {
    const active = call.current;
    if (!active || active.state !== 'Established' || holding) return;
    const next = !held;
    const options = active.sessionDescriptionHandlerOptionsReInvite as Web.SessionDescriptionHandlerOptions;
    active.sessionDescriptionHandlerOptionsReInvite = { ...options, hold: next } as Web.SessionDescriptionHandlerOptions;
    setHolding(true);
    setHoldFailed(false);

    const reject = () => {
      if (call.current !== active) return;
      active.sessionDescriptionHandlerOptionsReInvite = options;
      setHolding(false);
      setHoldFailed(true);
    };
    try {
      await active.invite({ requestDelegate: {
        onAccept: () => {
          if (call.current !== active) return;
          const handler = active.sessionDescriptionHandler as Web.SessionDescriptionHandler | undefined;
          for (const track of handler?.localMediaStream.getAudioTracks() ?? []) track.enabled = !next && !muted;
          for (const track of handler?.remoteMediaStream.getAudioTracks() ?? []) track.enabled = !next;
          setHeld(next);
          setHolding(false);
        },
        onReject: reject,
        onRedirect: reject,
      } });
    } catch {
      reject();
    }
  }

  function sendTone(digit: string) {
    const handler = call.current?.sessionDescriptionHandler as Web.SessionDescriptionHandler | undefined;
    setToneFailed(!handler?.sendDtmf(digit));
  }

  async function hangup(event: MouseEvent<HTMLButtonElement>) {
    event.preventDefault();
    const active = call.current;
    if (!active) return;
    try {
      if (active.state === 'Established') await active.bye();
      else if ('reject' in active) await active.reject();
      else if (active.state === 'Establishing') await active.cancel();
    } catch {
      clearCall();
      setCallPhase('failed');
    }
  }

  function register(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (connected || !extension || !password) return;
    void startRegistration(extension, password, false);
    setPassword('');
  }

  async function startRegistration(extensionId: string, credential: string, retrying: boolean) {
    const attempt = ++generation.current;
    setPhase(retrying ? 'reconnecting' : 'connecting');

    let agent: UserAgent | null = null;
    let registeredAt: number | undefined;
    try {
      const [{ data }, sip] = await Promise.all([
        axios.post<Grant>('/rtc/registration', { extension_id: extensionId }),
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
          onInvite: invitation => {
            if (attempt !== generation.current || current.current !== session || data.incoming_enabled !== true || call.current) {
              void invitation.reject({ statusCode: 486 }).catch(() => {});
              return;
            }
            watchCall(invitation, sip);
            setCaller(invitation.remoteIdentity.uri.user ?? '');
            setCallPhase('ringing');
          },
          onDisconnect: () => {
            if (attempt !== generation.current || current.current !== session) return;
            current.current = null;
            clearCall();
            void session.stop().catch(() => {});
            const stable = registeredAt !== undefined && Date.now() - registeredAt >= 15000;
            if (registeredAt === undefined || (retrying && !stable)) {
              setPhase('disconnected');
              return;
            }
            setPhase('reconnecting');
            reconnectTimer.current = window.setTimeout(() => {
              if (attempt === generation.current) void startRegistration(extensionId, credential, true);
            }, 1400);
          },
        },
      });
      agent = session;
      current.current = session;
      setCallsEnabled(data.calls_enabled === true);
      const registrar = new sip.Registerer(session, { expires: 120 });
      registrar.stateChange.addListener(state => {
        if (attempt !== generation.current || current.current !== session) return;
        if (state === sip.RegistererState.Registered) {
          registeredAt = Date.now();
          setPhase('registered');
        }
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
      <div className="max-w-lg space-y-4 p-6">
        {callQuality && extensions.length > 0 && callPhase === 'idle' && <AudioCheck />}
        {peer && callPhase === 'connected' && !held && !muted && <LiveAudio peer={peer} />}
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
        {callsEnabled && phase === 'registered' && (
          <form className="nx-card p-6 space-y-4" onSubmit={dial}>
            <label className="nx-label">
              {t('rtc.number')}
              <input className="nx-input" type="tel" inputMode="tel" required maxLength={21} value={number}
                disabled={callPhase !== 'idle' && callPhase !== 'failed'} onChange={event => setNumber(event.target.value)} />
            </label>
            {['idle','failed'].includes(callPhase)&&<div className="space-y-2">
              <label className="nx-label">{ar?'هوية المتصل':'Caller ID'}
                <select className="nx-input" value={choice} onChange={e=>selectIdentity(e.target.value)}>
                  <option value="">{ar?'إعداد البوابة':'Gateway setting'}</option>
                  <option value="default">{ar?'الافتراضي المعتمد':'Authorized default'}</option>
                  <option value="company">{ar?'الشركة':'Company'}</option><option value="extension">{ar?'الامتداد':'Extension'}</option>
                  <option value="route">{ar?'حسب المسار':'By route'}</option>
                  {identities.map(x=><option key={x.id} value={x.id}>{x.label} · {x.number}</option>)}
                </select>
              </label>
              <button type="button" className="nx-btn-secondary" onClick={fetchOptions}>{ar?'تحميل الأرقام المصرح بها':'Load authorized numbers'}</button>
              <label><input type="checkbox" checked={privateCall} onChange={e=>setPrivateCall(e.target.checked)}/> {ar?'طلب إخفاء الرقم':'Request privacy'}</label>
              {error&&<p role="alert">{ar?'تعذر تحميل الأرقام':'Unable to load numbers'}</p>}
            </div>}
            <audio ref={remoteAudio} autoPlay aria-label={t('rtc.remote_audio')} />
            {callPhase !== 'idle' && <p role={callPhase === 'failed' ? 'alert' : 'status'} className="text-sm text-nx-secondary">{t('rtc.call_'+callPhase)}</p>}
            {callPhase === 'ringing' && (
              <>
                {caller && <p dir="auto">{caller}</p>}
                <button type="button" className="nx-btn-primary" onClick={answer}>{t('rtc.answer')}</button>
                <button type="button" className="nx-btn-secondary" onClick={hangup}>{t('rtc.decline')}</button>
              </>
            )}
            {callPhase === 'connected' && (
              <>
                <button type="button" className="nx-btn-secondary" aria-pressed={muted} disabled={holding} onClick={toggleMute}>
                  {t('rtc.mute')}
                </button>
                <button type="button" className="nx-btn-secondary" aria-pressed={held} disabled={holding} onClick={toggleHold}>
                  {t('rtc.hold')}
                </button>
                {holdFailed && <p role="alert" className="text-sm text-nx-secondary">{t('rtc.hold_failed')}</p>}
                <fieldset className="grid grid-cols-3 gap-2" disabled={held || holding}>
                  <legend>{t('rtc.keypad')}</legend>
                  {'123456789*0#'.split('').map(digit => (
                    <button key={digit} type="button" className="nx-btn-secondary" onClick={() => sendTone(digit)}>
                      {digit}
                    </button>
                  ))}
                </fieldset>
                {toneFailed && <p role="alert" className="text-sm text-nx-secondary">{t('rtc.tone_failed')}</p>}
              </>
            )}
            {callPhase === 'calling' || callPhase === 'connected'
              ? <button type="button" className="nx-btn-secondary" onClick={hangup}>{t('rtc.hangup')}</button>
              : callPhase !== 'ringing' && <button type="submit" className="nx-btn-primary">{t('rtc.dial')}</button>}
          </form>
        )}
      </div>
    </AppLayout>
  );
}
