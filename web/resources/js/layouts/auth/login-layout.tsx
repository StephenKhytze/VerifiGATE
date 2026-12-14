import '@fontsource/afacad/400.css';
import '@fontsource/afacad/500.css';
import '@fontsource/afacad/600.css';
import '@fontsource/afacad/700.css';
import type { ReactNode } from 'react';
import { GRAY } from '@/components/reports/colors';

const FONT = "'Afacad', ui-sans-serif, system-ui, sans-serif";
const VERSION = '0.0.0';

export default function LoginLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <div
            className="flex min-h-svh flex-col items-center bg-[#F2F2F2] px-4 py-8 text-black"
            style={{ fontFamily: FONT }}
        >
            <header className="flex flex-col items-center text-center">
                <div className="text-5xl leading-none">
                    <span className="font-light">Verifi</span>
                    <span className="font-bold">GATE</span>
                </div>
                <p className="mt-2 text-xs leading-snug">
                    <span className="block">
                        School Gate and Ticketless Event Verification
                    </span>
                    <span className="block">with Uniform Checker System</span>
                </p>
            </header>

            <main className="flex w-full flex-1 items-center justify-center py-8">
                <div className="w-full max-w-[30rem] rounded-2xl bg-white p-7 shadow-[0_8px_30px_rgba(0,0,0,0.08)] sm:p-8">
                    <h1 className="text-center text-3xl font-bold">{title}</h1>
                    {description && (
                        <p className="mt-2 text-center text-base text-neutral-500">
                            {description}
                        </p>
                    )}
                    <div className="mt-6">{children}</div>
                </div>
            </main>

            <footer className="text-sm" style={{ color: GRAY }}>
                VerifiGATE v{VERSION} © {new Date().getFullYear()}
            </footer>
        </div>
    );
}
