import '@fontsource/afacad/400.css';
import '@fontsource/afacad/500.css';
import '@fontsource/afacad/600.css';
import '@fontsource/afacad/700.css';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';

export type PeriodKey = 'daily' | 'weekly' | 'monthly';

const FONT = "'Afacad', ui-sans-serif, system-ui, sans-serif";

const OPTIONS: { value: PeriodKey; label: string }[] = [
    { value: 'daily', label: 'Daily' },
    { value: 'weekly', label: 'Weekly' },
    { value: 'monthly', label: 'Monthly' },
];

type PeriodDropdownProps = {
    value?: PeriodKey;
    defaultValue?: PeriodKey;
    onChange?: (value: PeriodKey) => void;
    disabled?: boolean;
};

export function PeriodDropdown({
    value,
    defaultValue = 'daily',
    onChange,
    disabled = false,
}: PeriodDropdownProps) {
    const [internalValue, setInternalValue] = useState<PeriodKey>(defaultValue);
    const currentValue = value ?? internalValue;

    return (
        <label
            className="relative inline-block text-black"
            style={{ fontFamily: FONT }}
        >
            <span className="sr-only">Report period</span>
            <select
                value={currentValue}
                disabled={disabled}
                onChange={(event) => {
                    const next = event.target.value as PeriodKey;
                    if (value === undefined) {
                        setInternalValue(next);
                    }
                    onChange?.(next);
                }}
                className="h-10 appearance-none rounded-lg border border-neutral-300 bg-white pr-10 pl-4 text-lg disabled:opacity-60"
            >
                {OPTIONS.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            <ChevronDown className="pointer-events-none absolute top-1/2 right-3 size-5 -translate-y-1/2" />
        </label>
    );
}

export default PeriodDropdown;
