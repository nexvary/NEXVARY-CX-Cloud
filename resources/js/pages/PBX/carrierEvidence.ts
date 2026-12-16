export type Evidence = {
    historical?:boolean; started?:number; call_id:string; gateway:string; destination?:string; privacy:boolean; admitted_at?:number;
    sip?:{code:number}; actual?:string; local_amount?:string; local_currency?:string;
    carrier?:{status:string;differences:string[];reference?:string;cost?:string;currency?:string}|null;
    verification?:{events:{state:string;source:string;at:number}[];display:string};
};

const uuid = (s:string)=>/^[\da-f]{8}-(?:[\da-f]{4}-){3}[\da-f]{12}$/i.test(s)?s:'NOT_OBSERVED';
export function report(d:Evidence) {
    const wire = d.verification?.events.some(e=>e.source==='wire' && e.state==='OUTBOUND_HEADER_VERIFIED');
    const code = d.sip?.code;
    const timestamp=d.historical?d.started:d.admitted_at;
    return {
        utc:timestamp && Number.isInteger(timestamp) && timestamp>0 && timestamp<4102444800
            ? new Date(timestamp*1000).toISOString() : 'NOT_OBSERVED',
        reference:uuid(d.call_id), gateway:uuid(d.gateway), origin:'REDACTED',
        destination:d.destination && /^••••[0-9]{3}$/.test(d.destination)?d.destination:'REDACTED',
        privacy:d.historical&&!d.privacy?'NO_PRIVATE_ADMISSION_EVIDENCE':d.privacy?'REQUEST_APPROVED':'NORMAL', providerReference:d.carrier?.status==='EXACT_MATCH'&&/^[a-f0-9]{16}$/.test(d.carrier.reference??'')?'digest-'+d.carrier.reference:'NOT_OBSERVED',
        headers:wire?'SIPp lab only - PAI and Privacy id':'NOT_OBSERVED',
        lastBridgeStatus:code && Number.isInteger(code) && code>=100 && code<700?String(code):'NOT_OBSERVED',
        display:['RECIPIENT_PRIVATE','RECIPIENT_ANONYMOUS','ORIGINAL_NUMBER_DISPLAYED','DIFFERENT_NUMBER_DISPLAYED'].find(x=>d.verification?.display===x)??'INCONCLUSIVE',
        missing:'Provider disposition and next-hop trace',
        question:'Please confirm ingress Privacy and asserted identity, applicable ANI overrides, destination restrictions and downstream presentation instructions.'
    };
}

export function exportText(d:Evidence, format:'csv'|'json') {
    const data=report(d);
    if(format==='json') return JSON.stringify(data,null,2);
    const quote=(s:string)=>'"'+(/^[\s\p{Cc}]*[=+@-]/u.test(s)?"'":'')+s.replaceAll('"','""')+'"';
    return [Object.keys(data),Object.values(data)].map(row=>row.map(quote).join(',')).join('\r\n');
}

// Positive integers in seconds, count and millionths of one currency. Round up per call.
export function ceiling(values:string[]) {
    if(values.length!==7 || !values.every(v=>/^\d{1,9}$/.test(v))) return null;
    const [count,duration,minimum,increment,rate,setup,budget]=values.map(Number);
    if(!count || !duration || !increment || !rate || !budget || count>100 || duration>86400) return null;
    const billed=Math.ceil(Math.max(duration,minimum)/increment)*increment;
    const numerator=billed*rate;
    if(!Number.isSafeInteger(numerator)) return null;
    const total=(Math.ceil(numerator/60)+setup)*count;
    return Number.isSafeInteger(total)?{billed,total,over:total>budget}:null;
}
