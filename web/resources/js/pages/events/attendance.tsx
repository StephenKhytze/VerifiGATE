import { Head, router } from '@inertiajs/react';
import {
    ArrowUpDown,
    Calendar,
    ChevronDown,
    ChevronRight,
    Download,
    Search,
    Users,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { GRAY, GREEN } from '@/components/reports/colors';
import type { EventAttendancePageProps } from '@/types/events';

type SortCol =
    | 'name'
    | 'student_number'
    | 'department'
    | 'entry_time'
    | 'exit_time';

/**
 * Faculty Event Attendance page (/events/attendance, ReportsLayout, permission: events.view).
 * Backend: EventAttendanceController -> EventAttendanceService::pagePayload().
 * Switches automatically between the live attendee table (ongoing event) and expandable
 * archived events (idle), exposing only name, identifier, department/program, and times.
 */
export default function EventAttendancePage({
    mode,
    filters,
    ongoingEvent,
    attendees,
    archive,
}: EventAttendancePageProps) {
    const [draftSearch, setDraftSearch] = useState(filters.search);
    const [expandedId, setExpandedId] = useState<number | null>(
        archive[0]?.id ?? null,
    );

    useEffect(() => {
        setDraftSearch(filters.search);
    }, [filters.search]);

    useEffect(() => {
        if (mode !== 'ongoing') return;
        const timer = window.setTimeout(() => {
            if (draftSearch !== filters.search) {
                visit({ search: draftSearch });
            }
        }, 250);
        return () => window.clearTimeout(timer);
    }, [draftSearch, filters.search, mode]);

    function visit(next: {
        search?: string;
        sort_by?: SortCol;
        sort_dir?: 'asc' | 'desc';
    }) {
        router.get(
            '/events/attendance',
            {
                search: next.search ?? filters.search,
                sort_by: next.sort_by ?? filters.sort_by,
                sort_dir: next.sort_dir ?? filters.sort_dir,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    function toggleSort(column: SortCol) {
        const nextDir =
            filters.sort_by === column && filters.sort_dir === 'asc'
                ? 'desc'
                : 'asc';
        visit({ sort_by: column, sort_dir: nextDir });
    }

    function exportUrl(eventId?: number): string {
        const params = new URLSearchParams();
        if (eventId !== undefined) {
            params.set('event_id', String(eventId));
        } else {
            if (filters.search) params.set('search', filters.search);
            params.set('sort_by', filters.sort_by);
            params.set('sort_dir', filters.sort_dir);
        }
        return `/events/attendance/export?${params.toString()}`;
    }

    return (
        <>
            <Head title="Event Attendance" />

            <div className="space-y-6 pb-16">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold">
                            Event Attendance
                        </h1>
                        <p className="text-base" style={{ color: GRAY }}>
                            {mode === 'ongoing'
                                ? 'Live attendance log for the currently active event.'
                                : 'No ongoing event right now — browse archived events by date.'}
                        </p>
                    </div>

                    {mode === 'ongoing' && ongoingEvent && (
                        <a
                            href={exportUrl()}
                            className="inline-flex items-center gap-2 rounded-xl px-5 py-2.5 text-base font-semibold text-white shadow-xs"
                            style={{ backgroundColor: GREEN }}
                        >
                            <Download className="size-4" />
                            Export CSV
                        </a>
                    )}
                </div>

                {mode === 'ongoing' && ongoingEvent ? (
                    <section className="rounded-2xl border border-neutral-300 bg-white p-6">
                        <div className="mb-5 flex flex-wrap items-center justify-between gap-4 border-b border-neutral-200 pb-4">
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <span
                                        className="rounded-full px-3 py-0.5 text-xs font-bold text-white"
                                        style={{ backgroundColor: GREEN }}
                                    >
                                        ONGOING EVENT
                                    </span>
                                    <span className="rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs font-medium text-neutral-700">
                                        {ongoingEvent.event_type_label}
                                    </span>
                                </div>
                                <h2 className="mt-2 text-2xl font-bold">
                                    {ongoingEvent.name}
                                </h2>
                                <p
                                    className="text-sm"
                                    style={{ color: GRAY }}
                                >
                                    {ongoingEvent.event_date_label}
                                    {ongoingEvent.start_time &&
                                        ongoingEvent.end_time &&
                                        ` • ${ongoingEvent.start_time}–${ongoingEvent.end_time}`}
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-4">
                                <div className="rounded-xl border border-neutral-200 bg-neutral-50 px-4 py-2 text-center">
                                    <div
                                        className="text-xs font-semibold uppercase"
                                        style={{ color: GRAY }}
                                    >
                                        Participants
                                    </div>
                                    <div
                                        className="text-2xl font-bold"
                                        style={{ color: GREEN }}
                                    >
                                        {ongoingEvent.total_attendees.toLocaleString()}
                                    </div>
                                </div>

                                <label className="relative w-64">
                                    <span className="sr-only">
                                        Search event attendance
                                    </span>
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-neutral-400" />
                                    <input
                                        type="text"
                                        value={draftSearch}
                                        onChange={(e) =>
                                            setDraftSearch(e.target.value)
                                        }
                                        placeholder="Search name, ID, or department"
                                        className="h-10 w-full rounded-lg border border-neutral-300 pr-3 pl-9 text-sm focus:border-neutral-500 focus:outline-none"
                                    />
                                </label>
                            </div>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full border-collapse text-left text-sm">
                                <thead
                                    className="border-b border-neutral-200"
                                    style={{ color: GRAY }}
                                >
                                    <tr>
                                        {(
                                            [
                                                ['name', 'Name'],
                                                [
                                                    'student_number',
                                                    'Student / ID No.',
                                                ],
                                                [
                                                    'department',
                                                    'Department / Program',
                                                ],
                                                ['entry_time', 'Entry Time'],
                                                ['exit_time', 'Exit Time'],
                                            ] as Array<[SortCol, string]>
                                        ).map(([col, label]) => (
                                            <th
                                                key={col}
                                                className="px-3 py-3 font-medium"
                                            >
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        toggleSort(col)
                                                    }
                                                    className="inline-flex cursor-pointer items-center gap-1 hover:text-neutral-900"
                                                >
                                                    <span>{label}</span>
                                                    <ArrowUpDown className="size-3.5" />
                                                </button>
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {attendees.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan={5}
                                                className="py-8 text-center"
                                                style={{ color: GRAY }}
                                            >
                                                No participants recorded yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        attendees.map((row) => (
                                            <tr
                                                key={row.id}
                                                className="border-b border-neutral-200 last:border-b-0"
                                            >
                                                <td className="px-3 py-3 font-semibold">
                                                    {row.name}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {row.student_number}
                                                </td>
                                                <td className="px-3 py-3 text-neutral-600">
                                                    {row.department}
                                                </td>
                                                <td className="px-3 py-3">
                                                    {row.entry_time}
                                                </td>
                                                <td className="px-3 py-3 text-neutral-600">
                                                    {row.exit_time ?? '—'}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ) : (
                    <section className="rounded-2xl border border-neutral-300 bg-white p-6">
                        <div className="mb-4 flex items-center gap-2">
                            <Calendar
                                className="size-6"
                                style={{ color: GREEN }}
                            />
                            <h2 className="text-2xl font-bold">
                                Archived Events
                            </h2>
                        </div>

                        {archive.length === 0 ? (
                            <p
                                className="py-8 text-center text-lg"
                                style={{ color: GRAY }}
                            >
                                No past events recorded yet.
                            </p>
                        ) : (
                            <div className="divide-y divide-neutral-200">
                                {archive.map((ev) => {
                                    const open = expandedId === ev.id;
                                    return (
                                        <div key={ev.id} className="py-4">
                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setExpandedId(
                                                            open ? null : ev.id,
                                                        )
                                                    }
                                                    className="flex cursor-pointer items-center gap-3 text-left"
                                                >
                                                    {open ? (
                                                        <ChevronDown className="size-5 text-neutral-600" />
                                                    ) : (
                                                        <ChevronRight className="size-5 text-neutral-600" />
                                                    )}
                                                    <div>
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <span className="text-xl font-bold">
                                                                {ev.name}
                                                            </span>
                                                            <span className="rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs font-medium text-neutral-700">
                                                                {
                                                                    ev.event_type_label
                                                                }
                                                            </span>
                                                            {ev.is_cancelled && (
                                                                <span className="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">
                                                                    Cancelled
                                                                </span>
                                                            )}
                                                        </div>
                                                        <div
                                                            className="text-sm"
                                                            style={{
                                                                color: GRAY,
                                                            }}
                                                        >
                                                            {
                                                                ev.event_date_label
                                                            }
                                                            {ev.start_time &&
                                                                ev.end_time &&
                                                                ` • ${ev.start_time}–${ev.end_time}`}
                                                        </div>
                                                    </div>
                                                </button>

                                                <div className="flex items-center gap-3">
                                                    <div className="inline-flex items-center gap-1.5 rounded-lg bg-neutral-100 px-3 py-1.5 text-sm font-semibold">
                                                        <Users className="size-4" />
                                                        {ev.total_attendees.toLocaleString()}{' '}
                                                        attendees
                                                    </div>
                                                    <a
                                                        href={exportUrl(ev.id)}
                                                        className="inline-flex items-center gap-1 rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-neutral-50"
                                                    >
                                                        <Download className="size-4" />
                                                        CSV
                                                    </a>
                                                </div>
                                            </div>

                                            {open && (
                                                <div className="mt-4 ml-8 space-y-4 rounded-xl border border-neutral-200 bg-neutral-50 p-4">
                                                    <div>
                                                        <div className="mb-2 text-xs font-bold uppercase text-neutral-500">
                                                            Participating
                                                            Departments /
                                                            Programs
                                                        </div>
                                                        {ev.departments
                                                            .length === 0 ? (
                                                            <p
                                                                className="text-sm"
                                                                style={{
                                                                    color: GRAY,
                                                                }}
                                                            >
                                                                No participating
                                                                departments
                                                                recorded.
                                                            </p>
                                                        ) : (
                                                            <div className="flex flex-wrap gap-2">
                                                                {ev.departments.map(
                                                                    (d) => (
                                                                        <span
                                                                            key={
                                                                                d.department
                                                                            }
                                                                            className="rounded-lg border border-neutral-200 bg-white px-3 py-1.5 text-sm font-medium"
                                                                        >
                                                                            {
                                                                                d.department
                                                                            }
                                                                            :{' '}
                                                                            <strong
                                                                                style={{
                                                                                    color: GREEN,
                                                                                }}
                                                                            >
                                                                                {
                                                                                    d.attendees
                                                                                }
                                                                            </strong>
                                                                        </span>
                                                                    ),
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>

                                                    <div className="overflow-x-auto rounded-lg border border-neutral-200 bg-white">
                                                        <table className="w-full border-collapse text-left text-sm">
                                                            <thead
                                                                className="border-b border-neutral-200 bg-neutral-50"
                                                                style={{
                                                                    color: GRAY,
                                                                }}
                                                            >
                                                                <tr>
                                                                    <th className="px-3 py-2 font-medium">
                                                                        Name
                                                                    </th>
                                                                    <th className="px-3 py-2 font-medium">
                                                                        Student /
                                                                        ID No.
                                                                    </th>
                                                                    <th className="px-3 py-2 font-medium">
                                                                        Department
                                                                        / Program
                                                                    </th>
                                                                    <th className="px-3 py-2 font-medium">
                                                                        Entry
                                                                        Time
                                                                    </th>
                                                                    <th className="px-3 py-2 font-medium">
                                                                        Exit
                                                                        Time
                                                                    </th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {ev.attendees
                                                                    .length ===
                                                                0 ? (
                                                                    <tr>
                                                                        <td
                                                                            colSpan={
                                                                                5
                                                                            }
                                                                            className="py-5 text-center"
                                                                            style={{
                                                                                color: GRAY,
                                                                            }}
                                                                        >
                                                                            No
                                                                            attendance
                                                                            records
                                                                            logged.
                                                                        </td>
                                                                    </tr>
                                                                ) : (
                                                                    ev.attendees.map(
                                                                        (
                                                                            row,
                                                                        ) => (
                                                                            <tr
                                                                                key={
                                                                                    row.id
                                                                                }
                                                                                className="border-b border-neutral-200 last:border-b-0"
                                                                            >
                                                                                <td className="px-3 py-2 font-semibold">
                                                                                    {
                                                                                        row.name
                                                                                    }
                                                                                </td>
                                                                                <td className="px-3 py-2">
                                                                                    {
                                                                                        row.student_number
                                                                                    }
                                                                                </td>
                                                                                <td className="px-3 py-2 text-neutral-600">
                                                                                    {
                                                                                        row.department
                                                                                    }
                                                                                </td>
                                                                                <td className="px-3 py-2">
                                                                                    {
                                                                                        row.entry_time
                                                                                    }
                                                                                </td>
                                                                                <td className="px-3 py-2 text-neutral-600">
                                                                                    {row.exit_time ??
                                                                                        '—'}
                                                                                </td>
                                                                            </tr>
                                                                        ),
                                                                    )
                                                                )}
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}
