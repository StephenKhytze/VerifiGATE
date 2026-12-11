import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import { GREEN, NAVY, RED } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { ConfirmKind, ConfirmState } from '@/types/accounts';

type Props = {
    state: ConfirmState;
    busy: boolean;
    error: string | null;
    onConfirm: () => void;
    onCancel: () => void;
};

const COPY: Record<
    ConfirmKind,
    {
        title: string;
        confirm: string;
        busy: string;
        color: string;
        body: (who: string) => string;
    }
> = {
    deactivate: {
        title: 'Deactivate account',
        confirm: 'Deactivate',
        busy: 'Deactivating…',
        color: RED,
        body: (who) =>
            `${who} will be signed out everywhere and will not be able to log in until the account is reactivated.`,
    },
    reactivate: {
        title: 'Reactivate account',
        confirm: 'Reactivate',
        busy: 'Reactivating…',
        color: GREEN,
        body: (who) =>
            `${who} will be able to log in again with their current password.`,
    },
    reset: {
        title: 'Reset password',
        confirm: 'Reset password',
        busy: 'Resetting…',
        color: NAVY,
        body: (who) =>
            `A new temporary password will be generated for ${who}. They will be signed out everywhere and must change it the next time they log in.`,
    },
};

export default function ConfirmDialog({
    state,
    busy,
    error,
    onConfirm,
    onCancel,
}: Props) {
    const copy = state ? COPY[state.kind] : null;
    const who = state ? (state.account.username ?? state.account.owner) : '';

    return (
        <Dialog
            open={state !== null}
            onOpenChange={(open) => {
                if (!open && !busy) {
                    onCancel();
                }
            }}
        >
            <DialogContent
                style={DIALOG_STYLE}
                className={cn(DIALOG_CLASS, 'flex flex-col sm:max-w-md')}
            >
                {state && copy ? (
                    <>
                        <div className="px-8 pt-8">
                            <DialogTitle className="text-2xl font-semibold">
                                {copy.title}
                            </DialogTitle>
                            <DialogDescription className="mt-3 text-lg text-black">
                                {copy.body(who)}
                            </DialogDescription>
                        </div>

                        <p
                            role={error ? 'alert' : undefined}
                            className="px-8 pt-3 text-base text-red-600"
                        >
                            {error}
                        </p>

                        <div className="flex justify-end gap-3 px-8 py-6">
                            <button
                                type="button"
                                disabled={busy}
                                onClick={onCancel}
                                className="h-12 rounded-xl border border-black px-6 text-xl hover:bg-neutral-100 disabled:opacity-50"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={onConfirm}
                                className="h-12 rounded-xl px-8 text-xl font-semibold text-white shadow-md transition-opacity hover:opacity-90 disabled:opacity-50"
                                style={{ backgroundColor: copy.color }}
                            >
                                {busy ? copy.busy : copy.confirm}
                            </button>
                        </div>
                    </>
                ) : (
                    <DialogTitle className="sr-only">Confirm</DialogTitle>
                )}
            </DialogContent>
        </Dialog>
    );
}
