import { ChevronDown, ChevronRight, Ticket } from 'lucide-react';
import { useState } from 'react';
import { GRAY, GREEN } from '@/components/reports/colors';
import type { ArchivedEventItem } from '@/types/events';

type Props = {
    archive: ArchivedEventItem[];
    canMarkPayment: boolean;
    onInspectEvent: (event: ArchivedEventItem) => void;
    onOpenPayments: (event: ArchivedEventItem) => void;
};

/**
 * Expandable past/cancelled events archive showing distinct attendee headcounts per academic
 * department alongside quick links to event details and (when permitted) payment lists.
 */
export default function EventArchiveSection({
    archive,
    canMarkPayment,
    onInspectEvent,
    onOpenPayments,
}: Props) {
    const [expandedId, setExpandedId] = useState<number | null>(
        archive[0]?.id ?? null,
    );

    return (
        <section className="rounded-2xl border border-neutral-300 bg-white p-6">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-2xl font-bold">Attendance Archive</h2>
                    <p className="text-base" style={{ color: GRAY }}>
                        Expand past or cancelled events to inspect attendee
                        headcounts by academic department.
                    </p>
                </div>
            </div>

            {archive.length === 0 ? (
                <p className="mt-6 text-center text-lg" style={{ color: GRAY }}>
                    No past events recorded yet.
                </p>
            ) : (
                <div className="mt-4 divide-y divide-neutral-200">
                    {archive.map((event) => {
                        const open = expandedId === event.id;
                        return (
                            <div key={event.id} className="py-4">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setExpandedId(open ? null : event.id)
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
                                                <span className="text-xl font-semibold">
                                                    {event.name}
                                                </span>
                                                <span className="rounded-full bg-neutral-100 px-2.5 py-0.5 text-xs font-medium text-neutral-700">
                                                    {event.event_type_label}
                                                </span>
                                                {event.is_cancelled && (
                                                    <span className="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-700">
                                                        Cancelled / Archived
                                                    </span>
                                                )}
                                            </div>
                                            <div
                                                className="text-sm"
                                                style={{ color: GRAY }}
                                            >
                                                {event.event_date_label}
                                                {event.start_time &&
                                                    event.end_time &&
                                                    ` • ${event.start_time}–${event.end_time}`}
                                            </div>
                                        </div>
                                    </button>

                                    <div className="flex items-center gap-3">
                                        <div className="text-right">
                                            <div className="text-lg font-bold">
                                                {event.total_attendees.toLocaleString()}
                                            </div>
                                            <div
                                                className="text-xs"
                                                style={{ color: GRAY }}
                                            >
                                                Attendees
                                            </div>
                                        </div>
                                        {event.requires_ticket && canMarkPayment && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    onOpenPayments(event)
                                                }
                                                className="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-neutral-50"
                                            >
                                                <Ticket className="size-4" />
                                                Payments
                                            </button>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                onInspectEvent(event)
                                            }
                                            className="cursor-pointer rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-neutral-50"
                                        >
                                            Details
                                        </button>
                                    </div>
                                </div>

                                {open && (
                                    <div className="mt-4 ml-8 rounded-xl border border-neutral-200 bg-neutral-50 p-4">
                                        {event.departments.length === 0 ? (
                                            <p
                                                className="text-sm"
                                                style={{ color: GRAY }}
                                            >
                                                No approved attendee scans were
                                                logged for this event.
                                            </p>
                                        ) : (
                                            <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                                                {event.departments.map(
                                                    (dept) => (
                                                        <div
                                                            key={
                                                                dept.department
                                                            }
                                                            className="flex items-center justify-between rounded-lg border border-neutral-200 bg-white px-4 py-3"
                                                        >
                                                            <span className="font-medium">
                                                                {
                                                                    dept.department
                                                                }
                                                            </span>
                                                            <span
                                                                className="text-lg font-bold"
                                                                style={{
                                                                    color: GREEN,
                                                                }}
                                                            >
                                                                {dept.attendees.toLocaleString()}
                                                            </span>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
        </section>
    );
}
