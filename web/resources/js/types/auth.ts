export type User = {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    account_type: 'admin' | 'faculty' | 'guard';
    avatar?: string;
    email_verified_at: string | null;
    must_change_password: boolean;
    deactivated_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
    permissions: string[];
};
