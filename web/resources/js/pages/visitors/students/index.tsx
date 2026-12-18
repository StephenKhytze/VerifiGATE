import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AccountsPagination from '@/components/accounts/accounts-pagination';
import { GRAY } from '@/components/reports/colors';
import StudentsTable from '@/components/visitors/students-table';
import StudentsToolbar from '@/components/visitors/students-toolbar';
import { useCan } from '@/hooks/use-can';
import { index as visitorsIndex } from '@/routes/visitors';
import { index as studentsIndex } from '@/routes/visitors/students';
import type {
    PageMeta,
    StudentFilters,
    StudentRow,
    StudentsOptions,
    StudentsQuery,
} from '@/types/visitors';

type Props = {
    students: { data: StudentRow[]; meta: PageMeta };
    filters: StudentFilters;
    options: StudentsOptions;
};

export default function StudentAuthorizationsIndex({
    students,
    filters,
    options,
}: Props) {
    const can = useCan();
    const [loading, setLoading] = useState(false);

    function queryFor(change: StudentsQuery = {}) {
        const next = {
            search: filters.search,
            level: filters.level ?? '',
            page: 1,
            ...change,
        };

        const params: Record<string, string | number> = {};
        if (next.search) params.search = next.search;
        if (next.level) params.level = next.level;
        if (next.page > 1) params.page = next.page;

        return params;
    }

    function visit(change: StudentsQuery, replace = true) {
        router.get(studentsIndex.url(), queryFor(change), {
            only: ['students', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    return (
        <>
            <Head title="Student Authorizations" />

            <Link
                href={visitorsIndex.url()}
                className="mb-3 inline-block text-lg hover:underline"
            >
                ‹ Visitors Management
            </Link>

            <h1 className="text-3xl font-bold">Student Authorizations</h1>
            <p className="mt-1 text-lg" style={{ color: GRAY }}>
                Elementary and junior-high students enrolled this school year.
            </p>

            <section className="mt-6 rounded-2xl border border-neutral-300 bg-white p-8">
                <StudentsToolbar
                    filters={filters}
                    options={options}
                    onChange={(change) => visit(change)}
                />

                <div
                    className="mt-8 overflow-x-auto transition-opacity"
                    style={{ opacity: loading ? 0.6 : 1 }}
                    aria-busy={loading}
                >
                    <StudentsTable
                        rows={students.data}
                        canManage={can('visitors.manage')}
                    />
                </div>

                <AccountsPagination
                    meta={students.meta}
                    shown={students.data.length}
                    noun="students"
                    disabled={loading}
                    onPage={(page) => visit({ page }, false)}
                />
            </section>
        </>
    );
}
