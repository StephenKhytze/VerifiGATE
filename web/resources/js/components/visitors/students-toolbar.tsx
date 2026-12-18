import { Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import FilterSelect, { CONTROL } from '@/components/visitors/filter-select';
import { cn } from '@/lib/utils';
import type {
    StudentFilters,
    StudentsOptions,
    StudentsQuery,
} from '@/types/visitors';

type Props = {
    filters: StudentFilters;
    options: StudentsOptions;
    onChange: (change: Omit<StudentsQuery, 'page'>) => void;
};

export default function StudentsToolbar({ filters, options, onChange }: Props) {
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
                    aria-label="Search students"
                    placeholder="Search by name or student number"
                    value={search}
                    maxLength={100}
                    autoComplete="off"
                    onChange={(event) => typing(event.target.value)}
                    className={cn(CONTROL, 'w-full pr-4 pl-10')}
                />
            </form>

            <FilterSelect
                label="Filter by level"
                placeholder="Filter by level"
                allowEmpty
                value={filters.level ?? ''}
                options={options.levels}
                onChange={(level) => onChange({ level })}
            />
        </div>
    );
}
