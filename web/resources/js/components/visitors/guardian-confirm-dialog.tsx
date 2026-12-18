import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import { GREEN, RED } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type {
    GuardianConfirmKind,
    GuardianConfirmState,
} from '@/types/visitors';

type Props = {
    state: GuardianConfirmState;
    busy: boolean;
    error: string | null;
    onConfirm: () => void;
    onCancel: () => void;
};

const COPY: Record<
    GuardianConfirmKind,
    {
        title: string;
        confirm: string;
        busy: string;
        color: string;
        body: (who: string) => string;
    }
> = {
    deactivate: {
        title: 'Deactivate guardian',
        confirm: 'Deactivate',
        busy: 'Deactivating…',
        color: RED,
        body: (who) =>
            `${who} will no longer be matched at the gate or allowed to collect students until reactivated.`,
    },
    reactivate: {
        title: 'Reactivate guardian',
        confirm: 'Reactivate',
        busy: 'Reactivating…',
        color: GREEN,
        body: (who) =>
            `${who} will be matched at the gate again and can collect the students they are authorized for.`,
    },
};

export default function GuardianConfirmDialog({
    state,
    busy,
    error,
    onConfirm,
    onCancel,
}: Props) {
    const copy = state ? COPY[state.kind] : null;
    const who = state ? state.guardian.name : '';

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
