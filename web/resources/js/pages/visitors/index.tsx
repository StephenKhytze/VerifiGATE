import { Head, Link, router } from '@inertiajs/react';
import { Users } from 'lucide-react';
import { index as studentsIndex } from '@/routes/visitors/students';
import { useState } from 'react';
import { toast } from 'sonner';
import AccountsPagination from '@/components/accounts/accounts-pagination';
import GuardianConfirmDialog from '@/components/visitors/guardian-confirm-dialog';
import GuardianDialog from '@/components/visitors/guardian-dialog';
import GuardiansTable from '@/components/visitors/guardians-table';
import GuardiansToolbar from '@/components/visitors/guardians-toolbar';
import { useCan } from '@/hooks/use-can';
import { deactivate, index, reactivate } from '@/routes/visitors';
import type {
    GuardianConfirmState,
    GuardianFilters,
    GuardianFormMode,
    GuardianRow,
    GuardiansOptions,
    GuardiansQuery,
    PageMeta,
} from '@/types/visitors';

type Props = {
    guardians: { data: GuardianRow[]; meta: PageMeta };
    filters: GuardianFilters;
    options: GuardiansOptions;
};

export default function VisitorsIndex({ guardians, filters, options }: Props) {
    const can = useCan();
    const canManage = can('visitors.manage');

    const [loading, setLoading] = useState(false);
    const [form, setForm] = useState<GuardianFormMode>(null);
    const [confirm, setConfirm] = useState<GuardianConfirmState>(null);
    const [confirmBusy, setConfirmBusy] = useState(false);
    const [confirmError, setConfirmError] = useState<string | null>(null);

    function queryFor(change: GuardiansQuery = {}) {
        const next = {
            search: filters.search,
            status: filters.status ?? '',
            sort: filters.sort as string,
            page: 1,
            ...change,
        };

        const params: Record<string, string | number> = {};
        if (next.search) params.search = next.search;
        if (next.status) params.status = next.status;
        if (next.sort && next.sort !== 'name') params.sort = next.sort;
        if (next.page > 1) params.page = next.page;

        return params;
    }

    // The current search, filter and page, so actions that re-render the list keep them.
    const listQuery = queryFor({ page: guardians.meta.current_page });

    function visit(change: GuardiansQuery, replace = true) {
        router.get(index.url(), queryFor(change), {
            only: ['guardians', 'filters'],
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

        const { kind, guardian } = confirm;

        setConfirmBusy(true);
        setConfirmError(null);

        router.post(
            (kind === 'deactivate' ? deactivate : reactivate).url(guardian.id),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors: Record<string, string>) =>
                    setConfirmError(
                        Object.values(errors)[0] ?? 'Something went wrong.',
                    ),
                onSuccess: () => {
                    toast.success(
                        kind === 'deactivate'
                            ? 'Guardian deactivated'
                            : 'Guardian reactivated',
                    );
                    setConfirm(null);
                },
                onFinish: () => setConfirmBusy(false),
            },
        );
    }

    return (
        <>
            <Head title="Visitors" />

            {!canManage && can('gate.guard_screen') && (
                <Link
                    href="/gate/guard"
                    className="mb-3 inline-block text-lg hover:underline"
                >
                    ‹ Back to guard screen
                </Link>
            )}

            <div className="flex flex-wrap items-center justify-between gap-4">
                <h1 className="text-3xl font-bold">Visitors Management</h1>
                <Link
                    href={studentsIndex.url()}
                    className="flex h-10 items-center gap-2 rounded-lg border border-black bg-white px-4 text-lg hover:bg-neutral-100"
                >
                    <Users className="size-5" />
                    Student Authorizations
                </Link>
            </div>

            <section className="mt-6 rounded-2xl border border-neutral-300 bg-white p-8">
                <GuardiansToolbar
                    filters={filters}
                    options={options}
                    onChange={(change) => visit(change)}
                    onAdd={
                        canManage
                            ? () => setForm({ kind: 'create' })
                            : undefined
                    }
                />

                <div
                    className="mt-8 overflow-x-auto transition-opacity"
                    style={{ opacity: loading ? 0.6 : 1 }}
                    aria-busy={loading}
                >
                    <GuardiansTable
                        rows={guardians.data}
                        canManage={canManage}
                        onEdit={(row) =>
                            setForm({ kind: 'edit', guardian: row })
                        }
                        onToggleActive={(row) => {
                            setConfirmError(null);
                            setConfirm({
                                kind: row.is_active
                                    ? 'deactivate'
                                    : 'reactivate',
                                guardian: row,
                            });
                        }}
                    />
                </div>

                <AccountsPagination
                    meta={guardians.meta}
                    shown={guardians.data.length}
                    noun="guardians"
                    disabled={loading}
                    onPage={(page) => visit({ page }, false)}
                />
            </section>

            <GuardianDialog
                mode={form}
                query={listQuery}
                onClose={() => setForm(null)}
            />

            <GuardianConfirmDialog
                state={confirm}
                busy={confirmBusy}
                error={confirmError}
                onConfirm={runConfirm}
                onCancel={() => setConfirm(null)}
            />
        </>
    );
}
