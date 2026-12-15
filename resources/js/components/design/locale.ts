// Public builds use CX's own language policy. Authorized builds resolve the
// same two functions from the pinned Design package in vite.config.ts.
export const asLocale = (value: string): 'ar' | 'en' => /^ar(?:-|$)/i.test(value) ? 'ar' : 'en';
export const direction = (language: 'ar' | 'en') => language === 'ar' ? 'rtl' : 'ltr';
