import { ChevronDown, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import type {
    AccountFilters,
    AccountsOptions,
    AccountsQuery,
    Option,
} from '@/types/accounts';
import { Plus } from 'lucide-react';
import { GREEN } from '@/components/reports/colors';

type Props = {
    filters: AccountFilters;
    options: AccountsOptions;
    onChange: (change: Omit<AccountsQuery, 'page'>) => void;
    onAdd?: () => void;
};

const CONTROL =
    'h-10 rounded-lg border border-neutral-300 bg-white text-lg outline-none focus-visible:ring-2 focus-visible:ring-[#15325A]/30';

function FilterSelect({
    label,
    value,
    placeholder,
    allowEmpty,
    options,
    onChange,
}: {
    label: string;
    value: string;
    placeholder: string;
    allowEmpty: boolean;
    options: Option[];
    onChange: (value: string) => void;
}) {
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

export default function AccountsToolbar({
    filters,
    options,
    onChange,
    onAdd,
}: Props) {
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
                    aria-label="Search accounts"
                    placeholder="Search"
                    value={search}
                    maxLength={100}
                    autoComplete="off"
                    onChange={(event) => typing(event.target.value)}
                    className={cn(CONTROL, 'w-full pr-4 pl-10')}
                />
            </form>

            <FilterSelect
                label="Filter by type"
                placeholder="Filter by type"
                allowEmpty
                value={filters.type ?? ''}
                options={options.types}
                onChange={(type) => onChange({ type })}
            />

            <FilterSelect
                label="Sort by"
                placeholder="Sort by"
                allowEmpty={false}
                value={filters.sort === 'owner' ? '' : filters.sort}
                options={options.sorts}
                onChange={(sort) => onChange({ sort })}
            />

            {onAdd && (
                <button
                    type="button"
                    onClick={onAdd}
                    className="flex h-10 items-center gap-2 rounded-lg px-4 text-lg font-semibold text-white shadow-sm hover:brightness-95 focus-visible:ring-2 focus-visible:ring-[#15325A]/40 focus-visible:outline-none"
                    style={{ backgroundColor: GREEN }}
                >
                    <Plus className="size-5" />
                    Add Account
                </button>
            )}
        </div>
    );
}
