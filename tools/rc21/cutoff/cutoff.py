"""Real-time, network-none synthetic bridge. Sched_hangup uses whole seconds:
allow 1.10s around the budget and 1.10s for independent XML epoch rounding."""
import re, select, socket, struct, sys, time
from pathlib import Path
import xml.etree.ElementTree as ET
from urllib.parse import unquote

def require(ok, msg):
    if not ok:
        raise RuntimeError(msg)

require([x.name for x in Path('/sys/class/net').iterdir()]==['lo'], 'local only')
budget=6
if len(sys.argv)>1:
    rows=[ET.parse(x).find('variables') for x in Path('/fixture/receipts').rglob('*.xml')]
    require(len(rows)==1,'expected one A-leg')
    row=rows[0]
    require(row.findtext('lab_review_id')=='1'*32,'wrong dialog')
    get=lambda k:int(row.findtext(k,'-1'))
    start,answer,bridge,end,billed=map(get,['start_epoch','answer_epoch','bridge_epoch','end_epoch','billsec'])
    print('CDR', start,answer,bridge,end,billed,row.findtext('hangup_cause'))
    require(0<start<=answer<=end and start<=bridge<=end,'bridge clock')
    elapsed=float(Path('/fixture/media.txt').read_text())
    require(abs(min(billed,end-max(answer,bridge))-elapsed)<=1.10,'settlement mismatch')
    sys.exit()

def sock(port):
    s=socket.socket(socket.AF_INET,socket.SOCK_DGRAM)
    s.bind(('127.0.0.1',port))
    return s

def send(s,p,lines,body=''):
    require(p[0]=='127.0.0.1','nonlocal')
    if body:lines.append('Content-Type: application/sdp')
    s.sendto(('\r\n'.join(lines+[f'Content-Length: {len(body)}','',''])+body).encode(),p)

def sdp(port):
    return f'v=0\r\no=lab 1 1 IN IP4 127.0.0.1\r\ns=demo\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\nm=audio {port} RTP/AVP 0\r\na=rtpmap:0 PCMU/8000\r\n'

def target(msg):
    return ('127.0.0.1',int(re.search(r'm=audio (\d+) RTP/AVP',msg)[1]))

caller,carrier=sock(5062),sock(5090)
audio=[sock(8100),sock(9100)]
switch=('127.0.0.1',5080)
uri='sip:+201000000000@127.0.0.1:5080'
via='Via: SIP/2.0/UDP 127.0.0.1:5062;branch=z9hG4bKclock'
fr='From: <sip:1001@lab.invalid>;tag=clock'
call='budget@lab.invalid'
start=time.monotonic()
send(caller,switch,[f'INVITE {uri} SIP/2.0',via,fr,f'To: <{uri}>','Max-Forwards: 20',f'Call-ID: {call}','CSeq: 1 INVITE','Contact: <sip:1001@127.0.0.1:5062>','Privacy: id','X-Nexvary-Privacy: id','X-Nexvary-Review: '+'1'*32],sdp(8100))
targets={}
begin=None
stopped=set()
seen=set()
times=[[],[]]
seq=0
while time.monotonic()-start<budget+4 and len(stopped)<2:
    if begin and not stopped and time.monotonic()>=begin+seq*.02:
        for i,s in enumerate(audio):
            packet=struct.pack('!BBHII',128,0,seq,160*seq,1000+i)+bytes([40+i,169+i])*80
            s.sendto(packet,targets[i])
        seq+=1
    for s in select.select([caller,carrier,*audio],[],[],.003)[0]:
        data,peer=s.recvfrom(65535)
        if s in audio:
            if len(data)==172 and data[1]&127==0:times[audio.index(s)].append(time.monotonic())
            continue
        msg=data.decode()
        h={l.split(':',1)[0].lower():l.split(':',1)[1].strip() for l in msg.split('\r\n\r\n')[0].split('\r\n')[1:] if ':' in l}
        headers=['Via: '+h['via'],'From: '+h['from'],'To: '+h['to'],'Call-ID: '+h['call-id'],'CSeq: '+h['cseq']]
        if msg.startswith('BYE '):
            send(s,peer,['SIP/2.0 200 OK',*headers])
            stopped.add(s)
        elif s is carrier and msg.startswith('INVITE '):
            require(h.get('privacy')=='id' and 'x-nexvary-review' not in h,'privacy')
            targets[1]=target(msg)
            headers[2]+=';tag=clockb'
            headers.append('Contact: <sip:lab@127.0.0.1:5090>')
            send(s,peer,['SIP/2.0 183 Session Progress',*headers],sdp(9100))
            time.sleep(.25)
            send(s,peer,['SIP/2.0 200 OK',*headers],sdp(9100))
        elif s is caller and msg.startswith('SIP/2.0 '):
            code=int(msg.split()[1])
            seen.add(code)
            if code==200:
                targets[0]=target(msg)
                dest=re.search(r'<([^>]+)>',h['contact'])[1]
                send(s,peer,[f'ACK {dest} SIP/2.0',via+'ack',fr,'To: '+h['to'],'Call-ID: '+call,'CSeq: 1 ACK','Max-Forwards: 20'])
                if begin is None:begin=time.monotonic()
require(len(stopped)==2 and begin and 200 in seen,'missing scheduled BYE')
require(all(len(t)>150 for t in times),'one-way audio')
durations=[t[-1]-t[0]+.02 for t in times]
print('responses',sorted(seen),'BYEs',len(stopped),'RTP seconds',*[round(v,3) for v in durations],'elapsed',round(time.monotonic()-start,3))
require(abs(time.monotonic()-start-budget)<=1.1,'budget exceeded')
require(abs(durations[0]-durations[1])<.20,'media drift')
Path('/out/media.txt').write_text(str(min(durations)))
