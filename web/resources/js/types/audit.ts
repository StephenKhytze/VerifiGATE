import type { Option } from '@/types/accounts';

export type AuditRow = {
    id: number;
    when: string;
    actor: string | null;
    action: string;
    action_label: string;
    subject: string | null;
    details: string[];
};

export type AuditFilters = { action: string | null; search: string };

export type AuditOptions = { actions: Option[] };

export type AuditQuery = { action?: string; search?: string; page?: number };
