import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import AccountDialog from '@/components/accounts/account-dialog';
import AccountsPagination from '@/components/accounts/accounts-pagination';
import AccountsTable from '@/components/accounts/accounts-table';
import AccountsToolbar from '@/components/accounts/accounts-toolbar';
import ConfirmDialog from '@/components/accounts/confirm-dialog';
import PasswordDialog from '@/components/accounts/password-dialog';
import PermissionsDialog from '@/components/accounts/permissions-dialog';
import { useCan } from '@/hooks/use-can';
import { readCredentials } from '@/lib/accounts';
import { audit, deactivate, index, reactivate } from '@/routes/accounts';
import { reset } from '@/routes/accounts/password';
import type {
    AccountFilters,
    AccountRow,
    AccountsOptions,
    AccountsQuery,
    ConfirmState,
    Credentials,
    FormMode,
    PageMeta,
} from '@/types/accounts';
import type { Auth } from '@/types/auth';
import { History } from 'lucide-react';

type Props = {
    accounts: { data: AccountRow[]; meta: PageMeta };
    filters: AccountFilters;
    options: AccountsOptions;
};

/**
 * Account Management & RBAC page (/accounts, ReportsLayout).
 * Backend: AccountController / AccountPermissionController; manages users, role defaults,
 * and per-user permission overrides (e.g., granting events.mark_payment to staff).
 */
export default function AccountsIndex({ accounts, filters, options }: Props) {
    const can = useCan();
    const { auth } = usePage<{ auth: Auth }>().props;
    const viewerIsAdmin = auth.user.account_type === 'admin';

    const [loading, setLoading] = useState(false);
    const [permissionsFor, setPermissionsFor] = useState<AccountRow | null>(
        null,
    );
    const [form, setForm] = useState<FormMode>(null);
    const [confirm, setConfirm] = useState<ConfirmState>(null);
    const [confirmBusy, setConfirmBusy] = useState(false);
    const [confirmError, setConfirmError] = useState<string | null>(null);
    const [credentials, setCredentials] = useState<Credentials | null>(null);

    const typeLabels = Object.fromEntries(
        options.types.map((option) => [option.value, option.label]),
    );

    // Only an admin can create or promote to admin, so the type list leaves it out for others.
    const typeOptions = viewerIsAdmin
        ? options.types
        : options.types.filter((option) => option.value !== 'admin');

    function queryFor(change: AccountsQuery = {}) {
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

        return params;
    }

    // The current search, filter and page, so actions that re-render the list keep them.
    const listQuery = queryFor({ page: accounts.meta.current_page });

    function visit(change: AccountsQuery, replace = true) {
        router.get(index.url(), queryFor(change), {
            only: ['accounts', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    function runConfirm() {
        if (!confirm) {
            return;
        }

        const { kind, account } = confirm;

        setConfirmBusy(true);
        setConfirmError(null);

        const common = {
            preserveScroll: true,
            preserveState: true,
            onError: (errors: Record<string, string>) =>
                setConfirmError(
                    Object.values(errors)[0] ?? 'Something went wrong.',
                ),
            onFinish: () => setConfirmBusy(false),
        };

        if (kind === 'reset') {
            router.post(
                reset.url(account.id, { query: listQuery }),
                {},
                {
                    ...common,
                    onSuccess: (page) => {
                        setConfirm(null);
                        setCredentials(readCredentials(page.props));
                    },
                },
            );

            return;
        }

        router.post(
            (kind === 'deactivate' ? deactivate : reactivate).url(account.id),
            {},
            {
                ...common,
                onSuccess: () => {
                    toast.success(
                        kind === 'deactivate'
                            ? 'Account deactivated'
                            : 'Account reactivated',
                    );
                    setConfirm(null);
                },
            },
        );
    }

    function closeCredentials() {
        setCredentials(null);
        // Reloading the prop also replaces the password in the browser's history state.
        router.reload({ only: ['credentials'] });
    }

    return (
        <>
            <Head title="Accounts" />

            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-3xl font-bold">Accounts Management</h1>
                {can('accounts.audit_log') && (
                    <Link
                        href={audit()}
                        className="flex h-10 items-center gap-2 rounded-lg border border-black bg-white px-4 text-lg hover:bg-neutral-100"
                    >
                        <History className="size-5" />
                        Audit Log
                    </Link>
                )}
            </div>

            <section className="mt-6 rounded-2xl border border-neutral-300 bg-white p-8">
                <AccountsToolbar
                    filters={filters}
                    options={options}
                    onChange={(change) => visit(change)}
                    onAdd={
                        can('accounts.create')
                            ? () => setForm({ kind: 'create' })
                            : undefined
                    }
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
                        viewerIsAdmin={viewerIsAdmin}
                        onViewPermissions={setPermissionsFor}
                        onEdit={(row) =>
                            setForm({ kind: 'edit', account: row })
                        }
                        onToggleActive={(row) => {
                            setConfirmError(null);
                            setConfirm({
                                kind: row.is_active
                                    ? 'deactivate'
                                    : 'reactivate',
                                account: row,
                            });
                        }}
                    />
                </div>

                <AccountsPagination
                    meta={accounts.meta}
                    shown={accounts.data.length}
                    disabled={loading}
                    onPage={(page) => visit({ page }, false)}
                />
            </section>

            <PermissionsDialog
                account={permissionsFor}
                onClose={() => setPermissionsFor(null)}
            />

            <AccountDialog
                mode={form}
                typeOptions={typeOptions}
                query={listQuery}
                onClose={() => setForm(null)}
                onCreated={(created) => {
                    setForm(null);
                    setCredentials(created);
                }}
                onResetPassword={(account) => {
                    setForm(null);
                    setConfirmError(null);
                    setConfirm({ kind: 'reset', account });
                }}
            />

            <ConfirmDialog
                state={confirm}
                busy={confirmBusy}
                error={confirmError}
                onConfirm={runConfirm}
                onCancel={() => setConfirm(null)}
            />

            <PasswordDialog
                credentials={credentials}
                onClose={closeCredentials}
            />
        </>
    );
}
