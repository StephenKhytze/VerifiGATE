import { ChevronDown } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { Option } from '@/types/visitors';

export const CONTROL =
    'h-10 rounded-lg border border-neutral-300 bg-white text-lg outline-none focus-visible:ring-2 focus-visible:ring-[#15325A]/30';

type Props = {
    label: string;
    value: string;
    placeholder: string;
    allowEmpty: boolean;
    options: Option[];
    onChange: (value: string) => void;
};

export default function FilterSelect({
    label,
    value,
    placeholder,
    allowEmpty,
    options,
    onChange,
}: Props) {
    return (
        <div className="relative w-full sm:w-56">
            <select
                aria-label={label}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className={cn(
                    CONTROL,
                    'w-full appearance-none pr-10 pl-4',
                    value === '' && 'text-neutral-500',
                )}
            >
                <option
                    value=""
                    disabled={!allowEmpty}
                    hidden={!allowEmpty}
                    className="text-black"
                >
                    {placeholder}
                </option>
                {options.map((option) => (
                    <option
                        key={option.value}
                        value={option.value}
                        className="text-black"
                    >
                        {option.label}
                    </option>
                ))}
            </select>
            <ChevronDown className="pointer-events-none absolute top-1/2 right-3 size-5 -translate-y-1/2 text-neutral-500" />
        </div>
    );
}
