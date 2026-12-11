import { router } from '@inertiajs/react';
import type { CSSProperties, KeyboardEvent } from 'react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { GRAY } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { show, update } from '@/routes/accounts/permissions';
import type {
    AccountRow,
    PermissionItem,
    PermissionsState,
} from '@/types/accounts';

// The dialog renders outside the layout, so it needs the font itself.
const FONT = "'Afacad', ui-sans-serif, system-ui, sans-serif";
// The dashboards are light-only, but this dialog renders in a portal outside the
// layout, so it would pick up the app's dark theme. Pin it to light.
const LIGHT = {
    colorScheme: 'light',
    '--background': '#ffffff',
    '--foreground': '#000000',
    '--accent': '#f5f5f5',
    '--accent-foreground': '#171717',
    '--muted-foreground': '#737373',
    '--border': '#d4d4d4',
    '--ring': '#15325a',
} as CSSProperties;

type Props = {
    account: AccountRow | null;
    onClose: () => void;
};

type BodyProps = {
    account: AccountRow;
    onClose: () => void;
    onRetry: () => void;
};

function PermissionsBody({ account, onClose, onRetry }: BodyProps) {
    const [state, setState] = useState<PermissionsState | null>(null);
    const [failed, setFailed] = useState(false);
    const [initial, setInitial] = useState<Set<string>>(new Set());
    const [granted, setGranted] = useState<Set<string>>(new Set());
    const [tab, setTab] = useState(0);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const accountId = account.id;

    useEffect(() => {
        const controller = new AbortController();

        fetch(show.url(accountId), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                return response.json() as Promise<PermissionsState>;
            })
            .then((data) => {
                const keys = new Set(
                    data.sections.flatMap((section) =>
                        section.permissions
                            .filter((permission) => permission.granted)
                            .map((permission) => permission.key),
                    ),
                );

                setState(data);
                setInitial(keys);
                setGranted(keys);
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setFailed(true);
                }
            });

        return () => controller.abort();
    }, [accountId]);

    const dirty = useMemo(
        () =>
            granted.size !== initial.size ||
            [...granted].some((key) => !initial.has(key)),
        [granted, initial],
    );

    const canEdit = state?.can_edit ?? false;
    const title = state
        ? canEdit
            ? 'Edit User Permissions'
            : 'View User Permissions'
        : 'User Permissions';
    const who = [
        account.username ?? '—',
        account.owner,
        state?.account.account_type_label,
    ]
        .filter(Boolean)
        .join(' · ');

    function toggle(key: string) {
        setGranted((current) => {
            const next = new Set(current);

            if (next.has(key)) {
                next.delete(key);
            } else {
                next.add(key);
            }

            return next;
        });
    }

    function disabledReason(permission: PermissionItem): string | null {
        if (permission.locked) {
            return "You can't remove your own access to this";
        }

        if (!permission.granted && !permission.can_grant) {
            return "You don't hold this permission, so you can't grant it";
        }

        return null;
    }

    function onTabKeyDown(event: KeyboardEvent, index: number) {
        if (!state) {
            return;
        }

        const last = state.sections.length - 1;
        let next = index;

        if (event.key === 'ArrowRight') {
            next = index === last ? 0 : index + 1;
        } else if (event.key === 'ArrowLeft') {
            next = index === 0 ? last : index - 1;
        } else {
            return;
        }

        event.preventDefault();
        setTab(next);
        document.getElementById(`permission-tab-${next}`)?.focus();
    }

    function save() {
        setSaving(true);
        setError(null);

        router.put(
            update.url(accountId),
            { permissions: [...granted] },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success('Permissions saved');
                    onClose();
                },
                onError: (errors) =>
                    setError(
                        errors.permissions ??
                            Object.values(errors)[0] ??
                            'Could not save the changes.',
                    ),
                onFinish: () => setSaving(false),
            },
        );
    }

    const section = state?.sections[tab];

    return (
        <>
            <div className="px-8 pt-8">
                <DialogTitle className="text-2xl font-semibold">
                    {title}
                </DialogTitle>
                <DialogDescription
                    className="mt-1 text-lg"
                    style={{ color: GRAY }}
                >
                    {who}
                </DialogDescription>
            </div>

            {failed && (
                <div className="px-8 py-10 text-lg" role="alert">
                    <p>Couldn&apos;t load the permissions.</p>
                    <button
                        type="button"
                        onClick={onRetry}
                        className="mt-3 rounded-lg border border-black px-4 py-2 hover:bg-neutral-100"
                    >
                        Try again
                    </button>
                </div>
            )}

            {!failed && !state && (
                <p className="px-8 py-10 text-lg" style={{ color: GRAY }}>
                    Loading permissions…
                </p>
            )}

            {state && section && (
                <>
                    <div
                        role="tablist"
                        aria-label="Permission sections"
                        className="mx-8 mt-5 flex gap-3 overflow-x-auto border-b border-neutral-300 pb-3"
                    >
                        {state.sections.map((item, index) => (
                            <button
                                key={item.key}
                                id={`permission-tab-${index}`}
                                type="button"
                                role="tab"
                                aria-selected={index === tab}
                                aria-controls="permission-panel"
                                tabIndex={index === tab ? 0 : -1}
                                onClick={() => setTab(index)}
                                onKeyDown={(event) =>
                                    onTabKeyDown(event, index)
                                }
                                className={cn(
                                    'h-12 shrink-0 rounded-lg border px-6 text-xl transition-colors',
                                    index === tab
                                        ? 'border-[#15325A] bg-[#15325A] text-white'
                                        : 'border-black bg-white hover:bg-neutral-100',
                                )}
                            >
                                {item.label}
                            </button>
                        ))}
                    </div>

                    <div
                        id="permission-panel"
                        role="tabpanel"
                        aria-labelledby={`permission-tab-${tab}`}
                        className="grid flex-1 gap-4 overflow-y-auto px-8 py-5 sm:grid-cols-2"
                    >
                        {section.permissions.map((permission) => {
                            const reason = canEdit
                                ? disabledReason(permission)
                                : null;
                            const disabled = !canEdit || reason !== null;
                            const checked = granted.has(permission.key);

                            return (
                                <label
                                    key={permission.key}
                                    title={reason ?? undefined}
                                    className={cn(
                                        'flex flex-col gap-2 self-start rounded-2xl border border-neutral-300 p-5',
                                        disabled
                                            ? 'cursor-not-allowed opacity-60'
                                            : 'cursor-pointer',
                                    )}
                                >
                                    <span className="flex items-start justify-between gap-4">
                                        <span className="text-xl font-semibold">
                                            {permission.label}
                                        </span>
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            disabled={disabled}
                                            onChange={() =>
                                                toggle(permission.key)
                                            }
                                            className="mt-1 size-5 shrink-0 accent-[#15325A]"
                                        />
                                    </span>
                                    <span className="text-lg">
                                        {permission.description}
                                    </span>
                                    {checked !== permission.role_default && (
                                        <span
                                            className="text-sm"
                                            style={{ color: GRAY }}
                                        >
                                            Differs from the{' '}
                                            {state.account.account_type_label}{' '}
                                            default
                                        </span>
                                    )}
                                </label>
                            );
                        })}
                    </div>

                    <div className="flex items-center justify-between gap-4 border-t border-neutral-300 px-8 py-5">
                        <p
                            role={error ? 'alert' : undefined}
                            className={cn(
                                'text-lg',
                                error ? 'text-red-600' : '',
                            )}
                            style={error ? undefined : { color: GRAY }}
                        >
                            {error ??
                                (canEdit
                                    ? ''
                                    : "You can view these permissions but can't change them.")}
                        </p>
                        {canEdit && (
                            <button
                                type="button"
                                onClick={save}
                                disabled={!dirty || saving}
                                className="h-12 shrink-0 rounded-xl bg-[#15325A] px-8 text-xl font-semibold text-white shadow-md transition-opacity hover:opacity-90 disabled:opacity-50"
                            >
                                {saving ? 'Saving…' : 'Save Changes'}
                            </button>
                        )}
                    </div>
                </>
            )}
        </>
    );
}

export default function PermissionsDialog({ account, onClose }: Props) {
    const [attempt, setAttempt] = useState(0);

    return (
        <Dialog
            open={account !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent
                style={{ fontFamily: FONT, ...LIGHT }}
                className="flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-2xl border-neutral-300 bg-white p-0 text-black sm:max-w-4xl"
            >
                {account ? (
                    <PermissionsBody
                        key={`${account.id}-${attempt}`}
                        account={account}
                        onClose={onClose}
                        onRetry={() => setAttempt((count) => count + 1)}
                    />
                ) : (
                    <DialogTitle className="sr-only">
                        User permissions
                    </DialogTitle>
                )}
            </DialogContent>
        </Dialog>
    );
}
