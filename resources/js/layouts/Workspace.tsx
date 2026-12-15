import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Columns2, Maximize2, Minimize2, Minus, X } from 'lucide-react';

type Panel = {path:string;label:string;x:number;y:number;w:number;h:number;mini:boolean;max:boolean};
const compact=()=>window.matchMedia('(max-width: 767px)').matches;
export function openPanel(path:string,label:string) {
    window.dispatchEvent(new CustomEvent('cx:window',{detail:{path,label}}));
}

// Mounted alongside Inertia so ordinary page changes do not unmount open tools.
export default function Workspace({scope}:{scope:string}) {
    const {i18n}=useTranslation();
    const ar=i18n.language==='ar';
    const [panels,set]=useState<Panel[]>([]);
    const [small,resize]=useState(compact);
    const drag=useRef<{path:string;dx:number;dy:number}|null>(null);
    const dirty=useRef(new Set<string>());
    const current=useRef(scope);
    const change=(path:string,patch:Partial<Panel>)=>set(old=>old.map(p=>p.path===path?{...p,...patch}:p));
    const focus=(path:string)=>set(old=>{
        const p=old.find(v=>v.path===path);
        return p?[...old.filter(v=>v!==p),{...p,mini:false}]:old;
    });
    useEffect(()=>{
        const show=(event:Event)=>{
            const {path,label}=(event as CustomEvent<{path:string;label:string}>).detail;
            if (!/^\/(pbx|call-center|rtc|billing|crm|sms|email|settings|admin)(\/[a-z0-9-]+)*$/.test(path)) return;
            set(old=>{
                const found=old.find(p=>p.path===path);
                const offset=(old.length%5)*32;
                const p=found??{path,label,x:15+offset,y:76+offset,w:Math.min(innerWidth*.74,940),h:Math.min(innerHeight*.68,740),max:false};
                return [...old.filter(p=>p.path!==path),{...p,mini:false}];
            });
        };
        const layout=()=>resize(compact());
        const leave=(e:Event)=>{
            if(panels.length && !window.confirm(ar?'تبديل المؤسسة يغلق نوافذ العمل. هل حفظت التغييرات؟':'Changing organization closes the workspace. Have you saved your changes?')) e.preventDefault();
        };
        const warn=(e:BeforeUnloadEvent)=>{if(dirty.current.size){e.preventDefault();e.returnValue='';}};
        const off=router.on('navigate',({detail})=>{
            const auth=detail.page.props.auth as { user?:{id:string};organization?:{id:string} }|undefined;
            const next=[auth?.user?.id,auth?.organization?.id].join('/');
            if(next!==current.current){current.current=next;dirty.current.clear();set([]);}
        });
        window.addEventListener('cx:window',show);
        window.addEventListener('cx:leave-tenant',leave);
        window.addEventListener('beforeunload',warn);
        window.addEventListener('resize',layout);
        return ()=>{off();window.removeEventListener('cx:window',show);window.removeEventListener('cx:leave-tenant',leave);window.removeEventListener('beforeunload',warn);window.removeEventListener('resize',layout);};
    },[ar,panels.length]);
    if(!panels.length) return null;
    const visible=panels.filter(p=>!p.mini);
    const tile=()=>{
        const cols=Math.ceil(Math.sqrt(panels.length)),rows=Math.ceil(panels.length/cols);
        const w=innerWidth/cols,h=(innerHeight-120)/rows;
        set(panels.map((p,i)=>({...p,mini:false,max:false,x:i%cols*w,y:68+Math.floor(i/cols)*h,w,h})));
    };
    return <>
        {[...panels].sort((a,b)=>a.path.localeCompare(b.path)).map(p=>{
            const i=panels.indexOf(p);
            const full=small||p.max;
            return <section key={p.path} data-window={p.path} aria-label={p.label}
                className="fixed flex flex-col overflow-hidden rounded-xl border border-nx bg-nx-base text-nx-primary shadow-2xl"
                style={{display:p.mini||(small&&p!==visible[visible.length-1])?'none':'flex',zIndex:80+i,
                    ...(full?{inset:'62px 0 48px'}:{left:Math.min(p.x,innerWidth-180),top:Math.min(p.y,innerHeight-105),width:p.w,height:p.h,
                    minWidth:270,minHeight:160,maxWidth:'100vw',maxHeight:'calc(100dvh - 112px)',resize:'both'})}}
                onPointerDown={()=>focus(p.path)}>
                <header className="flex items-center gap-3 border-b border-nx px-3 py-2">
                    <strong className="truncate flex-1 cursor-move touch-none" onPointerDown={e=>{
                        if(full)return;
                        drag.current={path:p.path,dx:e.clientX-p.x,dy:e.clientY-p.y};
                        e.currentTarget.setPointerCapture(e.pointerId);
                    }} onPointerMove={e=>{
                        const d=drag.current;
                        if(d?.path===p.path)change(p.path,{x:Math.max(0,Math.min(innerWidth-180,e.clientX-d.dx)),y:Math.max(62,Math.min(innerHeight-106,e.clientY-d.dy))});
                    }} onLostPointerCapture={()=>{drag.current=null;}}>{p.label}</strong>
                    <button aria-label={ar?'تصغير':'Minimize'} onClick={()=>change(p.path,{mini:true})}><Minus size={17}/></button>
                    {!small&&<button aria-label={ar?'تكبير أو استعادة':'Maximize or restore'} onClick={()=>change(p.path,{max:!p.max})}>{p.max?<Minimize2 size={17}/>:<Maximize2 size={17}/>}</button>}
                    <button aria-label={ar?'إغلاق':'Close'} onClick={()=>{
                        if((dirty.current.has(p.path)||p.path==='/rtc/browser')&&!window.confirm(ar?'قد تفقد التغييرات أو المكالمة. إغلاق؟':'Changes or a call may be lost. Close?'))return;
                        dirty.current.delete(p.path);set(old=>old.filter(v=>v.path!==p.path));
                    }}><X size={18}/></button>
                </header>
                <iframe name="cx-workspace" title={p.label} src={p.path} className="w-full min-h-0 flex-1 border-0" onLoad={e=>{
                    const doc=e.currentTarget.contentDocument;
                    doc?.addEventListener('input',()=>dirty.current.add(p.path));
                }}/>
            </section>;
        })}
        <nav data-window-bar className="fixed bottom-0 inset-x-0 z-[200] flex gap-2 p-1 overflow-x-auto bg-nx-base border-t border-nx">
            {!small&&<button className="nx-btn-secondary" onClick={tile} aria-label={ar?'تقسيم':'Tile'}><Columns2 size={18}/></button>}
            {panels.map(p=><button key={p.path} className={p.mini?'nx-btn-ghost':'nx-btn-secondary'} onClick={()=>focus(p.path)}>{p.label}</button>)}
        </nav>
    </>;
}
