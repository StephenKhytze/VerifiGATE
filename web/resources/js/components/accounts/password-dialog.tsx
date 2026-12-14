import { useRef, useState } from 'react';
import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import { GRAY, NAVY } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import type { Credentials } from '@/types/accounts';

type Props = {
    credentials: Credentials | null;
    onClose: () => void;
};

function PasswordBody({
    credentials,
    onClose,
}: {
    credentials: Credentials;
    onClose: () => void;
}) {
    const box = useRef<HTMLElement>(null);
    const [copied, setCopied] = useState<'idle' | 'copied' | 'manual'>('idle');

    async function copy() {
        try {
            await navigator.clipboard.writeText(credentials.password);
            setCopied('copied');
        } catch {
            // Browsers block the clipboard on plain http; select the text so Ctrl+C works.
            const range = document.createRange();
            range.selectNodeContents(box.current as Node);
            const selection = window.getSelection();
            selection?.removeAllRanges();
            selection?.addRange(range);
            setCopied('manual');
        }
    }

    return (
        <>
            <div className="px-8 pt-8">
                <DialogTitle className="text-2xl font-semibold">
                    Temporary password
                </DialogTitle>
                <DialogDescription className="mt-3 text-lg text-black">
                    Give this password to{' '}
                    <strong>{credentials.username ?? 'the user'}</strong>. They
                    must change it the first time they log in.{' '}
                    <strong>It is shown only once.</strong>
                </DialogDescription>
            </div>

            <div className="px-8 py-6">
                <code
                    ref={box}
                    className="block rounded-xl border border-neutral-300 bg-neutral-50 px-5 py-4 text-center font-mono text-3xl tracking-wider select-all"
                >
                    {credentials.password}
                </code>
                <p
                    role="status"
                    className="mt-2 min-h-6 text-base"
                    style={{ color: GRAY }}
                >
                    {copied === 'copied' && 'Copied to the clipboard.'}
                    {copied === 'manual' &&
                        'Copying was blocked. The password is selected: press Ctrl+C.'}
                </p>
            </div>

            <div className="flex justify-end gap-3 border-t border-neutral-300 px-8 py-5">
                <button
                    type="button"
                    onClick={copy}
                    className="h-12 rounded-xl border border-black px-6 text-xl hover:bg-neutral-100"
                >
                    Copy
                </button>
                <button
                    type="button"
                    onClick={onClose}
                    className="h-12 rounded-xl px-8 text-xl font-semibold text-white shadow-md hover:opacity-90"
                    style={{ backgroundColor: NAVY }}
                >
                    Done
                </button>
            </div>
        </>
    );
}

export default function PasswordDialog({ credentials, onClose }: Props) {
    return (
        <Dialog
            open={credentials !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <DialogContent
                style={DIALOG_STYLE}
                className={cn(DIALOG_CLASS, 'flex flex-col sm:max-w-lg')}
                onInteractOutside={(event) => event.preventDefault()}
                onEscapeKeyDown={(event) => event.preventDefault()}
            >
                {credentials ? (
                    <PasswordBody credentials={credentials} onClose={onClose} />
                ) : (
                    <DialogTitle className="sr-only">
                        Temporary password
                    </DialogTitle>
                )}
            </DialogContent>
        </Dialog>
    );
}
