import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import LoginField from '@/components/auth/login-field';
import { GRAY, GREEN, NAVY } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { store, update } from '@/routes/visitors';
import type { GuardianFormMode } from '@/types/visitors';

type FormProps = {
    mode: NonNullable<GuardianFormMode>;
    query: Record<string, string | number>;
    onClose: () => void;
};

type Props = Omit<FormProps, 'mode'> & { mode: GuardianFormMode };

const name = (value: string) => value.trim().toUpperCase();
const digits = (value: string) => value.replace(/[\s\-().]/g, '');

function GuardianForm({ mode, query, onClose }: FormProps) {
    const editing = mode.kind === 'edit' ? mode.guardian : null;

    const [lastName, setLastName] = useState(editing?.last_name ?? '');
    const [firstName, setFirstName] = useState(editing?.first_name ?? '');
    const [middleName, setMiddleName] = useState(editing?.middle_name ?? '');
    const [suffix, setSuffix] = useState(editing?.suffix ?? '');
    const [mobile, setMobile] = useState(editing?.mobile_number ?? '');
    const [externalRef, setExternalRef] = useState(editing?.external_ref ?? '');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    const dirty =
        editing !== null &&
        (name(lastName) !== editing.last_name ||
            name(firstName) !== editing.first_name ||
            name(middleName) !== (editing.middle_name ?? '') ||
            name(suffix) !== (editing.suffix ?? '') ||
            digits(mobile) !== (editing.mobile_number ?? '') ||
            externalRef.trim() !== (editing.external_ref ?? ''));

    const canSubmit =
        lastName.trim() !== '' &&
        firstName.trim() !== '' &&
        (editing === null || dirty) &&
        !saving;

    function submit() {
        setSaving(true);
        setErrors({});

        const data = {
            last_name: lastName,
            first_name: firstName,
            middle_name: middleName,
            suffix,
            mobile_number: mobile,
            external_ref: externalRef,
        };

        if (editing) {
            router.put(update.url(editing.id), data, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success('Guardian updated');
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
            onSuccess: () => {
                toast.success('Guardian added');
                onClose();
            },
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
                    {editing ? 'Edit Guardian' : 'Add Guardian'}
                </DialogTitle>
                <DialogDescription
                    className="mt-1 text-lg"
                    style={{ color: GRAY }}
                >
                    {editing
                        ? `Editing ${editing.name}`
                        : 'Names are saved in capital letters.'}
                </DialogDescription>
            </div>

            <div className="flex-1 space-y-5 overflow-y-auto px-8 py-6">
                <div className="grid gap-5 sm:grid-cols-2">
                    <LoginField
                        label="Last name"
                        name="last_name"
                        value={lastName}
                        onChange={(event) => setLastName(event.target.value)}
                        autoComplete="off"
                        maxLength={100}
                        required
                        autoFocus
                        error={errors.last_name}
                    />
                    <LoginField
                        label="First name"
                        name="first_name"
                        value={firstName}
                        onChange={(event) => setFirstName(event.target.value)}
                        autoComplete="off"
                        maxLength={100}
                        required
                        error={errors.first_name}
                    />
                </div>
                <div className="grid gap-5 sm:grid-cols-2">
                    <LoginField
                        label="Middle name"
                        name="middle_name"
                        value={middleName}
                        onChange={(event) => setMiddleName(event.target.value)}
                        autoComplete="off"
                        maxLength={100}
                        error={errors.middle_name}
                    />
                    <LoginField
                        label="Suffix"
                        name="suffix"
                        value={suffix}
                        onChange={(event) => setSuffix(event.target.value)}
                        autoComplete="off"
                        maxLength={10}
                        error={errors.suffix}
                    />
                </div>
                <LoginField
                    label="Mobile number"
                    name="mobile_number"
                    value={mobile}
                    onChange={(event) => setMobile(event.target.value)}
                    autoComplete="off"
                    maxLength={20}
                    hint="Optional. 11 digits, like 09171234567"
                    error={errors.mobile_number}
                />
                <LoginField
                    label="External reference"
                    name="external_ref"
                    value={externalRef}
                    onChange={(event) => setExternalRef(event.target.value)}
                    autoComplete="off"
                    maxLength={255}
                    hint="Optional. The guardian's id in the school records"
                    error={errors.external_ref}
                />
            </div>

            <div className="flex items-center justify-end gap-3 border-t border-neutral-300 px-8 py-5">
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
                          : 'Add Guardian'}
                </button>
            </div>
        </form>
    );
}

export default function GuardianDialog({ mode, ...rest }: Props) {
    const key = mode?.kind === 'edit' ? `edit-${mode.guardian.id}` : 'create';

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
                    <GuardianForm key={key} mode={mode} {...rest} />
                ) : (
                    <DialogTitle className="sr-only">Guardian</DialogTitle>
                )}
            </DialogContent>
        </Dialog>
    );
}
