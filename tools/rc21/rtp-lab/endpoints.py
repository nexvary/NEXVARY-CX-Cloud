"""Two local SIPp endpoints driving real, independently identifiable RTP streams."""
import audioop
from pathlib import Path
import math, socket, struct, subprocess, time, re, sys, wave, selectors

def require(test, detail):
    if not test: raise ValueError(detail)

def tone(samples, expected, other):
    def power(freq):
        x=sum(v*math.cos(2*math.pi*freq*i/8000) for i,v in enumerate(samples))
        y=sum(v*math.sin(2*math.pi*freq*i/8000) for i,v in enumerate(samples))
        return math.hypot(x,y)/len(samples)
    return power(expected)>1000 and power(expected)>5*power(other)

def verify(path):
    with wave.open(path,'rb') as stream:
        require((stream.getnchannels(),stream.getframerate(),stream.getsampwidth())==(2,8000,2),'stereo format')
        samples=memoryview(stream.readframes(stream.getnframes())).cast('h')
        require(4 < len(samples)/16000 < 10, 'duration')
        for channel,f0,f1 in [(0,440,660),(1,660,440)]:
            track=samples[channel::2]
            n=sum(tone(track[i:i+800],f0,f1) for i in range(0,len(track)-799,800))
            require(n>=32, f'channel {channel} lost signal ({n})')
            print('capture',channel,f0,'Hz windows',n)
    return

if sys.argv[1]=='verify':
    verify(sys.argv[2])
    sys.exit()

require(sorted(p.name for p in Path('/sys/class/net').iterdir())==['lo'],'loopback required')
mode=sys.argv[1]
codec=int(sys.argv[2])
require(mode in ('outbound','internal') and codec in [0,8],'scenario')
encode,decode=(audioop.lin2ulaw,audioop.ulaw2lin) if not codec else (audioop.lin2alaw,audioop.alaw2lin)
names=['uac','uas']
frequencies=[440,660]
sockets=[]
class Endpoint:
    def __init__(self,index):
        self.sock=socket.socket(socket.AF_INET,socket.SOCK_DGRAM)
        self.port=8100+1000*index
        self.sock.bind(('127.0.0.1',self.port))
        self.sock.setblocking(False)
        self.index=index
        self.valid=0
        self.seq=[]
        self.jitter=0
        self.last=None
        self.log=Path('/tmp/'+names[index]+'-messages.log')
        xml=subprocess.run(['sipp','-sd',names[index]],capture_output=True,text=True)
        src=xml.stdout+xml.stderr
        require('<scenario' in src,'SIPp sample')
        src=src.replace('[media_port]',str(self.port))
        src=re.sub('RTP/AVP [0-9 ]+','RTP/AVP '+str(codec),src)
        src=src.replace('0 PCMU/8000','8 PCMA/8000') if codec else src
        if mode=='outbound' and not index:
            src=src.replace('CSeq: 1 INVITE','CSeq: 1 INVITE\n      Privacy: id\n      X-Nexvary-Privacy: id')
        Path('/tmp/'+names[index]+'.xml').write_text(src)
    def start(self):
        args=[] if self.index else ['127.0.0.1:5080','-s','+201000000000' if mode=='outbound' else '1010','-d','6000','-cid_str',f'{mode}{codec}-%u-%p@%s']
        self.p=subprocess.Popen(['sipp',*args,'-sf','/tmp/'+names[self.index]+'.xml','-i','127.0.0.1','-p',str([5062,5090][self.index]),'-mi','127.0.0.1','-mp',str(self.port+200),'-m','1','-timeout','18','-trace_msg','-message_file',str(self.log),'-nostdin'],stdout=subprocess.DEVNULL)
    def remote(self):
        if not self.log.exists():return None
        ports=re.findall(r'm=audio (\d+) RTP/AVP',self.log.read_text(errors='replace'))
        return next((int(p) for p in ports if int(p) not in (8100,9100)),None)
    def send(self,num):
        samples=struct.pack('<160h',*(int(11000*math.sin(2*math.pi*frequencies[self.index]*(160*num+j)/8000)) for j in range(160)))
        pkt=struct.pack('!BBHII',128,codec,num,160*num,1000+self.index)+encode(samples,2)
        self.sock.sendto(pkt,('127.0.0.1',self.target))
    def receive(self):
        while True:
            try: data,_=self.sock.recvfrom(4096)
            except BlockingIOError:return
            if len(data)!=172 or data[1]&127!=codec:continue
            seq,ts=struct.unpack_from('!HI',data,2)
            transit=time.monotonic()*1000-ts/8
            if self.last is not None:self.jitter+=(abs(transit-self.last)-self.jitter)/16
            self.last=transit
            self.seq.append(seq)
            self.valid+=tone(struct.unpack('<160h',decode(data[12:],2)),frequencies[1-self.index],frequencies[self.index])
ends=[Endpoint(i) for i in range(2)]
ends[1].start()
time.sleep(1)
ends[0].start()
try:
    limit=time.monotonic()+3
    while not all(e.remote() for e in ends):
        require(time.monotonic()<limit,'missing negotiated ports')
        time.sleep(.02)
    for e in ends:e.target=e.remote()
    start=time.monotonic()
    for i in range(240):
        while time.monotonic()<start+.02*i:
            for e in ends:e.receive()
            time.sleep(.001)
        for e in ends:e.send(i)
        for e in ends:e.receive()
    deadline=time.monotonic()+20
    while any(e.p.poll() is None for e in ends) and time.monotonic()<deadline:
        for e in ends:e.receive()
        time.sleep(.002)
    for e in ends:
        require(e.p.poll()==0,'SIPp failed '+str(e.index))
        e.receive()
        trace=e.log.read_text(errors='replace')
        invites=re.findall(r'(?m)^INVITE sip:([^@ ]+)@([^ ;\r\n]+)',trace)
        target='+201000000000' if mode=='outbound' else '1010'
        if e.index:
            require(set(invites)=={(target,'127.0.0.1:5090')},'unexpected gateway Request-URI')
        require(re.search(r'(?m)^BYE sip:',trace) and re.search(r'(?im)^CSeq:\s*\d+\s+BYE',trace),
                'missing BYE on call leg')
        require(e.valid>=210, f'RTP tone degraded {e.index} {e.valid}')
        lost=sum((b-a-1)%65536 for a,b in zip(e.seq,e.seq[1:]))
        require(lost<5,'unexpected sequence loss')
        print(mode,codec,e.index,'packets',len(e.seq),'matched',e.valid,'sequence gaps',lost,'end jitter ms',round(e.jitter,2))
finally:
    for e in ends:
        if e.p.poll() is None:e.p.terminate()
