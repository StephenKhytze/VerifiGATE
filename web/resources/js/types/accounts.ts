export type AccountType = 'admin' | 'faculty' | 'guard';

export type AccountSortKey = 'owner' | 'username' | 'type' | 'newest';

export type AccountRow = {
    id: number;
    username: string | null;
    owner: string;
    owner_id: number | null;
    account_type: AccountType;
    is_active: boolean;
    is_self: boolean;
};

export type PageMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

export type AccountFilters = {
    search: string;
    type: AccountType | null;
    sort: AccountSortKey;
};

export type Option = { value: string; label: string };

export type AccountsOptions = { types: Option[]; sorts: Option[] };

export type AccountsQuery = {
    search?: string;
    type?: string;
    sort?: string;
    page?: number;
};

export type PermissionItem = {
    key: string;
    label: string;
    description: string;
    granted: boolean;
    role_default: boolean;
    can_grant: boolean;
    locked: boolean;
};

export type PermissionSectionData = {
    key: string;
    label: string;
    permissions: PermissionItem[];
};

export type PermissionsState = {
    account: {
        id: number;
        username: string | null;
        owner: string;
        account_type: AccountType;
        account_type_label: string;
        is_self: boolean;
        is_active: boolean;
    };
    can_edit: boolean;
    sections: PermissionSectionData[];
};

export type OwnerOption = { id: number; name: string; employee_no: string };

export type Credentials = { username: string | null; password: string };

export type FormMode =
    | { kind: 'create' }
    | { kind: 'edit'; account: AccountRow }
    | null;

export type ConfirmKind = 'deactivate' | 'reactivate' | 'reset';

export type ConfirmState = { kind: ConfirmKind; account: AccountRow } | null;
