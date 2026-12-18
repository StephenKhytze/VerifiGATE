import { router } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    ChevronRight,
    Search,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { toast } from 'sonner';
import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import { GRAY, GREEN, RED } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { api, ApiError } from '@/lib/gate-api';
import type { EventItem, PaymentsPagePayload } from '@/types/events';

type Props = {
    event: EventItem | null;
    canMarkPayment: boolean;
    onClose: () => void;
};

/**
 * Searchable, paginated student payment status modal (/events/{event}/payments).
 * Supports individual and bulk paid/unpaid marking (events.mark_payment) with actor/timestamp audit.
 */
export default function EventPaymentsModal({
    event,
    canMarkPayment,
    onClose,
}: Props) {
    const [search, setSearch] = useState('');
    const [debouncedSearch, setDebouncedSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState<'all' | 'paid' | 'unpaid'>(
        'all',
    );
    const [page, setPage] = useState(1);
    const [payload, setPayload] = useState<PaymentsPagePayload | null>(null);
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            setDebouncedSearch(search);
            setPage(1);
        }, 250);
        return () => window.clearTimeout(timer);
    }, [search]);

    const loadPage = useCallback(async () => {
        if (!event) return;
        setLoading(true);
        try {
            const params = new URLSearchParams({
                page: String(page),
                status: statusFilter,
                per_page: '15',
            });
            if (debouncedSearch.trim()) {
                params.set('search', debouncedSearch.trim());
            }
            const data = await api<PaymentsPagePayload>(
                `/events/${event.id}/payments?${params.toString()}`,
            );
            setPayload(data);
            setSelectedIds([]);
        } catch (err) {
            toast.error(
                err instanceof ApiError
                    ? err.message
                    : 'Failed to load payment records',
            );
        } finally {
            setLoading(false);
        }
    }, [event, page, statusFilter, debouncedSearch]);

    useEffect(() => {
        if (event) {
            void loadPage();
        }
    }, [event, loadPage]);

    if (!event) {
        return null;
    }

    const rows = payload?.rows ?? [];
    const allOnPageSelected =
        rows.length > 0 &&
        rows.every((row) => selectedIds.includes(row.student_id));

    function toggleAllOnPage() {
        if (allOnPageSelected) {
            setSelectedIds([]);
        } else {
            setSelectedIds(rows.map((r) => r.student_id));
        }
    }

    function toggleRow(studentId: number) {
        setSelectedIds((prev) =>
            prev.includes(studentId)
                ? prev.filter((id) => id !== studentId)
                : [...prev, studentId],
        );
    }

    async function applyPayment(studentIds: number[], isPaid: boolean) {
        if (!event || studentIds.length === 0 || !canMarkPayment) return;
        setBusy(true);
        try {
            const params = new URLSearchParams({
                page: String(page),
                status: statusFilter,
                per_page: '15',
            });
            if (debouncedSearch.trim()) {
                params.set('search', debouncedSearch.trim());
            }
            const updated = await api<PaymentsPagePayload>(
                `/events/${event.id}/payments?${params.toString()}`,
                {
                    method: 'POST',
                    body: JSON.stringify({
                        student_ids: studentIds,
                        is_paid: isPaid,
                    }),
                },
            );
            setPayload(updated);
            setSelectedIds([]);
            toast.success(
                isPaid
                    ? `Marked ${studentIds.length} student(s) as paid`
                    : `Marked ${studentIds.length} student(s) as unpaid`,
            );
            router.reload({ only: ['events', 'upcomingMajor'] });
        } catch (err) {
            toast.error(
                err instanceof ApiError
                    ? err.message
                    : 'Could not update payment status',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                style={DIALOG_STYLE}
                className={`${DIALOG_CLASS} max-h-[90vh] overflow-y-auto sm:max-w-4xl`}
            >
                <div className="border-b border-neutral-200 px-6 py-5">
                    <DialogTitle className="text-2xl font-bold">
                        Event Payments — {event.name}
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-base text-neutral-600">
                        Record ticket payment status per student. Students
                        without a payment record are treated as unpaid at the
                        gate.
                    </DialogDescription>
                </div>

                <div className="space-y-4 p-6">
                    {payload && (
                        <div className="grid grid-cols-3 gap-3 text-center">
                            <div className="rounded-xl border border-neutral-200 bg-neutral-50 p-3">
                                <div className="text-xs font-semibold uppercase text-neutral-500">
                                    Total Students
                                </div>
                                <div className="text-2xl font-bold">
                                    {payload.summary.total_students.toLocaleString()}
                                </div>
                            </div>
                            <div className="rounded-xl border border-neutral-200 bg-[#F3FAF3] p-3">
                                <div
                                    className="text-xs font-semibold uppercase"
                                    style={{ color: GREEN }}
                                >
                                    Paid
                                </div>
                                <div
                                    className="text-2xl font-bold"
                                    style={{ color: GREEN }}
                                >
                                    {payload.summary.paid.toLocaleString()}
                                </div>
                            </div>
                            <div className="rounded-xl border border-neutral-200 bg-neutral-50 p-3">
                                <div
                                    className="text-xs font-semibold uppercase"
                                    style={{ color: RED }}
                                >
                                    Unpaid
                                </div>
                                <div
                                    className="text-2xl font-bold"
                                    style={{ color: RED }}
                                >
                                    {payload.summary.unpaid.toLocaleString()}
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative w-64">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-400" />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Search name or student no."
                                    className="h-10 w-full rounded-lg border border-neutral-300 pr-3 pl-9 text-sm focus:border-neutral-500 focus:outline-none"
                                />
                            </label>
                            <select
                                value={statusFilter}
                                onChange={(e) => {
                                    setStatusFilter(
                                        e.target.value as
                                            | 'all'
                                            | 'paid'
                                            | 'unpaid',
                                    );
                                    setPage(1);
                                }}
                                className="h-10 rounded-lg border border-neutral-300 bg-white px-3 text-sm"
                            >
                                <option value="all">All Statuses</option>
                                <option value="paid">Paid Only</option>
                                <option value="unpaid">Unpaid Only</option>
                            </select>
                        </div>

                        {canMarkPayment && selectedIds.length > 0 && (
                            <div className="flex items-center gap-2">
                                <span className="text-sm font-medium text-neutral-600">
                                    {selectedIds.length} selected:
                                </span>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() =>
                                        applyPayment(selectedIds, true)
                                    }
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-lg px-3 py-1.5 text-sm font-semibold text-white"
                                    style={{ backgroundColor: GREEN }}
                                >
                                    <Check className="size-4" />
                                    Mark Paid
                                </button>
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() =>
                                        applyPayment(selectedIds, false)
                                    }
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-lg px-3 py-1.5 text-sm font-semibold text-white"
                                    style={{ backgroundColor: RED }}
                                >
                                    <X className="size-4" />
                                    Mark Unpaid
                                </button>
                            </div>
                        )}
                    </div>

                    <div className="overflow-x-auto rounded-xl border border-neutral-200">
                        <table className="w-full border-collapse text-left text-sm">
                            <thead
                                className="border-b border-neutral-200 bg-neutral-50"
                                style={{ color: GRAY }}
                            >
                                <tr>
                                    {canMarkPayment && (
                                        <th className="w-10 px-3 py-3">
                                            <input
                                                type="checkbox"
                                                checked={allOnPageSelected}
                                                onChange={toggleAllOnPage}
                                                aria-label="Select all students on page"
                                                className="size-4 accent-[#2B8132]"
                                            />
                                        </th>
                                    )}
                                    <th className="px-3 py-3 font-medium">
                                        Student
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Student No.
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Program / Section
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Status
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Marked By
                                    </th>
                                    {canMarkPayment && (
                                        <th className="px-3 py-3 text-right font-medium">
                                            Action
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {loading && rows.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={canMarkPayment ? 7 : 5}
                                            className="py-8 text-center text-neutral-500"
                                        >
                                            Loading students...
                                        </td>
                                    </tr>
                                )}
                                {!loading && rows.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={canMarkPayment ? 7 : 5}
                                            className="py-8 text-center text-neutral-500"
                                        >
                                            No matching students found.
                                        </td>
                                    </tr>
                                )}
                                {rows.map((row) => (
                                    <tr
                                        key={row.student_id}
                                        className="border-b border-neutral-200 last:border-b-0"
                                    >
                                        {canMarkPayment && (
                                            <td className="px-3 py-3">
                                                <input
                                                    type="checkbox"
                                                    checked={selectedIds.includes(
                                                        row.student_id,
                                                    )}
                                                    onChange={() =>
                                                        toggleRow(
                                                            row.student_id,
                                                        )
                                                    }
                                                    aria-label={`Select ${row.name}`}
                                                    className="size-4 accent-[#2B8132]"
                                                />
                                            </td>
                                        )}
                                        <td className="px-3 py-3 font-medium">
                                            {row.name}
                                        </td>
                                        <td className="px-3 py-3">
                                            {row.student_number}
                                        </td>
                                        <td className="px-3 py-3 text-neutral-600">
                                            {row.section}
                                        </td>
                                        <td className="px-3 py-3">
                                            <span
                                                className="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold text-white"
                                                style={{
                                                    backgroundColor: row.is_paid
                                                        ? GREEN
                                                        : '#737373',
                                                }}
                                            >
                                                {row.is_paid ? 'Paid' : 'Unpaid'}
                                            </span>
                                        </td>
                                        <td className="px-3 py-3 text-xs text-neutral-600">
                                            {row.marked_by ? (
                                                <div>
                                                    <div className="font-medium text-neutral-800">
                                                        {row.marked_by}
                                                    </div>
                                                    {row.marked_at && (
                                                        <div>
                                                            {row.marked_at}
                                                        </div>
                                                    )}
                                                </div>
                                            ) : (
                                                '—'
                                            )}
                                        </td>
                                        {canMarkPayment && (
                                            <td className="px-3 py-3 text-right">
                                                <button
                                                    type="button"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        applyPayment(
                                                            [row.student_id],
                                                            !row.is_paid,
                                                        )
                                                    }
                                                    className="cursor-pointer rounded-md border border-neutral-300 bg-white px-2.5 py-1 text-xs font-semibold hover:bg-neutral-100 disabled:opacity-40"
                                                >
                                                    {row.is_paid
                                                        ? 'Set Unpaid'
                                                        : 'Mark Paid'}
                                                </button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {payload && payload.pagination.last_page > 1 && (
                        <div className="flex items-center justify-between pt-2 text-sm text-neutral-600">
                            <span>
                                Page {payload.pagination.current_page} of{' '}
                                {payload.pagination.last_page} (
                                {payload.pagination.total} students)
                            </span>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    disabled={page <= 1 || loading}
                                    onClick={() => setPage((p) => p - 1)}
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-neutral-300 bg-white px-3 py-1.5 disabled:opacity-40"
                                >
                                    <ChevronLeft className="size-4" />
                                    Prev
                                </button>
                                <button
                                    type="button"
                                    disabled={
                                        page >= payload.pagination.last_page ||
                                        loading
                                    }
                                    onClick={() => setPage((p) => p + 1)}
                                    className="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-neutral-300 bg-white px-3 py-1.5 disabled:opacity-40"
                                >
                                    Next
                                    <ChevronRight className="size-4" />
                                </button>
                            </div>
                        </div>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
