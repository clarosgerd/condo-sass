import { createInertiaApp, router } from '@inertiajs/react';
import { toast } from 'sonner';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { syncPush } from '@/lib/push';
import { setupPwa } from '@/lib/pwa';

const appName = import.meta.env.VITE_APP_NAME || 'Condominios';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// J3: app instalable (service worker y pedido de instalación).
setupPwa();

// Push web: renueva el registro de este navegador, o lo corta si entró otra persona.
router.on('navigate', (event) => {
    void syncPush(event.detail.page.props.auth?.user?.id ?? null);
});

// Sin red, una visita no llega al servidor: avisarlo en vez de quedarse sin respuesta.
router.on('networkError', () => {
    toast.error(
        navigator.onLine
            ? 'No pudimos conectar con el servidor. Probá de nuevo en un momento.'
            : 'Sin conexión. Revisá el internet del teléfono y probá de nuevo.',
    );
});
