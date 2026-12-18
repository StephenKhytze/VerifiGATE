import type { Option, PageMeta } from '@/types/accounts';

export type { Option, PageMeta };

export type GuardianRow = {
    id: number;
    name: string;
    last_name: string;
    first_name: string;
    middle_name: string | null;
    suffix: string | null;
    external_ref: string | null;
    mobile_hint: string | null;
    /** Only sent to accounts that can manage guardians. */
    mobile_number?: string | null;
    students: number;
    is_active: boolean;
};

export type GuardianFilters = {
    search: string;
    status: 'active' | 'inactive' | null;
    sort: 'name' | 'newest';
};

export type GuardiansOptions = { statuses: Option[]; sorts: Option[] };

export type GuardiansQuery = {
    search?: string;
    status?: string;
    sort?: string;
    page?: number;
};

export type GuardianFormMode =
    | { kind: 'create' }
    | { kind: 'edit'; guardian: GuardianRow }
    | null;

export type GuardianConfirmKind = 'deactivate' | 'reactivate';

export type GuardianConfirmState = {
    kind: GuardianConfirmKind;
    guardian: GuardianRow;
} | null;

export type StudentRow = {
    id: number;
    name: string;
    student_number: string;
    section: string | null;
    authorizations: number;
    max: number;
};

export type StudentFilters = { search: string; level: string | null };

export type StudentsOptions = { levels: Option[] };

export type StudentsQuery = { search?: string; level?: string; page?: number };

export type PanelStudent = {
    id: number;
    name: string;
    student_number: string;
    section: string | null;
};

export type AuthorizationRow = {
    id: number;
    guardian: string;
    relationship: string | null;
    assigned: boolean;
    guardian_active: boolean;
};

export type AuthorizationLimit = { used: number; max: number };

export type GuardianOption = { id: number; name: string };
