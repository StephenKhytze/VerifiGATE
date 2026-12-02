import { usePage } from '@inertiajs/react';
import type { Auth } from '@/types/auth';

/** True when the signed-in account has the permission key, e.g. can('accounts.edit'). */
export function useCan(): (permission: string) => boolean {
    const { auth } = usePage<{ auth: Auth }>().props;

    return (permission) => auth.permissions.includes(permission);
}
