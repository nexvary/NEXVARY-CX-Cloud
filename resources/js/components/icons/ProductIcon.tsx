import { forwardRef, useId, type SVGProps } from 'react';
import { artwork as designArtwork, palettes } from './design-artwork';
import { cxArtwork } from './cx-artwork';
import { brandMarks } from './design-brands';
import agents from './assets/agents.svg';
import contactCenter from './assets/contact-center.svg';
import crm from './assets/crm.svg';
import gateway from './assets/gateway.svg';
import recordings from './assets/recordings.svg';
import routing from './assets/routing.svg';
import telephony from './assets/telephony.svg';
import video from './assets/video.svg';
import voiceAi from './assets/voice-ai.svg';

const artwork = { ...designArtwork, ...cxArtwork };

const productIcons = {
    agents, contactCenter, crm, gateway, recordings, routing, telephony, video, voiceAi,
} as const;

const aliases = {
    billing: 'money', email: 'mail', messages: 'chat', reports: 'analytics',
    security: 'shield', server: 'service', developer: 'terminal',
} as const satisfies Record<string, keyof typeof artwork>;

export type ProductIconName = keyof typeof artwork | keyof typeof productIcons | keyof typeof aliases;

type ArtworkProps = SVGProps<SVGSVGElement> & {
    name: keyof typeof artwork;
    size?: number | string;
    label?: string;
    productName?: ProductIconName;
};

const ArtworkIcon = forwardRef<SVGSVGElement, ArtworkProps>(function ArtworkIcon(
    { name, size = 24, label, productName = name, className, ...props }, ref,
) {
    const id = useId();
    const [palette, housing, face, detail] = artwork[name];
    const [top, middle, shade, sheen, accent, ink] = palettes[palette];

    return (
        <svg {...props} ref={ref} width={size} height={size} viewBox="0 0 24 24" focusable="false"
            role={label ? 'img' : undefined} aria-label={label} aria-hidden={label ? undefined : true}
            className={className ? 'shrink-0 ' + className : 'shrink-0'} data-product-icon={productName}>
            <defs>
                <linearGradient id={id + '-housing'} x2="1" y2="1" gradientUnits="objectBoundingBox">
                    <stop stopColor={top} /><stop offset=".46" stopColor={middle} /><stop offset="1" stopColor={shade} />
                </linearGradient>
                <linearGradient id={id + '-face'} x2=".8" y2="1" gradientUnits="objectBoundingBox">
                    <stop stopColor={sheen} /><stop offset="1" stopColor={accent} />
                </linearGradient>
            </defs>
            <path d={housing} fill={'url(#' + id + '-housing)'} fillRule="evenodd" stroke={ink} strokeWidth=".65" strokeLinejoin="round" />
            <path d={face} fill={'url(#' + id + '-face)'} fillRule="evenodd" stroke={ink} strokeWidth=".45" strokeLinejoin="round" />
            {detail && <path d={detail} fill="none" stroke={ink} strokeWidth="1.35" strokeLinecap="round" strokeLinejoin="round" />}
        </svg>
    );
});

function hasKey<T extends object>(obj: T, name: PropertyKey): name is keyof T {
    return Object.prototype.hasOwnProperty.call(obj, name);
}

export function ProductIcon({ name, size = 24, label, className }: {
    name: ProductIconName;
    size?: number;
    label?: string;
    className?: string;
}) {
    if (hasKey(productIcons, name)) {
        return <img src={productIcons[name]} alt={label ?? ''} width={size} height={size}
            className={className ? 'shrink-0 ' + className : 'shrink-0'} draggable={false} data-product-icon={name} />;
    }
    return <ArtworkIcon name={hasKey(aliases, name) ? aliases[name] : name} productName={name}
        size={size} label={label} className={className} />;
}

function action(name: keyof typeof artwork) {
    return forwardRef<SVGSVGElement, SVGProps<SVGSVGElement> & { size?: number | string }>(
        function ActionIcon(props, ref) {
            return <ArtworkIcon {...props} name={name} ref={ref} />;
        },
    );
}

export const Plus = action('add');
export const Edit = action('edit');
export const Edit2 = Edit;
export const Pencil = Edit;
export const Trash2 = action('delete');
export const Trash = Trash2;
export const Save = action('save');
export const Search = action('search');
export const Download = action('download');
export const Upload = action('upload');
export const RefreshCw = action('refresh');

export type SocialBrand = 'facebook' | 'github' | 'youtube' | 'x';

export function SocialIcon({ name }: { name: SocialBrand }) {
    const mark = brandMarks[`brand-${name}`];
    return <svg viewBox={mark.viewBox} width={18} height={18} focusable="false" aria-hidden="true"
        className="shrink-0" data-brand-icon={name}><path d={mark.path} fill={mark.color} /></svg>;
}
