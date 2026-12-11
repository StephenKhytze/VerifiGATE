import { ChevronDown, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import type { AuditFilters, AuditOptions, AuditQuery } from '@/types/audit';

type Props = {
    filters: AuditFilters;
    options: AuditOptions;
    onChange: (change: Omit<AuditQuery, 'page'>) => void;
};

const CONTROL =
    'h-10 rounded-lg border border-neutral-300 bg-white text-lg outline-none focus-visible:ring-2 focus-visible:ring-[#15325A]/30';

export default function AuditToolbar({ filters, options, onChange }: Props) {
    const [search, setSearch] = useState(filters.search);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function typing(value: string) {
        setSearch(value);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(
            () => onChange({ search: value }),
            300,
        );
    }

    function submit() {
        window.clearTimeout(timer.current);
        onChange({ search });
    }

    const action = filters.action ?? '';

    return (
        <div className="flex flex-wrap items-center gap-3">
            <form
                role="search"
                className="relative min-w-[12rem] flex-1"
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
            >
                <Search className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-neutral-500" />
                <input
                    type="search"
                    aria-label="Search the audit log by actor or account"
                    placeholder="Search by actor or account"
                    value={search}
                    maxLength={100}
                    autoComplete="off"
                    onChange={(event) => typing(event.target.value)}
                    className={cn(CONTROL, 'w-full pr-4 pl-10')}
                />
            </form>

            <div className="relative w-full sm:w-64">
                <select
                    aria-label="Filter by action"
                    value={action}
                    onChange={(event) =>
                        onChange({ action: event.target.value })
                    }
                    className={cn(
                        CONTROL,
                        'w-full appearance-none pr-10 pl-4',
                        action === '' && 'text-neutral-500',
                    )}
                >
                    <option value="" className="text-black">
                        Filter by action
                    </option>
                    {options.actions.map((option) => (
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
        </div>
    );
}
