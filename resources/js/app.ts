import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('Admin/'):
                return null; // Admin pages wrap themselves in AdminLayout.
            case name.startsWith('Support/'):
            case name.startsWith('Vendor/'):
                return null; // Workspace pages provide their own AppLayout.
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name === 'Dashboard' ||
                name.startsWith('Requests/') ||
                name.startsWith('Stock/'):
                return AppLayout;
            default:
                return SiteLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// Keep server-owned metadata synchronized on Inertia visits and history navigation.
type Seo = {
    title: string;
    description: string;
    canonical: string | null;
    robots: string;
    structuredData: Record<string, unknown> | unknown[];
};
router.on('navigate', (event) => {
    const seo = event.detail.page.props.seo as Seo | undefined;
    if (!seo) return;
    const update = () => {
        document.title = seo.title;
        for (const [name, value] of [
            ['description', seo.description],
            ['robots', seo.robots],
        ]) {
            document.head
                .querySelectorAll('meta[name="' + name + '"]')
                .forEach((el) => el.remove());
            if (value) {
                const el = document.createElement('meta');
                el.name = name;
                el.content = value;
                document.head.append(el);
            }
        }
        document.head
            .querySelectorAll(
                'link[rel="canonical"], script[data-chipaxia-seo]',
            )
            .forEach((el) => el.remove());
        if (seo.canonical) {
            const link = document.createElement('link');
            link.rel = 'canonical';
            link.href = seo.canonical;
            document.head.append(link);
        }
        if (Object.keys(seo.structuredData || {}).length) {
            const script = document.createElement('script');
            script.type = 'application/ld+json';
            script.setAttribute('data-chipaxia-seo', '');
            script.textContent = JSON.stringify(seo.structuredData);
            document.head.append(script);
        }
    };
    requestAnimationFrame(update);
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
