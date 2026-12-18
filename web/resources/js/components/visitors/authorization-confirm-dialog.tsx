import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import { RED } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { AuthorizationRow } from '@/types/visitors';

type Props = {
    authorization: AuthorizationRow | null;
    studentName: string;
    busy: boolean;
    error: string | null;
    onConfirm: () => void;
    onCancel: () => void;
};

export default function AuthorizationConfirmDialog({
    authorization,
    studentName,
    busy,
    error,
    onConfirm,
    onCancel,
}: Props) {
    return (
        <Dialog
            open={authorization !== null}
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
                {authorization ? (
                    <>
                        <div className="px-8 pt-8">
                            <DialogTitle className="text-2xl font-semibold">
                                Remove authorization
                            </DialogTitle>
                            <DialogDescription className="mt-3 text-lg text-black">
                                {authorization.guardian} will no longer be able
                                to collect {studentName}. You can add the same
                                guardian again later.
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
                                style={{ backgroundColor: RED }}
                            >
                                {busy ? 'Removing…' : 'Remove'}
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
