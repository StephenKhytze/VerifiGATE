import '@fontsource/afacad/400.css';
import '@fontsource/afacad/500.css';
import '@fontsource/afacad/600.css';
import '@fontsource/afacad/700.css';
import { Link, router, usePage } from '@inertiajs/react';
import {
    CircleUser,
    Contact,
    LayoutGrid,
    List,
    LogOut,
    Presentation,
    User,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export type Viewer = {
    name: string;
    title: string;
    role: 'faculty' | 'admin';
};

export type SidebarNavItem = {
    title: string;
    icon: LucideIcon;
    href?: string;
};

export type SidebarNavGroup = {
    heading?: string;
    items: SidebarNavItem[];
};

const GREEN = '#2B8132';
const RED = '#C52F37';
const GRAY = '#737373';

const FONT = "'Afacad', ui-sans-serif, system-ui, sans-serif";
const ROW = 'flex h-14 w-full items-center gap-3 px-8 text-xl';

const DEFAULT_VIEWER: Viewer = {
    name: 'User',
    title: 'Administrator',
    role: 'admin',
};

const NAV: Record<Viewer['role'], SidebarNavGroup[]> = {
    faculty: [
        {
            items: [
                {
                    title: 'Dashboard',
                    icon: LayoutGrid,
                    href: '/dashboard/faculty',
                },
                { title: 'View Classes', icon: Presentation },
                { title: 'Record List', icon: List },
                { title: 'Event Attendance', icon: Users },
            ],
        },
    ],
    admin: [
        {
            items: [
                {
                    title: 'Dashboard',
                    icon: LayoutGrid,
                    href: '/dashboard/admin',
                },
                { 
                    title: 'School Logs', 
                    icon: Presentation,
                    href: '/logs'
                },
                { title: 'Record List', icon: List },
            ],
        },
        {
            heading: 'Management',
            items: [
                { title: 'Event', icon: Users },
                { title: 'Student', icon: Contact },
                { title: 'Accounts', icon: User, href: '/accounts' },
            ],
        },
    ],
};

type ReportsSidebarProps = {
    viewer?: Viewer;
    groups?: SidebarNavGroup[];
    logoutHref?: string;
};

export function ReportsSidebar({
    viewer: viewerProp,
    groups: groupsProp,
    logoutHref = '/logout',
}: ReportsSidebarProps) {
    const page = usePage<{ viewer?: Viewer }>();
    const viewer = viewerProp ?? page.props.viewer ?? DEFAULT_VIEWER;
    const path = page.url.split('?')[0];
    const groups = groupsProp ?? NAV[viewer.role];

    return (
        <aside
            className="sticky top-0 hidden h-screen w-64 shrink-0 flex-col bg-white text-black shadow-[6px_0_16px_rgba(0,0,0,0.08)] md:flex"
            style={{ fontFamily: FONT }}
        >
            <div className="px-8 pt-10 pb-8 text-4xl leading-none">
                <span className="font-light">Verifi</span>
                <span className="font-bold">GATE</span>
            </div>

            <nav className="flex-1 overflow-y-auto" aria-label="Main">
                {groups.map((group, index) => (
                    <div key={group.heading ?? index}>
                        {group.heading && (
                            <p className="px-8 pt-6 pb-2 text-2xl">
                                {group.heading}
                            </p>
                        )}
                        {group.items.map(({ title, icon: Icon, href }) =>
                            href ? (
                                <Link
                                    key={title}
                                    href={href}
                                    aria-current={
                                        path === href ? 'page' : undefined
                                    }
                                    className={ROW}
                                    style={
                                        path === href
                                            ? {
                                                  backgroundColor: GREEN,
                                                  color: '#fff',
                                              }
                                            : undefined
                                    }
                                >
                                    <Icon className="size-5" />
                                    {title}
                                </Link>
                            ) : (
                                <span
                                    key={title}
                                    aria-disabled="true"
                                    title="Coming soon"
                                    className={`${ROW} cursor-not-allowed text-neutral-400`}
                                >
                                    <Icon className="size-5" />
                                    {title}
                                </span>
                            ),
                        )}
                    </div>
                ))}
            </nav>

            <div className="border-t border-neutral-200">
                <div className="flex items-center gap-3 px-6 py-4">
                    <CircleUser
                        className="size-10 shrink-0"
                        strokeWidth={1.5}
                    />
                    <div className="min-w-0">
                        <div className="truncate text-lg leading-tight font-semibold">
                            {viewer.name}
                        </div>
                        <div
                            className="text-sm leading-tight"
                            style={{ color: GRAY }}
                        >
                            {viewer.title}
                        </div>
                    </div>
                </div>
                <div className="border-t border-neutral-200">
                    <Link
                        href={logoutHref}
                        method="post"
                        as="button"
                        onClick={() => router.flushAll()}
                        className={`${ROW} font-medium`}
                        style={{ color: RED }}
                    >
                        <LogOut className="size-5" />
                        Log Out
                    </Link>
                </div>
            </div>
        </aside>
    );
}

export default function ReportsSidebarLayout({
    children,
    viewer,
    groups,
    logoutHref,
}: ReportsSidebarProps & { children: ReactNode }) {
    return (
        <div
            className="flex min-h-screen bg-[#F2F2F2] text-black"
            style={{ fontFamily: FONT }}
        >
            <a
                href="#main"
                className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2"
            >
                Skip to content
            </a>

            <ReportsSidebar
                viewer={viewer}
                groups={groups}
                logoutHref={logoutHref}
            />

            <main
                id="main"
                tabIndex={-1}
                className="min-w-0 flex-1 px-4 py-6 outline-none md:px-6 lg:px-10"
            >
                {children}
            </main>
        </div>
    );
}
