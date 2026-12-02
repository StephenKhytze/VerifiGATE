import { ChevronLeft, ChevronRight } from 'lucide-react';
import { GRAY, GREEN } from '@/components/reports/colors';
import { cn } from '@/lib/utils';
import type { PageMeta } from '@/types/accounts';

type Props = {
    meta: PageMeta;
    shown: number;
    noun?: string;
    disabled?: boolean;
    onPage: (page: number) => void;
};

const BUTTON =
    'flex h-10 min-w-10 items-center justify-center rounded-md px-3 text-xl transition-colors hover:bg-neutral-100 disabled:opacity-50';

function pageItems(current: number, last: number): (number | 'gap')[] {
    if (last <= 7) {
        return Array.from({ length: last }, (_, index) => index + 1);
    }

    const pages = [...new Set([1, current - 1, current, current + 1, last])]
        .filter((page) => page >= 1 && page <= last)
        .sort((a, b) => a - b);

    return pages.flatMap((page, index) =>
        index > 0 && page - pages[index - 1] > 1
            ? ['gap' as const, page]
            : [page],
    );
}

export default function AccountsPagination({
    meta,
    shown,
    noun = 'accounts',
    disabled,
    onPage,
}: Props) {
    const { current_page: current, last_page: last, total } = meta;

    return (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3">
            <span style={{ color: GRAY }}>
                Showing {shown} out of {total} {noun}
            </span>

            {last > 1 && (
                <nav
                    aria-label="Pagination"
                    className="flex items-center gap-1"
                >
                    {current > 1 && (
                        <button
                            type="button"
                            aria-label="Previous page"
                            disabled={disabled}
                            onClick={() => onPage(current - 1)}
                            className={BUTTON}
                        >
                            <ChevronLeft className="size-5" />
                        </button>
                    )}

                    {pageItems(current, last).map((item, index) =>
                        item === 'gap' ? (
                            <span
                                key={`gap-${index}`}
                                aria-hidden="true"
                                className="px-1"
                                style={{ color: GRAY }}
                            >
                                …
                            </span>
                        ) : (
                            <button
                                key={item}
                                type="button"
                                aria-label={`Page ${item}`}
                                aria-current={
                                    item === current ? 'page' : undefined
                                }
                                disabled={disabled}
                                onClick={() => item !== current && onPage(item)}
                                className={cn(
                                    BUTTON,
                                    item === current &&
                                        'text-white hover:bg-[#2B8132]',
                                )}
                                style={
                                    item === current
                                        ? { backgroundColor: GREEN }
                                        : undefined
                                }
                            >
                                {item}
                            </button>
                        ),
                    )}

                    {current < last && (
                        <button
                            type="button"
                            aria-label="Next page"
                            disabled={disabled}
                            onClick={() => onPage(current + 1)}
                            className={BUTTON}
                        >
                            <ChevronRight className="size-5" />
                        </button>
                    )}
                </nav>
            )}
        </div>
    );
}
