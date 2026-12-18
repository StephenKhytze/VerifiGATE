import {
    Contact,
    LayoutGrid,
    List,
    Presentation,
    User,
    Users,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { Viewer } from '@/types/reports';

export type ReportsNavItem = {
    title: string;
    icon: LucideIcon;
    href?: string;
    /** Hidden from accounts that do not have this permission key (any match if array). */
    permission?: string | string[];
};
export type ReportsNavGroup = { heading?: string; items: ReportsNavItem[] };

export const NAV: Record<Viewer['role'], ReportsNavGroup[]> = {
    faculty: [
        {
            items: [
                {
                    title: 'Dashboard',
                    icon: LayoutGrid,
                    href: '/dashboard/faculty',
                    permission: 'reports.faculty_dashboard',
                },
                {
                    title: 'View Classes',
                    icon: Presentation,
                    permission: 'classes.view',
                },
                {
                    title: 'Record List',
                    icon: List,
                    href: '/records',
                    permission: 'student_records.view',
                },
                {
                    title: 'Event Attendance',
                    icon: Users,
                    href: '/events/attendance',
                    permission: 'events.view',
                },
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
                    permission: 'reports.admin_dashboard',
                },
                {
                    title: 'School Logs',
                    icon: Presentation,
                    href: '/logs',
                    permission: 'gate.view_logs',
                },
                {
                    title: 'Record List',
                    icon: List,
                    href: '/records',
                    permission: 'student_records.view',
                },
            ],
        },
        {
            heading: 'Management',
            items: [
                {
                    title: 'Event',
                    icon: Users,
                    href: '/events',
                    permission: ['events.manage', 'events.mark_payment'],
                },
                {
                    title: 'Student',
                    icon: Contact,
                    permission: 'student_records.view',
                },
                {
                    title: 'Accounts',
                    icon: User,
                    href: '/accounts',
                    permission: 'accounts.view',
                },
            ],
        },
    ],
};
