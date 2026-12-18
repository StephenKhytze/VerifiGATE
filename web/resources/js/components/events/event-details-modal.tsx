import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    Archive,
    ExternalLink,
    FileText,
    Info,
    Ticket,
    Trash2,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { DIALOG_CLASS, DIALOG_STYLE } from '@/components/accounts/dialog-theme';
import { GRAY, GREEN, ORANGE, RED } from '@/components/reports/colors';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { api } from '@/lib/gate-api';
import type {
    DepartmentOption,
    EventItem,
    ExemptionTypeOption,
    OverlapWarning,
} from '@/types/events';

type ModalMode =
    | { kind: 'create'; date: string }
    | { kind: 'edit'; event: EventItem }
    | null;

type Props = {
    mode: ModalMode;
    exemptionTypes: ExemptionTypeOption[];
    departments: DepartmentOption[];
    canManage: boolean;
    canViewPayments: boolean;
    onClose: () => void;
    onOpenPayments: (event: EventItem) => void;
};

/**
 * Create / Edit modal for events (/events).
 * Handles live overlap warnings (/events/overlaps), active-event edit notices, all-attendee
 * exemptions, private approval letter upload/view/replace, and scan-protected delete vs cancel/archive.
 */
export default function EventDetailsModal({
    mode,
    exemptionTypes,
    departments,
    canManage,
    canViewPayments,
    onClose,
    onOpenPayments,
}: Props) {
    const editing = mode?.kind === 'edit' ? mode.event : null;
    const fileInputRef = useRef<HTMLInputElement>(null);

    const [name, setName] = useState(editing?.name ?? '');
    const [eventType, setEventType] = useState<'major' | 'department'>(
        editing?.event_type ?? 'major',
    );
    const [departmentId, setDepartmentId] = useState<string>(
        editing?.department_id ? String(editing.department_id) : '',
    );
    const [eventDate, setEventDate] = useState(
        editing?.event_date ?? (mode?.kind === 'create' ? mode.date : ''),
    );
    const [startTime, setStartTime] = useState(editing?.start_time ?? '');
    const [endTime, setEndTime] = useState(editing?.end_time ?? '');
    const [capacity, setCapacity] = useState(
        editing?.capacity ? String(editing.capacity) : '',
    );
    const [requiresTicket, setRequiresTicket] = useState(
        editing?.requires_ticket ?? false,
    );
    const [requiresUniformCheck, setRequiresUniformCheck] = useState(
        editing?.requires_uniform_check ?? true,
    );
    const [selectedExemptions, setSelectedExemptions] = useState<number[]>(
        editing?.exemption_type_ids ?? [],
    );
    const [letterFile, setLetterFile] = useState<File | null>(null);
    const [overlap, setOverlap] = useState<OverlapWarning | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [confirmArchive, setConfirmArchive] = useState(false);

    useEffect(() => {
        if (!mode || !canManage || !eventDate) {
            setOverlap(null);
            return;
        }

        const timer = window.setTimeout(async () => {
            try {
                const params = new URLSearchParams({
                    event_date: eventDate,
                    event_type: eventType,
                    requires_ticket: requiresTicket ? '1' : '0',
                });
                if (startTime) params.set('start_time', startTime);
                if (endTime) params.set('end_time', endTime);
                if (editing?.id) params.set('ignore_id', String(editing.id));
                if (name.trim()) params.set('name', name.trim());

                const data = await api<OverlapWarning>(
                    `/events/overlaps?${params.toString()}`,
                );
                setOverlap(data);
            } catch {
                setOverlap(null);
            }
        }, 200);

        return () => window.clearTimeout(timer);
    }, [
        mode,
        canManage,
        eventDate,
        startTime,
        endTime,
        eventType,
        requiresTicket,
        name,
        editing?.id,
    ]);

    if (!mode) {
        return null;
    }

    function toggleExemption(id: number) {
        setSelectedExemptions((prev) =>
            prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id],
        );
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        if (!canManage) return;

        setSaving(true);
        setErrors({});

        const form = new FormData();
        if (editing) {
            form.append('_method', 'put');
        }
        form.append('name', name.trim());
        form.append('event_type', eventType);
        if (eventType === 'department' && departmentId) {
            form.append('department_id', departmentId);
        }
        form.append('event_date', eventDate);
        if (startTime) form.append('start_time', startTime);
        if (endTime) form.append('end_time', endTime);
        if (capacity) form.append('capacity', capacity);
        form.append('requires_ticket', requiresTicket ? '1' : '0');
        form.append('requires_uniform_check', requiresUniformCheck ? '1' : '0');
        selectedExemptions.forEach((id) =>
            form.append('exemption_type_ids[]', String(id)),
        );
        if (letterFile) {
            form.append('letter', letterFile);
        }

        const url = editing ? `/events/${editing.id}` : '/events';
        router.post(url, form, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success(editing ? 'Event updated' : 'Event created');
                onClose();
            },
            onError: (err) => setErrors(err),
            onFinish: () => setSaving(false),
        });
    }

    function handleDelete() {
        if (!editing || !canManage) return;
        setSaving(true);
        router.delete(`/events/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Event deleted');
                onClose();
            },
            onError: (err) => {
                setErrors(err);
                if (err.event) {
                    setConfirmArchive(true);
                }
            },
            onFinish: () => setSaving(false),
        });
    }

    function handleCancelArchive() {
        if (!editing || !canManage) return;
        setSaving(true);
        router.post(
            `/events/${editing.id}/cancel`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Event cancelled and archived');
                    onClose();
                },
                onError: (err) => setErrors(err),
                onFinish: () => setSaving(false),
            },
        );
    }

    const hasExistingOrSelectedLetter = Boolean(
        letterFile || (editing?.has_letter && editing.letter_url),
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent
                style={DIALOG_STYLE}
                className={`${DIALOG_CLASS} max-h-[90vh] overflow-y-auto sm:max-w-2xl`}
            >
                <div className="border-b border-neutral-200 px-6 py-5">
                    <DialogTitle className="text-2xl font-bold">
                        {editing ? 'Event Details' : 'Create Event'}
                    </DialogTitle>
                    <DialogDescription className="mt-1 text-base text-neutral-600">
                        Configure gate ticket requirements, uniform checking,
                        and all-attendee attire exemptions.
                    </DialogDescription>
                </div>

                <form onSubmit={submit} className="space-y-5 p-6">
                    {editing?.is_active && (
                        <div
                            className="flex items-start gap-3 rounded-xl border-2 px-4 py-3 text-sm"
                            style={{
                                borderColor: ORANGE,
                                backgroundColor: '#FFF8F0',
                            }}
                        >
                            <AlertTriangle
                                className="mt-0.5 size-5 shrink-0"
                                style={{ color: ORANGE }}
                            />
                            <div>
                                <div className="font-bold text-neutral-900">
                                    Currently active at the gate
                                </div>
                                <p className="text-neutral-700">
                                    Editing this event right now will
                                    immediately affect live gate scans and
                                    uniform/ticket routing.
                                </p>
                            </div>
                        </div>
                    )}

                    {overlap?.has_overlap && (
                        <div
                            className="flex items-start gap-3 rounded-xl border-2 px-4 py-3 text-sm"
                            style={{
                                borderColor: ORANGE,
                                backgroundColor: '#FFF8F0',
                            }}
                        >
                            <AlertTriangle
                                className="mt-0.5 size-5 shrink-0"
                                style={{ color: ORANGE }}
                            />
                            <div className="space-y-1">
                                <div className="font-bold text-neutral-900">
                                    Schedule overlap detected
                                </div>
                                <p className="text-neutral-700">
                                    Overlaps with:{' '}
                                    {overlap.overlapping
                                        .map(
                                            (o) =>
                                                `${o.name} (${
                                                    o.start_time && o.end_time
                                                        ? `${o.start_time.slice(0, 5)}–${o.end_time.slice(0, 5)}`
                                                        : 'All day'
                                                })`,
                                        )
                                        .join(', ')}
                                    .
                                </p>
                                {overlap.priority_explanation && (
                                    <p className="font-medium text-neutral-900">
                                        {overlap.priority_explanation}
                                    </p>
                                )}
                            </div>
                        </div>
                    )}

                    {errors.event && (
                        <div
                            className="rounded-xl border px-4 py-3 text-sm font-medium text-white"
                            style={{ backgroundColor: RED, borderColor: RED }}
                        >
                            {errors.event}
                        </div>
                    )}

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <label className="mb-1 block text-sm font-semibold">
                                Event Name
                            </label>
                            <input
                                type="text"
                                value={name}
                                disabled={!canManage}
                                onChange={(e) => setName(e.target.value)}
                                placeholder="e.g., Battle of the Bands"
                                required
                                className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                            />
                            {errors.name && (
                                <p className="mt-1 text-sm" style={{ color: RED }}>
                                    {errors.name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label className="mb-1 block text-sm font-semibold">
                                Event Type
                            </label>
                            <select
                                value={eventType}
                                disabled={!canManage}
                                onChange={(e) =>
                                    setEventType(
                                        e.target.value as 'major' | 'department',
                                    )
                                }
                                className="h-10 w-full rounded-lg border border-neutral-300 bg-white px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                            >
                                <option value="major">
                                    Major Event (School-wide / Ticketed)
                                </option>
                                <option value="department">
                                    Department Event
                                </option>
                            </select>
                        </div>

                        {eventType === 'department' ? (
                            <div>
                                <label className="mb-1 block text-sm font-semibold">
                                    Department (optional)
                                </label>
                                <select
                                    value={departmentId}
                                    disabled={!canManage}
                                    onChange={(e) =>
                                        setDepartmentId(e.target.value)
                                    }
                                    className="h-10 w-full rounded-lg border border-neutral-300 bg-white px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                                >
                                    <option value="">All / Unspecified</option>
                                    {departments.map((d) => (
                                        <option key={d.id} value={d.id}>
                                            {d.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        ) : (
                            <div>
                                <label className="mb-1 block text-sm font-semibold">
                                    Capacity (optional)
                                </label>
                                <input
                                    type="number"
                                    min={1}
                                    value={capacity}
                                    disabled={!canManage}
                                    onChange={(e) =>
                                        setCapacity(e.target.value)
                                    }
                                    placeholder="e.g., 500"
                                    className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                                />
                            </div>
                        )}

                        <div>
                            <label className="mb-1 block text-sm font-semibold">
                                Event Date (Asia/Manila)
                            </label>
                            <input
                                type="date"
                                value={eventDate}
                                disabled={!canManage}
                                onChange={(e) => setEventDate(e.target.value)}
                                required
                                className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                            />
                            {errors.event_date && (
                                <p className="mt-1 text-sm" style={{ color: RED }}>
                                    {errors.event_date}
                                </p>
                            )}
                        </div>

                        {eventType === 'department' && (
                            <div>
                                <label className="mb-1 block text-sm font-semibold">
                                    Capacity (optional)
                                </label>
                                <input
                                    type="number"
                                    min={1}
                                    value={capacity}
                                    disabled={!canManage}
                                    onChange={(e) =>
                                        setCapacity(e.target.value)
                                    }
                                    placeholder="e.g., 250"
                                    className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                                />
                            </div>
                        )}

                        <div className="grid grid-cols-2 gap-3 sm:col-span-2">
                            <div>
                                <label className="mb-1 block text-sm font-semibold">
                                    Start Time (optional)
                                </label>
                                <input
                                    type="time"
                                    value={startTime}
                                    disabled={!canManage}
                                    onChange={(e) =>
                                        setStartTime(e.target.value)
                                    }
                                    className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                                />
                            </div>
                            <div>
                                <label className="mb-1 block text-sm font-semibold">
                                    End Time (optional)
                                </label>
                                <input
                                    type="time"
                                    value={endTime}
                                    disabled={!canManage}
                                    onChange={(e) => setEndTime(e.target.value)}
                                    className="h-10 w-full rounded-lg border border-neutral-300 px-3 text-base focus:border-neutral-500 focus:outline-none disabled:bg-neutral-100"
                                />
                                {errors.end_time && (
                                    <p
                                        className="mt-1 text-sm"
                                        style={{ color: RED }}
                                    >
                                        {errors.end_time}
                                    </p>
                                )}
                            </div>
                            <p
                                className="col-span-2 text-xs"
                                style={{ color: GRAY }}
                            >
                                Leave start or end time blank for an open-ended
                                window on that Manila date. End time must be
                                later than start time.
                            </p>
                        </div>
                    </div>

                    <div className="grid gap-3 rounded-xl border border-neutral-200 bg-neutral-50 p-4 sm:grid-cols-2">
                        <label className="flex cursor-pointer items-center gap-3 text-base font-medium">
                            <input
                                type="checkbox"
                                checked={requiresTicket}
                                disabled={!canManage}
                                onChange={(e) =>
                                    setRequiresTicket(e.target.checked)
                                }
                                className="size-4 accent-[#2B8132]"
                            />
                            <span>Ticket Required (Paid Status)</span>
                        </label>
                        <label className="flex cursor-pointer items-center gap-3 text-base font-medium">
                            <input
                                type="checkbox"
                                checked={requiresUniformCheck}
                                disabled={!canManage}
                                onChange={(e) =>
                                    setRequiresUniformCheck(e.target.checked)
                                }
                                className="size-4 accent-[#2B8132]"
                            />
                            <span>Uniform Check Required</span>
                        </label>
                    </div>

                    <div>
                        <div className="mb-2 flex items-center gap-2">
                            <span className="text-sm font-semibold">
                                Allowed Attire Exemptions (All Attendees)
                            </span>
                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <button
                                        type="button"
                                        aria-label="Exemption scope details"
                                        className="inline-flex items-center text-neutral-500 hover:text-neutral-800"
                                    >
                                        <Info className="size-4" />
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    Exemptions set here apply to all attendees,
                                    while department-specific or individual rules
                                    are set under Student Management.
                                </TooltipContent>
                            </Tooltip>
                        </div>

                        <div className="flex flex-wrap gap-3">
                            {exemptionTypes.map((type) => {
                                const checked = selectedExemptions.includes(
                                    type.id,
                                );
                                return (
                                    <label
                                        key={type.id}
                                        className="flex cursor-pointer items-center gap-2 rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm font-medium hover:bg-neutral-50"
                                    >
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            disabled={!canManage}
                                            onChange={() =>
                                                toggleExemption(type.id)
                                            }
                                            className="size-4 accent-[#2B8132]"
                                        />
                                        <span>{type.name}</span>
                                    </label>
                                );
                            })}
                        </div>
                    </div>

                    <div className="rounded-xl border border-neutral-200 p-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <div className="text-sm font-semibold">
                                    Event Approval Letter
                                </div>
                                <div className="text-xs" style={{ color: GRAY }}>
                                    {letterFile
                                        ? `Selected: ${letterFile.name}`
                                        : editing?.letter_name
                                          ? `Attached: ${editing.letter_name}`
                                          : 'Accepted formats: PDF, JPG, PNG (max 5 MB)'}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {editing?.has_letter && editing.letter_url && (
                                    <a
                                        href={editing.letter_url}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="inline-flex items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-3 py-1.5 text-sm font-medium hover:bg-neutral-50"
                                    >
                                        <FileText className="size-4" />
                                        View Letter
                                        <ExternalLink className="size-3.5" />
                                    </a>
                                )}
                                {canManage && (
                                    <>
                                        <input
                                            ref={fileInputRef}
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            className="hidden"
                                            onChange={(e) =>
                                                setLetterFile(
                                                    e.target.files?.[0] ?? null,
                                                )
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={() =>
                                                fileInputRef.current?.click()
                                            }
                                            className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-black bg-white px-3 py-1.5 text-sm font-medium hover:bg-neutral-100"
                                        >
                                            <Upload className="size-4" />
                                            {hasExistingOrSelectedLetter
                                                ? 'View or Replace Attached Letter'
                                                : 'Attach Letter'}
                                        </button>
                                    </>
                                )}
                            </div>
                        </div>
                        {errors.letter && (
                            <p className="mt-2 text-sm" style={{ color: RED }}>
                                {errors.letter}
                            </p>
                        )}
                    </div>

                    {confirmArchive && editing && (
                        <div className="rounded-xl border border-neutral-300 bg-neutral-50 p-4 text-sm">
                            <p className="font-semibold text-neutral-900">
                                Archive & Cancel Event Instead?
                            </p>
                            <p className="mt-1 text-neutral-600">
                                Cancelling stops event mode at the gate and
                                moves this event to the Attendance Archive while
                                preserving existing scan logs.
                            </p>
                            <div className="mt-3 flex gap-2">
                                <button
                                    type="button"
                                    disabled={saving}
                                    onClick={handleCancelArchive}
                                    className="cursor-pointer rounded-lg px-3 py-1.5 font-semibold text-white"
                                    style={{ backgroundColor: ORANGE }}
                                >
                                    Confirm Cancel & Archive
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setConfirmArchive(false)}
                                    className="cursor-pointer rounded-lg border border-neutral-300 bg-white px-3 py-1.5 font-medium"
                                >
                                    Keep Active
                                </button>
                            </div>
                        </div>
                    )}

                    <div className="flex flex-wrap items-center justify-between gap-3 border-t border-neutral-200 pt-4">
                        <div className="flex flex-wrap items-center gap-2">
                            {editing && canViewPayments && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        onClose();
                                        onOpenPayments(editing);
                                    }}
                                    className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm font-semibold hover:bg-neutral-50"
                                >
                                    <Ticket className="size-4" />
                                    Payment List ({editing.paid_count ?? 0})
                                </button>
                            )}
                            {editing && canManage && !editing.is_cancelled && (
                                <>
                                    <button
                                        type="button"
                                        disabled={saving}
                                        onClick={() => setConfirmArchive(true)}
                                        className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-neutral-300 bg-white px-3 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-50"
                                    >
                                        <Archive className="size-4" />
                                        Cancel / Archive
                                    </button>
                                    {!editing.has_scans && (
                                        <button
                                            type="button"
                                            disabled={saving}
                                            onClick={handleDelete}
                                            className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-[#C52F37] bg-white px-3 py-2 text-sm font-medium text-[#C52F37] hover:bg-[#C52F37] hover:text-white"
                                        >
                                            <Trash2 className="size-4" />
                                            Delete
                                        </button>
                                    )}
                                </>
                            )}
                        </div>

                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={onClose}
                                className="cursor-pointer rounded-lg border border-neutral-300 bg-white px-4 py-2 text-sm font-medium hover:bg-neutral-50"
                            >
                                Close
                            </button>
                            {canManage && (
                                <button
                                    type="submit"
                                    disabled={saving}
                                    className="cursor-pointer rounded-lg px-5 py-2 text-sm font-semibold text-white disabled:opacity-50"
                                    style={{ backgroundColor: GREEN }}
                                >
                                    {saving
                                        ? 'Saving...'
                                        : editing
                                          ? 'Save Changes'
                                          : 'Create Event'}
                                </button>
                            )}
                        </div>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
