import type { ComponentProps, Ref } from 'react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';

type Props = Omit<ComponentProps<'input'>, 'id'> & {
    label: string;
    error?: string;
    hint?: string;
    ref?: Ref<HTMLInputElement>;
};

export default function LoginField({
    label,
    error,
    hint,
    type = 'text',
    className,
    ref,
    ...props
}: Props) {
    const id = useId();
    const errorId = `${id}-error`;
    const [revealed, setRevealed] = useState(false);
    const isPassword = type === 'password';

    return (
        <div className="grid gap-1.5">
            <div
                className={cn(
                    'flex items-center rounded-xl border bg-white px-4 py-2 shadow-sm focus-within:border-[#15325A]/60 focus-within:ring-2 focus-within:ring-[#15325A]/20',
                    error ? 'border-red-500' : 'border-neutral-200',
                )}
            >
                <div className="min-w-0 flex-1">
                    <label
                        htmlFor={id}
                        className="block text-base leading-tight text-neutral-500"
                    >
                        {label}
                    </label>
                    <input
                        id={id}
                        ref={ref}
                        type={isPassword && revealed ? 'text' : type}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={error ? errorId : undefined}
                        className={cn(
                            'block w-full bg-transparent text-lg leading-tight text-black outline-none',
                            className,
                        )}
                        {...props}
                    />
                </div>
                {isPassword && (
                    <button
                        type="button"
                        onClick={() => setRevealed((value) => !value)}
                        aria-pressed={revealed}
                        className="ml-3 shrink-0 text-lg text-neutral-500 hover:text-black focus-visible:underline focus-visible:outline-none"
                    >
                        {revealed ? 'Hide' : 'Show'}
                    </button>
                )}
            </div>
            <InputError
                id={errorId}
                message={error}
                className="dark:text-red-600"
            />
            {hint && !error && (
                <p className="text-sm text-neutral-500">{hint}</p>
            )}
        </div>
    );
}
