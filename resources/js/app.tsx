import { asLocale, direction } from '@nexvary/i18n';
import './bootstrap';
import Workspace from './layouts/Workspace';
import '../css/nexvary.css';

import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import i18n from './i18n';
import { I18nextProvider } from 'react-i18next';

function applyPageLocale(locale: unknown) {
    const language = asLocale(typeof locale === 'string' ? locale : 'en');
    document.documentElement.dir = direction(language);
    document.documentElement.lang = language;
    void i18n.changeLanguage(language);
}

router.on('navigate', ({ detail }) => applyPageLocale(detail.page.props.locale));

createInertiaApp({
    title: (title) => `${title} — NEXVARY CX Cloud`,
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob('./pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        applyPageLocale(props.initialPage.props.locale);

        const auth = props.initialPage.props.auth as {user?:{id:string};organization?:{id:string}}|undefined;
        root.render(
            <I18nextProvider i18n={i18n}>
                <App {...props} />
                {window.top===window && <Workspace scope={[auth?.user?.id,auth?.organization?.id].join('/')}/>}
            </I18nextProvider>,
        );
    },
    progress: {
        color: '#e02020',
    },
});
