import type { Credentials } from '@/types/accounts';

/** The one-time password a create or reset response carries, if any. */
export function readCredentials(props: unknown): Credentials | null {
    const credentials = (props as { credentials?: Credentials | null })
        .credentials;

    return credentials ?? null;
}

/** Faculty accounts belong to faculty records; admin and guard accounts to employees. */
export function ownerKind(type: string): 'faculty' | 'employee' {
    return type === 'faculty' ? 'faculty' : 'employee';
}
