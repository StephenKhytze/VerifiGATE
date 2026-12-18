import { router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import LoginField from '@/components/auth/login-field';
import { GRAY, GREEN } from '@/components/reports/colors';
import GuardianPicker from '@/components/visitors/guardian-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { store } from '@/routes/visitors/students/authorizations';
import type { GuardianOption } from '@/types/visitors';

type Props = {
    open: boolean;
    studentId: number;
    studentName: string;
    onClose: () => void;
};

function AuthorizationForm({
    studentId,
    studentName,
    onClose,
}: Omit<Props, 'open'>) {
    const [guardian, setGuardian] = useState<GuardianOption | null>(null);
    const [relationship, setRelationship] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);

    function submit() {
        if (guardian === null) {
            return;
        }

        setSaving(true);
        setErrors({});

        router.post(
            store.url(studentId),
            { guardian_id: guardian.id, relationship },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success('Authorization added');
                    onClose();
                },
                onError: setErrors,
                onFinish: () => setSaving(false),
            },
        );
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
                    Add Authorization
                </DialogTitle>
                <DialogDescription
                    className="mt-1 text-lg"
                    style={{ color: GRAY }}
                >
                    Who may collect {studentName}
                </DialogDescription>
            </div>

            <div className="flex-1 space-y-5 overflow-y-auto px-8 py-6">
                <GuardianPicker
                    studentId={studentId}
                    value={guardian}
                    error={errors.guardian_id}
                    onChange={setGuardian}
                />
                <LoginField
                    label="Relationship"
                    name="relationship"
                    value={relationship}
                    onChange={(event) => setRelationship(event.target.value)}
                    autoComplete="off"
                    maxLength={50}
                    hint="Optional, like Mother or Aunt"
                    error={errors.relationship}
                />
            </div>

            <div className="flex items-center justify-between gap-4 border-t border-neutral-300 px-8 py-5">
                <p
                    role={errors.authorization ? 'alert' : undefined}
                    className="text-base text-red-600"
                >
                    {errors.authorization}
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
                        disabled={guardian === null || saving}
                        className="h-12 rounded-xl px-8 text-xl font-semibold text-white shadow-md transition-opacity hover:opacity-90 disabled:opacity-50"
                        style={{ backgroundColor: GREEN }}
                    >
                        {saving ? 'Adding…' : 'Add Authorization'}
                    </button>
                </div>
            </div>
        </form>
    );
}

export default function AuthorizationDialog({ open, ...rest }: Props) {
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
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
                {open ? (
                    <AuthorizationForm {...rest} />
                ) : (
                    <DialogTitle className="sr-only">
                        Add Authorization
                    </DialogTitle>
                )}
            </DialogContent>
        </Dialog>
    );
}
