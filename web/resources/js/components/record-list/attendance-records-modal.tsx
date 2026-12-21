import { ChevronDown, ChevronUp, ChevronsUpDown, X } from "lucide-react";
import { useEffect, useMemo, useState } from "react";

export type AttendanceDetailItem = {
    id: string | number;
    date_label: string;
    date_ts: number;
    subject_label?: string | null;
    instructor_label?: string | null;
    marked: "Present" | "Absent" | "Late" | "string";
    entered: string;
    exited: string;
};

export type AttendanceRecordModalPayload = {
    name: string;
    code: string;
    meta?: string;
    records: AttendanceDetailItem[];
};

type ModalSortColumn = "date_label" | "marked" | "entered" | "exited";

type AttendanceRecordsModalProps = {
    payload: AttendanceRecordModalPayload | null;
    showInstructor?: boolean;
    onClose: () => void;
};

export default function AttendanceRecordsModal({
    payload,
    showInstructor = false,
    onClose,
}: AttendanceRecordsModalProps) {
    const [sortBy, setSortBy] = useState<ModalSortColumn>("date_label");
    const [sortDir, setSortDir] = useState<"asc" | "desc">("desc");

    useEffect(() => {
        if (payload) {
            setSortBy("date_label");
            setSortDir("desc");
        }
    }, [payload]);

    useEffect(() => {
        if (!payload) return;
        const onKeyDown = (e: KeyboardEvent) => {
            if (e.key === "Escape") onClose();
        };
        window.addEventListener("keydown", onKeyDown);
        return () => window.removeEventListener("keydown", onKeyDown);
    }, [payload, onClose]);

    const sortedRecords = useMemo(() => {
        if (!payload) return [];
        const list = [...payload.records];

        list.sort((a, b) => {
            let cmp = 0;
            if (sortBy === "date_label") {
                cmp = a.date_ts - b.date_ts;
            } else {
                cmp = a[sortBy].localeCompare(b[sortBy], undefined, {
                    sensitivity: "base",
                });
            }
            return sortDir === "desc" ? -cmp : cmp;
        });

        return list;
    }, [payload, sortBy, sortDir]);

    if (!payload) return null;

    function handleSort(column: ModalSortColumn) {
        if (sortBy === column) {
            setSortDir((prev) => (prev === "asc" ? "desc" : "asc"));
        } else {
            setSortBy(column);
            setSortDir(column === "date_label" ? "desc" : "asc");
        }
    }

    const renderSortButton = (label: string, column: ModalSortColumn) => {
        const isActive = sortBy === column;
        const Icon = !isActive
            ? ChevronsUpDown
            : sortDir === "asc"
              ? ChevronUp
              : ChevronDown;

        return (
            <button
                type="button"
                onClick={() => handleSort(column)}
                aria-sort={
                    isActive
                        ? sortDir === "asc"
                            ? "ascending"
                            : "descending"
                        : "none"
                }
                className={`inline-flex cursor-pointer items-center gap-1 transition-colors ${
                    isActive
                        ? "font-semibold text-neutral-900"
                        : "text-neutral-500 hover:text-neutral-800"
                }`}
            >
                <span>{label}</span>
                <Icon
                    className={`h-3.5 w-3.5 ${
                        isActive ? "opacity-100" : "opacity-50"
                    }`}
                />
            </button>
        );
    };

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="attendance-modal-title"
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            onClick={onClose}
        >
            <div
                className="flex max-h-[85vh] w-full max-w-3xl flex-col rounded-2xl bg-white shadow-xl"
                onClick={(e) => e.stopPropagation()}
            >
                {/* header */}
                <div className="mb-6 flex items-start justify-between gap-4 leading-tight pt-6 px-6">
                    <div>
                        <h3
                            id="violation-modal-title"
                            className="text-2xl font-bold text-neutral-900"
                        >
                            Attendance Records
                        </h3>
                        <p className="mt-3 text-l text-neutral-500">
                            Showing attendance records for
                        </p>
                        <p className="text-2xl font-bold text-neutral-900">
                            {payload.name}
                        </p>
                        <p className="text-l text-neutral-500">
                            {payload.code}
                            {payload.meta ? ` | ${payload.meta}` : ""}
                        </p>
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Close modal"
                        className="cursor-pointer rounded-lg p-1 text-neutral-500 hover:bg-neutral-100 hover:text-neutral-900"
                    >
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {/* scrollable logs */}
                <div className="overflow-y-auto rounded-xl pb-6">
                    <table className="w-full border-collapse text-left text-lg">
                        <thead className="sticky top-0 x-10 border-b border-neutral-200 bg-white">
                            <tr>
                                <th className="pl-6 pr-4 py-3">
                                    {renderSortButton("Date", "date_label")}
                                </th>
                                <th className="px-4 py-3">
                                    {renderSortButton("Marked", "marked")}
                                </th>
                                <th className="px-4 py-3">
                                    {renderSortButton("Entered", "entered")}
                                </th>
                                <th className="pl-3 pr-6">
                                    {renderSortButton("Exited", "exited")}
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-neutral-100 text-neutral-900">
                            {sortedRecords.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="py-8 text-center text-neutral-400"
                                    >
                                        No attendance records found.
                                    </td>
                                </tr>
                            ) : (
                                sortedRecords.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="hover:bg-neutral-50"
                                    >
                                        <td className="pl-6 pr-4 py-3 whitespace-nowrap">
                                            <div>{item.date_label}</div>
                                            {item.subject_label && (
                                                <div className="text-[15px] leading-tight text-m text-neutral-400">
                                                    {item.subject_label}
                                                    {showInstructor &&
                                                    item.instructor_label
                                                        ? ` (${item.instructor_label})`
                                                        : ""}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap">
                                            {item.marked}
                                        </td>
                                        <td className="px-4 py-3 whitespace-nowrap">
                                            {item.entered}
                                        </td>
                                        <td className="pl-3 pr-6 py-3 whitespace-nowrap">
                                            {item.exited}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}
