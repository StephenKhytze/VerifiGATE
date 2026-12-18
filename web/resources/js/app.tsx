import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import ReportsLayout from '@/layouts/reports-layout';
import LoginLayout from '@/layouts/auth/login-layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        // Maps each Inertia page path (resources/js/pages/<name>.tsx) to its persistent shell layout.
        // Pages inside ReportsLayout share the left sidebar (see components/reports/nav.ts).
        switch (true) {
            case name === 'welcome':
                return null;
            case name === 'auth/login' || name === 'auth/change-password':
                return LoginLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name === 'reports/print':
                return null;
            case name.startsWith('reports/'):
                return ReportsLayout;
            case name.startsWith('accounts/'):
                return ReportsLayout;
            case name.startsWith('school-logs/'):
                return ReportsLayout;
            case name.startsWith('events/'):
                return ReportsLayout;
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
