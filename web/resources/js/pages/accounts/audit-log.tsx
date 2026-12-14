import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useState } from 'react';
import AccountsPagination from '@/components/accounts/accounts-pagination';
import AuditTable from '@/components/accounts/audit-table';
import AuditToolbar from '@/components/accounts/audit-toolbar';
import { audit, index } from '@/routes/accounts';
import type { PageMeta } from '@/types/accounts';
import type {
    AuditFilters,
    AuditOptions,
    AuditQuery,
    AuditRow,
} from '@/types/audit';

type Props = {
    entries: { data: AuditRow[]; meta: PageMeta };
    filters: AuditFilters;
    options: AuditOptions;
};

export default function AuditLog({ entries, filters, options }: Props) {
    const [loading, setLoading] = useState(false);

    function visit(change: AuditQuery, replace = true) {
        const next = {
            action: filters.action ?? '',
            search: filters.search,
            page: 1,
            ...change,
        };

        const params: Record<string, string | number> = {};
        if (next.action) params.action = next.action;
        if (next.search) params.search = next.search;
        if (next.page > 1) params.page = next.page;

        router.get(audit.url(), params, {
            only: ['entries', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    return (
        <>
            <Head title="Audit Log" />

            <Link
                href={index()}
                className="mb-2 inline-flex items-center gap-1 text-lg text-neutral-600 hover:text-black hover:underline"
            >
                <ChevronLeft className="size-5" />
                Back to Accounts
            </Link>

            <h1 className="text-3xl font-bold">Audit Log</h1>

            <section className="mt-6 rounded-2xl border border-neutral-300 bg-white p-8">
                <AuditToolbar
                    filters={filters}
                    options={options}
                    onChange={(change) => visit(change)}
                />

                <div
                    className="mt-8 overflow-x-auto transition-opacity"
                    style={{ opacity: loading ? 0.6 : 1 }}
                    aria-busy={loading}
                >
                    <AuditTable rows={entries.data} />
                </div>

                <AccountsPagination
                    meta={entries.meta}
                    shown={entries.data.length}
                    noun="entries"
                    disabled={loading}
                    onPage={(page) => visit({ page }, false)}
                />
            </section>
        </>
    );
}
