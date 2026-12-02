import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import FormSelect from '@/components/accounts/form-select';
import OwnerPicker from '@/components/accounts/owner-picker';
import LoginField from '@/components/auth/login-field';
import { GRAY, GREEN, NAVY } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { ownerKind, readCredentials } from '@/lib/accounts';
import { cn } from '@/lib/utils';
import { store, update } from '@/routes/accounts';
import type {
    AccountRow,
    Credentials,
    FormMode,
    Option,
    OwnerOption,
} from '@/types/accounts';

type FormProps = {
    mode: NonNullable<FormMode>;
    typeOptions: Option[];
    query: Record<string, string | number>;
    onClose: () => void;
    onCreated: (credentials: Credentials | null) => void;
    onResetPassword: (account: AccountRow) => void;
};

type Props = Omit<FormProps, 'mode'> & { mode: FormMode };

function AccountForm({
    mode,
    typeOptions,
    query,
    onClose,
    onCreated,
    onResetPassword,
}: FormProps) {
    const editing = mode.kind === 'edit' ? mode.account : null;

    const [username, setUsername] = useState(editing?.username ?? '');
    const [type, setType] = useState<string>(
        editing?.account_type ??
            typeOptions.find((option) => option.value === 'guard')?.value ??
            typeOptions[0]?.value ??
            'guard',
    );
    const [owner, setOwner] = useState<OwnerOption | null>(
        editing && editing.owner_id !== null
            ? { id: editing.owner_id, name: editing.owner, employee_no: '' }
            : null,
    );
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const dirty =
        editing !== null &&
        (username.trim() !== (editing.username ?? '') ||
            type !== editing.account_type ||
            (owner?.id ?? null) !== editing.owner_id);

    const canSubmit =
        username.trim() !== '' &&
        owner !== null &&
        (editing === null || dirty) &&
        !saving;

    const typeHint = editing?.is_self
        ? "You can't change your own account type."
        : editing && type !== editing.account_type
          ? "Changing the type clears this account's custom permissions."
          : undefined;

    function changeType(next: string) {
        if (ownerKind(next) !== ownerKind(type)) {
            setOwner(null);
        }

        setType(next);
    }

    function submit() {
        if (owner === null) {
            return;
        }

        setSaving(true);
        setErrors({});

        const data = {
            username: username.trim(),
            account_type: type,
            owner_id: owner.id,
        };

        if (editing) {
            router.put(update.url(editing.id), data, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success('Account updated');
                    onClose();
                },
                onError: setErrors,
                onFinish: () => setSaving(false),
            });

            return;
        }

        router.post(store.url({ query }), data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => onCreated(readCredentials(page.props)),
            onError: setErrors,
            onFinish: () => setSaving(false),
        });
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
            className="flex min-h-0 flex-1 flex-col"
        >
            <div className="px-8 pt-8">
                <DialogTitle className="text-2xl font-semibold">
                    {editing ? 'Edit Account' : 'Add Account'}
                </DialogTitle>
                <DialogDescription
                    className="mt-1 text-lg"
                    style={{ color: GRAY }}
                >
                    {editing
                        ? `Editing ${editing.username ?? editing.owner}`
                        : 'A temporary password is generated for the first login.'}
                </DialogDescription>
            </div>

            <div className="flex-1 space-y-5 overflow-y-auto px-8 py-6">
                <LoginField
                    label="Username"
                    name="username"
                    value={username}
                    onChange={(event) => setUsername(event.target.value)}
                    autoComplete="off"
                    autoCapitalize="none"
                    spellCheck={false}
                    maxLength={50}
                    required
                    autoFocus
                    hint="Letters, numbers, dots, underscores and hyphens (3–50 characters)"
                    error={errors.username}
                />

                <FormSelect
                    label="Account Type"
                    value={type}
                    onChange={(event) => changeType(event.target.value)}
                    options={typeOptions}
                    disabled={editing?.is_self}
                    hint={typeHint}
                    error={errors.account_type}
                />

                <OwnerPicker
                    key={ownerKind(type)}
                    type={type}
                    value={owner}
                    forAccountId={editing?.id}
                    error={errors.owner_id}
                    onChange={setOwner}
                />

                {editing && (
                    <div className="flex items-center justify-between gap-4 rounded-xl border border-neutral-300 px-4 py-3">
                        <div>
                            <p className="text-lg">Password</p>
                            <p className="text-base" style={{ color: GRAY }}>
                                {editing.is_self
                                    ? 'Use your settings page to change your own password.'
                                    : 'Issue a new temporary password.'}
                            </p>
                        </div>
                        <button
                            type="button"
                            disabled={editing.is_self}
                            onClick={() => onResetPassword(editing)}
                            className="h-10 shrink-0 rounded-md border border-black px-4 text-lg hover:bg-neutral-100 disabled:opacity-40 disabled:hover:bg-transparent"
                        >
                            Reset password
                        </button>
                    </div>
                )}
            </div>

            <div className="flex items-center justify-between gap-4 border-t border-neutral-300 px-8 py-5">
                <p
                    role={errors.account ? 'alert' : undefined}
                    className="text-base text-red-600"
                >
                    {errors.account}
                </p>
                <div className="flex shrink-0 gap-3">
                    <button
                        type="button"
                        onClick={onClose}
                        className="h-12 rounded-xl border border-black px-6 text-xl hover:bg-neutral-100"
                    >
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={!canSubmit}
                        className="h-12 rounded-xl px-8 text-xl font-semibold text-white shadow-md transition-opacity hover:opacity-90 disabled:opacity-50"
                        style={{ backgroundColor: editing ? NAVY : GREEN }}
                    >
                        {saving
                            ? 'Saving…'
                            : editing
                              ? 'Save Changes'
                              : 'Create Account'}
                    </button>
                </div>
            </div>
        </form>
    );
}

export default function AccountDialog({ mode, ...rest }: Props) {
    const key = mode?.kind === 'edit' ? `edit-${mode.account.id}` : 'create';

    return (
        <Dialog
            open={mode !== null}
            onOpenChange={(open) => {
                if (!open) {
                    rest.onClose();
                }
            }}
        >
            <DialogContent
                style={DIALOG_STYLE}
                className={cn(
                    DIALOG_CLASS,
                    'flex max-h-[90vh] flex-col sm:max-w-lg',
                )}
            >
                {mode ? (
                    <AccountForm key={key} mode={mode} {...rest} />
                ) : (
                    <DialogTitle className="sr-only">Account</DialogTitle>
                )}
            </DialogContent>
        </Dialog>
    );
}
