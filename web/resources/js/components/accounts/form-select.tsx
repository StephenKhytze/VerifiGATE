import { ChevronDown } from 'lucide-react';
import type { ComponentProps } from 'react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/accounts';

type Props = Omit<ComponentProps<'select'>, 'id' | 'children'> & {
    label: string;
    options: Option[];
    error?: string;
    hint?: string;
};

export default function FormSelect({
    label,
    options,
    error,
    hint,
    className,
    disabled,
    ...props
}: Props) {
    const id = useId();
    const errorId = `${id}-error`;

    return (
        <div className="grid gap-1.5">
            <div
                className={cn(
                    'relative rounded-xl border bg-white px-4 py-2 shadow-sm focus-within:border-[#15325A]/60 focus-within:ring-2 focus-within:ring-[#15325A]/20',
                    error ? 'border-red-500' : 'border-neutral-200',
                    disabled && 'opacity-60',
                )}
            >
                <label
                    htmlFor={id}
                    className="block text-base leading-tight text-neutral-500"
                >
                    {label}
                </label>
                <select
                    id={id}
                    disabled={disabled}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={error ? errorId : undefined}
                    className={cn(
                        'block w-full appearance-none bg-transparent pr-8 text-lg leading-tight text-black outline-none',
                        className,
                    )}
                    {...props}
                >
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
                <ChevronDown className="pointer-events-none absolute top-1/2 right-4 size-5 -translate-y-1/2 text-neutral-500" />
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
