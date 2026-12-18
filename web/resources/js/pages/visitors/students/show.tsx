import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { GRAY, GREEN, RED } from '@/components/reports/colors';
import AuthorizationConfirmDialog from '@/components/visitors/authorization-confirm-dialog';
import AuthorizationDialog from '@/components/visitors/authorization-dialog';
import { useCan } from '@/hooks/use-can';
import { remove } from '@/routes/visitors/authorizations';
import { index as studentsIndex } from '@/routes/visitors/students';
import type {
    AuthorizationLimit,
    AuthorizationRow,
    PanelStudent,
} from '@/types/visitors';

type Props = {
    student: PanelStudent;
    authorizations: AuthorizationRow[];
    limit: AuthorizationLimit;
};

export default function StudentAuthorizationsShow({
    student,
    authorizations,
    limit,
}: Props) {
    const can = useCan();
    const canManage = can('visitors.manage');

    const [adding, setAdding] = useState(false);
    const [confirm, setConfirm] = useState<AuthorizationRow | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const full = limit.used >= limit.max;
    const slotsLeft = Math.max(0, limit.max - limit.used);

    function runRemove() {
        if (!confirm) {
            return;
        }

        setBusy(true);
        setError(null);

        router.post(
            remove.url(confirm.id),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    toast.success('Authorization removed');
                    setConfirm(null);
                },
                onError: (errors: Record<string, string>) =>
                    setError(
                        Object.values(errors)[0] ?? 'Something went wrong.',
                    ),
                onFinish: () => setBusy(false),
            },
        );
    }

    return (
        <>
            <Head title="Student Authorizations" />

            <Link
                href={studentsIndex.url()}
                className="mb-3 inline-block text-lg hover:underline"
            >
                ‹ Student Authorizations
            </Link>

            <section className="rounded-2xl border border-neutral-300 bg-white p-8">
                <div className="flex flex-wrap items-start justify-between gap-6">
                    <div>
                        <h1 className="text-3xl font-bold">{student.name}</h1>
                        <p className="mt-2 text-xl font-semibold">
                            Student Number: {student.student_number}
                        </p>
                        <p className="text-xl">{student.section ?? '—'}</p>
                    </div>

                    <div className="flex flex-col items-end gap-3">
                        <div className="flex items-center gap-3 text-xl">
                            <span className="flex gap-1.5" aria-hidden="true">
                                {Array.from({ length: limit.max }).map(
                                    (_, index) => (
                                        <i
                                            key={index}
                                            className="block size-4 rounded-full border-2 border-[#15325A]"
                                            style={{
                                                backgroundColor:
                                                    index < limit.used
                                                        ? '#15325A'
                                                        : '#fff',
                                            }}
                                        />
                                    ),
                                )}
                            </span>
                            {limit.used} of {limit.max} authorizations used
                        </div>
                        {canManage && (
                            <button
                                type="button"
                                disabled={full}
                                title={
                                    full
                                        ? `This student already has the maximum of ${limit.max} active authorizations.`
                                        : undefined
                                }
                                onClick={() => setAdding(true)}
                                className="flex h-10 items-center gap-2 rounded-lg px-4 text-lg font-semibold text-white shadow-sm hover:brightness-95 disabled:opacity-50 disabled:hover:brightness-100"
                                style={{ backgroundColor: GREEN }}
                            >
                                <Plus className="size-5" />
                                Add Authorization
                            </button>
                        )}
                    </div>
                </div>

                <div className="mt-8 overflow-x-auto">
                    <table className="w-full text-left text-lg">
                        <thead style={{ color: GRAY }}>
                            <tr className="border-b border-neutral-300">
                                <th className="pr-4 pb-3 font-normal">
                                    Guardian
                                </th>
                                <th className="pr-4 pb-3 font-normal">
                                    Relationship
                                </th>
                                <th className="pr-4 pb-3 font-normal">Role</th>
                                <th className="pr-4 pb-3 font-normal">
                                    Status
                                </th>
                                {canManage && (
                                    <th className="pb-3 font-normal">
                                        Actions
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {authorizations.map((row) => (
                                <tr
                                    key={row.id}
                                    className="border-b border-neutral-300"
                                >
                                    <td className="py-4 pr-4">
                                        {row.guardian}
                                    </td>
                                    <td className="py-4 pr-4">
                                        {row.relationship ?? '—'}
                                    </td>
                                    <td className="py-4 pr-4">
                                        {row.assigned ? (
                                            <span
                                                className="rounded-full border-2 px-3 py-0.5 text-sm font-semibold"
                                                style={{
                                                    borderColor: GREEN,
                                                    color: GREEN,
                                                }}
                                            >
                                                Assigned guardian
                                            </span>
                                        ) : (
                                            <span style={{ color: GRAY }}>
                                                —
                                            </span>
                                        )}
                                    </td>
                                    <td className="py-4 pr-4">
                                        {row.guardian_active ? (
                                            'Active'
                                        ) : (
                                            <span className="rounded-full bg-neutral-200 px-2 py-0.5 text-sm text-neutral-600">
                                                Guardian inactive
                                            </span>
                                        )}
                                    </td>
                                    {canManage && (
                                        <td className="py-4">
                                            {row.assigned ? (
                                                <span style={{ color: GRAY }}>
                                                    —
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setError(null);
                                                        setConfirm(row);
                                                    }}
                                                    className="h-10 rounded-md border bg-white px-4 text-lg transition-colors hover:text-white"
                                                    style={{
                                                        borderColor: RED,
                                                        color: RED,
                                                    }}
                                                    onMouseEnter={(event) => {
                                                        event.currentTarget.style.backgroundColor =
                                                            RED;
                                                        event.currentTarget.style.color =
                                                            '#fff';
                                                    }}
                                                    onMouseLeave={(event) => {
                                                        event.currentTarget.style.backgroundColor =
                                                            '#fff';
                                                        event.currentTarget.style.color =
                                                            RED;
                                                    }}
                                                >
                                                    Remove
                                                </button>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            ))}
                            {slotsLeft > 0 && (
                                <tr className="border-b-2 border-dashed border-neutral-300">
                                    <td
                                        colSpan={canManage ? 5 : 4}
                                        className="py-4"
                                        style={{ color: GRAY }}
                                    >
                                        {slotsLeft}{' '}
                                        {slotsLeft === 1 ? 'slot' : 'slots'}{' '}
                                        available
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            <AuthorizationDialog
                open={adding}
                studentId={student.id}
                studentName={student.name}
                onClose={() => setAdding(false)}
            />

            <AuthorizationConfirmDialog
                authorization={confirm}
                studentName={student.name}
                busy={busy}
                error={error}
                onConfirm={runRemove}
                onCancel={() => setConfirm(null)}
            />
        </>
    );
}
