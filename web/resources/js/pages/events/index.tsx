import { Head } from '@inertiajs/react';
import {
    Calendar as CalendarIcon,
    ChevronLeft,
    ChevronRight,
    Plus,
    Ticket,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import EventArchiveSection from '@/components/events/event-archive-section';
import EventDetailsModal from '@/components/events/event-details-modal';
import EventPaymentsModal from '@/components/events/event-payments-modal';
import { GRAY, GREEN, NAVY } from '@/components/reports/colors';
import { useCan } from '@/hooks/use-can';
import type { EventItem, EventsPageProps } from '@/types/events';

const WEEKDAYS = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];

function parseDate(iso: string): Date {
    const [y, m, d] = iso.split('-').map(Number);
    return new Date(y, (m || 1) - 1, d || 1);
}

function formatIso(year: number, monthIndex: number, day: number): string {
    return `${year}-${String(monthIndex + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}

/**
 * Admin Event Management page (/events, ReportsLayout).
 * Backend: EventManagementController@index -> EventManagementService::pagePayload().
 * Includes Upcoming Major Events shortcuts, double-click calendar, EventDetailsModal,
 * EventPaymentsModal (events.mark_payment), and expandable Attendance Archive.
 */
export default function EventsIndex({
    today,
    events,
    upcomingMajor,
    archive,
    exemptionTypes,
    departments,
}: EventsPageProps) {
    const can = useCan();
    const canManage = can('events.manage');
    const canMarkPayment = can('events.mark_payment');

    const initial = parseDate(today);
    const [viewYear, setViewYear] = useState(initial.getFullYear());
    const [viewMonth, setViewMonth] = useState(initial.getMonth());
    const [modalMode, setModalMode] = useState<
        | { kind: 'create'; date: string }
        | { kind: 'edit'; event: EventItem }
        | null
    >(null);
    const [paymentsEvent, setPaymentsEvent] = useState<EventItem | null>(null);

    const eventsByDate = useMemo(() => {
        const map = new Map<string, EventItem[]>();
        for (const ev of events) {
            const list = map.get(ev.event_date) ?? [];
            list.push(ev);
            map.set(ev.event_date, list);
        }
        return map;
    }, [events]);

    const calendarCells = useMemo(() => {
        const firstDay = new Date(viewYear, viewMonth, 1);
        const startOffset = firstDay.getDay();
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
        const cells: Array<{ iso: string | null; day: number | null }> = [];

        for (let i = 0; i < startOffset; i++) {
            cells.push({ iso: null, day: null });
        }
        for (let day = 1; day <= daysInMonth; day++) {
            cells.push({ iso: formatIso(viewYear, viewMonth, day), day });
        }
        while (cells.length % 7 !== 0) {
            cells.push({ iso: null, day: null });
        }
        return cells;
    }, [viewYear, viewMonth]);

    const monthLabel = new Date(viewYear, viewMonth, 1).toLocaleDateString(
        'en-US',
        { month: 'long', year: 'numeric' },
    );

    function shiftMonth(delta: number) {
        const next = new Date(viewYear, viewMonth + delta, 1);
        setViewYear(next.getFullYear());
        setViewMonth(next.getMonth());
    }

    return (
        <>
            <Head title="Event Management" />

            <div className="space-y-6 pb-16">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-3xl font-bold">
                            Event Management
                        </h1>
                        <p className="text-base" style={{ color: GRAY }}>
                            Double-click any calendar date to schedule an event,
                            manage attire rules, and record ticket payments.
                        </p>
                    </div>
                    {canManage && (
                        <button
                            type="button"
                            onClick={() =>
                                setModalMode({ kind: 'create', date: today })
                            }
                            className="inline-flex cursor-pointer items-center gap-2 rounded-xl px-5 py-2.5 text-lg font-semibold text-white shadow-xs"
                            style={{ backgroundColor: GREEN }}
                        >
                            <Plus className="size-5" />
                            Create Event
                        </button>
                    )}
                </div>

                {/* Upcoming Major Events Shortcuts */}
                <section className="rounded-2xl border border-neutral-300 bg-white p-6">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-2xl font-bold">
                            Upcoming Major Events
                        </h2>
                        <span className="text-sm" style={{ color: GRAY }}>
                            Quick access to ticketed &amp; school-wide events
                        </span>
                    </div>

                    {upcomingMajor.length === 0 ? (
                        <p className="text-base" style={{ color: GRAY }}>
                            No upcoming major events scheduled yet.
                        </p>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {upcomingMajor.map((ev) => (
                                <div
                                    key={ev.id}
                                    className="flex flex-col justify-between rounded-xl border border-neutral-200 bg-neutral-50 p-4"
                                >
                                    <div>
                                        <div className="flex items-start justify-between gap-2">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setModalMode({
                                                        kind: 'edit',
                                                        event: ev,
                                                    })
                                                }
                                                className="cursor-pointer text-left text-lg font-bold hover:underline"
                                            >
                                                {ev.name}
                                            </button>
                                            {ev.is_active && (
                                                <span
                                                    className="rounded-full px-2 py-0.5 text-xs font-semibold text-white"
                                                    style={{
                                                        backgroundColor: GREEN,
                                                    }}
                                                >
                                                    Live
                                                </span>
                                            )}
                                        </div>
                                        <div
                                            className="mt-1 text-sm"
                                            style={{ color: GRAY }}
                                        >
                                            {ev.event_date_label}
                                            {ev.start_time &&
                                                ev.end_time &&
                                                ` • ${ev.start_time}–${ev.end_time}`}
                                        </div>
                                        <div className="mt-2 flex flex-wrap gap-1.5 text-xs">
                                            <span className="rounded-md bg-white px-2 py-0.5 font-medium text-neutral-700 ring-1 ring-neutral-200">
                                                {ev.requires_ticket
                                                    ? 'Ticket Required'
                                                    : 'No Ticket'}
                                            </span>
                                            <span className="rounded-md bg-white px-2 py-0.5 font-medium text-neutral-700 ring-1 ring-neutral-200">
                                                {ev.requires_uniform_check
                                                    ? 'Uniform Check'
                                                    : 'Uniform Skipped'}
                                            </span>
                                        </div>
                                    </div>

                                    <div className="mt-4 flex items-center justify-between gap-2 border-t border-neutral-200 pt-3">
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setModalMode({
                                                    kind: 'edit',
                                                    event: ev,
                                                })
                                            }
                                            className="cursor-pointer text-sm font-semibold hover:underline"
                                            style={{ color: NAVY }}
                                        >
                                            Event Details
                                        </button>
                                        {ev.requires_ticket && canMarkPayment && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setPaymentsEvent(ev)
                                                }
                                                className="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-neutral-300 bg-white px-2.5 py-1 text-xs font-semibold hover:bg-neutral-100"
                                            >
                                                <Ticket className="size-3.5" />
                                                Payments ({ev.paid_count ?? 0})
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                {/* Event Calendar */}
                <section className="rounded-2xl border border-neutral-300 bg-white p-6">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <CalendarIcon
                                className="size-6"
                                style={{ color: GREEN }}
                            />
                            <h2 className="text-2xl font-bold">{monthLabel}</h2>
                        </div>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => {
                                    setViewYear(initial.getFullYear());
                                    setViewMonth(initial.getMonth());
                                }}
                                className="cursor-pointer rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-neutral-50"
                            >
                                Today
                            </button>
                            <button
                                type="button"
                                aria-label="Previous month"
                                onClick={() => shiftMonth(-1)}
                                className="cursor-pointer rounded-lg border border-neutral-300 bg-white p-1.5 hover:bg-neutral-50"
                            >
                                <ChevronLeft className="size-5" />
                            </button>
                            <button
                                type="button"
                                aria-label="Next month"
                                onClick={() => shiftMonth(1)}
                                className="cursor-pointer rounded-lg border border-neutral-300 bg-white p-1.5 hover:bg-neutral-50"
                            >
                                <ChevronRight className="size-5" />
                            </button>
                        </div>
                    </div>

                    <div className="grid grid-cols-7 border-t border-l border-neutral-200">
                        {WEEKDAYS.map((day) => (
                            <div
                                key={day}
                                className="border-r border-b border-neutral-200 bg-neutral-50 py-2 text-center text-xs font-bold"
                                style={{ color: GRAY }}
                            >
                                {day}
                            </div>
                        ))}
                        {calendarCells.map((cell, idx) => {
                            if (!cell.iso || cell.day === null) {
                                return (
                                    <div
                                        key={`empty-${idx}`}
                                        className="min-h-28 border-r border-b border-neutral-200 bg-neutral-50/50"
                                    />
                                );
                            }

                            const iso = cell.iso;
                            const dayEvents = eventsByDate.get(iso) ?? [];
                            const isToday = iso === today;

                            return (
                                <div
                                    key={iso}
                                    onDoubleClick={() => {
                                        if (canManage) {
                                            setModalMode({
                                                kind: 'create',
                                                date: iso,
                                            });
                                        }
                                    }}
                                    title={
                                        canManage
                                            ? 'Double-click to create event on this date'
                                            : undefined
                                    }
                                    className={`min-h-28 border-r border-b border-neutral-200 p-2 transition-colors ${
                                        canManage
                                            ? 'cursor-pointer hover:bg-neutral-50'
                                            : ''
                                    }`}
                                >
                                    <div className="mb-1.5 flex items-center justify-between">
                                        <span
                                            className={`inline-flex size-7 items-center justify-center rounded-full text-sm font-bold ${
                                                isToday
                                                    ? 'text-white'
                                                    : 'text-neutral-800'
                                            }`}
                                            style={
                                                isToday
                                                    ? { backgroundColor: GREEN }
                                                    : undefined
                                            }
                                        >
                                            {cell.day}
                                        </span>
                                    </div>
                                    <div className="space-y-1">
                                        {dayEvents.map((ev) => (
                                            <button
                                                key={ev.id}
                                                type="button"
                                                onClick={() =>
                                                    setModalMode({
                                                        kind: 'edit',
                                                        event: ev,
                                                    })
                                                }
                                                className="block w-full cursor-pointer truncate rounded-md px-2 py-1 text-left text-xs font-semibold text-white shadow-2xs"
                                                style={{
                                                    backgroundColor:
                                                        ev.event_type ===
                                                        'major'
                                                            ? GREEN
                                                            : NAVY,
                                                }}
                                            >
                                                {ev.start_time
                                                    ? `${ev.start_time} `
                                                    : ''}
                                                {ev.name}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </section>

                {/* Attendance Archive */}
                <EventArchiveSection
                    archive={archive}
                    canMarkPayment={canMarkPayment}
                    onInspectEvent={(event) =>
                        setModalMode({ kind: 'edit', event })
                    }
                    onOpenPayments={(event) => setPaymentsEvent(event)}
                />
            </div>

            <EventDetailsModal
                key={
                    modalMode?.kind === 'edit'
                        ? `edit-${modalMode.event.id}`
                        : modalMode?.kind === 'create'
                          ? `create-${modalMode.date}`
                          : 'closed'
                }
                mode={modalMode}
                exemptionTypes={exemptionTypes}
                departments={departments}
                canManage={canManage}
                canViewPayments={canMarkPayment}
                onClose={() => setModalMode(null)}
                onOpenPayments={(ev) => setPaymentsEvent(ev)}
            />

            <EventPaymentsModal
                event={paymentsEvent}
                canMarkPayment={canMarkPayment}
                onClose={() => setPaymentsEvent(null)}
            />
        </>
    );
}
