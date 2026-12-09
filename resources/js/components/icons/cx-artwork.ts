import { palettes } from './design-artwork';

type Glyph = readonly [keyof typeof palettes, string, string, string?];

export const cxArtwork = {
    extension: ['violet', 'M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Z',
        'M6 5h12v5H6zm0 8h2v2H6zm5 0h2v2h-2zm5 0h2v2h-2zM6 17h2v2H6zm5 0h2v2h-2zm5 0h2v2h-2z', 'M9 7.5h6'],
    inbound: ['mint', 'M5 2h14a3 3 0 0 1 3 3v14a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V5a3 3 0 0 1 3-3Z',
        'M18 5h2v2l-6 6h4v2h-8V7h2v4zM4 15h3l2 4H4z', 'M5 18h4'],
    outbound: ['sky', 'M5 2h14a3 3 0 0 1 3 3v14a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V5a3 3 0 0 1 3-3Z',
        'M12 5h8v8h-2V9l-6 6-2-2 6-6h-4zM4 15h3l2 4H4z', 'M5 18h4'],
    queue: ['gold', 'M4 2h16a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Z',
        'M6 5h2v3H6zm4 0h8v3h-8zm-4 6h2v3H6zm4 0h8v3h-8zm-4 6h2v3H6zm4 0h8v3h-8z', 'M13 6.5h3m-3 6h3m-3 6h3'],
    ivr: ['violet', 'M12 1 23 6v12l-11 5-11-5V6Z',
        'M9 5h6v5H9zM4 15h6v4H4zm10 0h6v4h-6z', 'M12 10v3M7 15v-2h10v2'],
    invoice: ['gold', 'M5 2h14v20l-3-2-4 2-4-2-3 2z',
        'M8 5h8v4H8zm0 6h8v7H8z', 'M9.5 13h5m-5 3h3'],
    payment: ['mint', 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
        'M3 7h18v3H3zm2 6h6v4H5z', 'M15 16h4'],
    add: ['mint', 'M12 1a11 11 0 1 1 0 22 11 11 0 0 1 0-22Z', 'M10 5h4v5h5v4h-5v5h-4v-5H5v-4h5z'],
    edit: ['gold', 'm3 15 11-12a3 3 0 0 1 4 0l3 3a3 3 0 0 1 0 4L9 21l-7 1z',
        'm6 15 9-9 3 3-9 9-4 1z', 'm14 5 5 5'],
    delete: ['rose', 'M3 5h5l1-3h6l1 3h5v3h-2l-1 13H6L5 8H3z',
        'M7 9h10l-1 10H8z', 'M10 11v6m4-6v6'],
    save: ['sky', 'M3 2h14l4 4v15a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z',
        'M7 3h9v6H7zm0 10h10v7H7z', 'M13 4v3m-4 9h6'],
    refresh: ['sky', 'M12 1a11 11 0 1 1 0 22 11 11 0 0 1 0-22Z',
        'M17 7V4l4 5-5 3v-2a5 5 0 1 0 0 5l2 1a7.5 7.5 0 1 1-1-9Z'],
} as const satisfies Record<string, Glyph>;
