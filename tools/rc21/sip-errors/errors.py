"""SIP interoperability fixture. All three sockets are in a network-none namespace."""
import socket, time, select, re, sys
from pathlib import Path
import xml.etree.ElementTree as ET
from urllib.parse import unquote

codes=[400,401,403,404,407,408,480,484,486,487,488,500,502,503,504,600,603]
def check(ok,msg):
    if not ok: raise ValueError(msg)
check([p.name for p in Path('/sys/class/net').iterdir()]==['lo'],'loopback only')
if len(sys.argv)>1:
    found=set()
    for path in Path('/fixture/receipts').rglob('*.xml'):
        v=ET.parse(path).find('variables')
        trace=v.findtext('lab_review_id','')
        if not re.fullmatch('[a-f0-9]{32}',trace):continue
        code=int(trace,16)
        cause=v.findtext('hangup_cause','')
        result=unquote(v.findtext('last_bridge_proto_specific_hangup_cause',''))
        check(code in codes and code not in found and re.fullmatch('[A-Z_0-9]+',cause),'ambiguous CDR')
        check(int(v.findtext('billsec','-1'))==0,'unexpected billing')
        check(result==f'sip:{code}', 'CDR result mismatch')
        found.add(code)
        print('cdr',code,cause,result if re.fullmatch('sip:[0-9]{3}',result) else 'unavailable')
    check(set(codes)==found,'incomplete XML CDR coverage '+str(len(found)))
    sys.exit()
ip='127.0.0.1'
def endpoint(port):
    sock=socket.socket(socket.AF_INET,socket.SOCK_DGRAM)
    sock.bind((ip,port))
    return sock
uac,uas=endpoint(5062),endpoint(5090)
def fields(msg):
    return {l.split(':',1)[0].lower():l.split(':',1)[1].strip() for l in msg.split('\r\n\r\n')[0].split('\r\n')[1:] if ':' in l}
def send(sock,addr,lines,body=''):
    check(addr[0]==ip,'non-local peer')
    sock.sendto(('\r\n'.join(lines+[f'Content-Length: {len(body)}','',''])+body).encode(),addr)
for code in codes:
    uri='sip:+201000000000@127.0.0.1:5080'
    call=f'case{code}@lab.invalid'
    via=f'Via: SIP/2.0/UDP 127.0.0.1:5062;branch=z9hG4bKcase{code}'
    fr=f'From: <sip:1001@lab.invalid>;tag=lab{code}'
    body='v=0\r\no=lab 1 1 IN IP4 127.0.0.1\r\ns=local\r\nc=IN IP4 127.0.0.1\r\nt=0 0\r\nm=audio 8100 RTP/AVP 0\r\na=rtpmap:0 PCMU/8000\r\n'
    send(uac,(ip,5080),[f'INVITE {uri} SIP/2.0',via,fr,f'To: <{uri}>','Max-Forwards: 20',f'Call-ID: {call}','CSeq: 1 INVITE','Contact: <sip:1001@127.0.0.1:5062>','Privacy: id','X-Nexvary-Privacy: id',f'X-Nexvary-Review: {code:032x}','Content-Type: application/sdp'],body)
    deadline=time.monotonic()+10
    leg=None
    provisional=set()
    final=None
    while time.monotonic()<deadline and final is None:
        for sock in select.select([uac,uas],[],[],.1)[0]:
            raw,peer=sock.recvfrom(65535)
            msg=raw.decode()
            h=fields(msg)
            if sock is uas and msg.startswith('INVITE '):
                check(leg is None or leg==h['call-id'],'second attempt')
                leg=h['call-id']
                check(h.get('privacy')=='id','privacy lost')
                check(not any(key in h for key in ('x-nexvary-review','x-nexvary-route','x-nexvary-privacy','p-preferred-identity','remote-party-id')), 'private header forwarded')
                if code==486:
                    for early in (100,180,183):
                        send(uas,peer,[f'SIP/2.0 {early} Progress','Via: '+h['via'],'From: '+h['from'],'To: '+h['to']+';tag=mock','Call-ID: '+leg,'CSeq: '+h['cseq'],'Contact: <sip:fixture@127.0.0.1:5090>'])
                        time.sleep(.15)
                send(uas,peer,[f'SIP/2.0 {code} Synthetic','Via: '+h['via'],'From: '+h['from'],'To: '+h['to']+';tag=mock','Call-ID: '+leg,'CSeq: '+h['cseq']])
            if sock is uac and msg.startswith('SIP/2.0 ') and h.get('call-id')==call:
                status=int(msg.split()[1])
                if status<200:
                    provisional.add(status)
                if status>=200:
                    check(status>=400 and leg is not None,'unexpected admission')
                    send(uac,peer,[f'ACK {uri} SIP/2.0',via,fr,'To: '+h['to'],f'Call-ID: {call}','CSeq: 1 ACK','Max-Forwards: 20'])
                    final=status
    check(final is not None,'timeout '+str(code))
    print('provider',code,'caller',final,'provisional',sorted(provisional),flush=True)
    check(final==code,'terminal mismatch')
    time.sleep(.25)
