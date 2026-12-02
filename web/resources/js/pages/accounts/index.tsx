import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AccountsPagination from '@/components/accounts/accounts-pagination';
import AccountsTable from '@/components/accounts/accounts-table';
import AccountsToolbar from '@/components/accounts/accounts-toolbar';
import { useCan } from '@/hooks/use-can';
import { index } from '@/routes/accounts';
import type {
    AccountFilters,
    AccountRow,
    AccountsOptions,
    AccountsQuery,
    PageMeta,
} from '@/types/accounts';
import PermissionsDialog from '@/components/accounts/permissions-dialog';

type Props = {
    accounts: { data: AccountRow[]; meta: PageMeta };
    filters: AccountFilters;
    options: AccountsOptions;
};

export default function AccountsIndex({ accounts, filters, options }: Props) {
    const can = useCan();
    const [loading, setLoading] = useState(false);
    const [permissionsFor, setPermissionsFor] = useState<AccountRow | null>(
        null,
    );

    const typeLabels = Object.fromEntries(
        options.types.map((option) => [option.value, option.label]),
    );

    function visit(change: AccountsQuery, replace = true) {
        const next = {
            search: filters.search,
            type: filters.type ?? '',
            sort: filters.sort as string,
            page: 1,
            ...change,
        };

        const params: Record<string, string | number> = {};
        if (next.search) params.search = next.search;
        if (next.type) params.type = next.type;
        if (next.sort && next.sort !== 'owner') params.sort = next.sort;
        if (next.page > 1) params.page = next.page;

        router.get(index.url(), params, {
            only: ['accounts', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    return (
        <>
            <Head title="Accounts" />

            <h1 className="text-3xl font-bold">Accounts Management</h1>

            <section className="mt-6 rounded-2xl border border-neutral-300 bg-white p-8">
                <AccountsToolbar
                    filters={filters}
                    options={options}
                    onChange={(change) => visit(change)}
                />

                <div
                    className="mt-8 overflow-x-auto transition-opacity"
                    style={{ opacity: loading ? 0.6 : 1 }}
                    aria-busy={loading}
                >
                    <AccountsTable
                        rows={accounts.data}
                        typeLabels={typeLabels}
                        canEdit={can('accounts.edit')}
                        canDeactivate={can('accounts.deactivate')}
                        onViewPermissions={setPermissionsFor}
                    />
                </div>

                <AccountsPagination
                    meta={accounts.meta}
                    shown={accounts.data.length}
                    disabled={loading}
                    onPage={(page) => visit({ page }, false)}
                />

                <PermissionsDialog
                    account={permissionsFor}
                    onClose={() => setPermissionsFor(null)}
                />
            </section>
        </>
    );
}
