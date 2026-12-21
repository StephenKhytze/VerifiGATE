import {
    ChevronUp,
    ChevronDown,
    ChevronsUpDown,
    ChevronLeft,
    ChevronRight,
    Search,
} from "lucide-react";
import { useEffect, useState } from "react";
import type { PersonTypeKey } from "../person-type-segmented";
import ViolationRecordsModal, {
    type ViolationDetailItem,
    type ViolationRecordModalPayload,
} from "./violations-records-modal";
import AttendanceRecordsModal, {
    type AttendanceDetailItem,
    type AttendanceRecordModalPayload,
} from "./attendance-records-modal";

export type RecordTabKey = "attendance" | "violations";

export type AttendanceRecordRow = {
    id: string | number;
    name: string;
    code: string;
    meta?: string;
    present: number;
    absent: number;
    late: number;
    records?: AttendanceDetailItem[];
};

export type ViolationRecordRow = {
    id: string | number;
    name: string;
    code: string;
    meta?: string;
    non_compliant: number;
    flagged: number;
    violations: ViolationDetailItem[];
};

export type RecordSortColumn =
    | "name"
    | "code"
    | "present"
    | "absent"
    | "late"
    | "non_compliant"
    | "flagged";

type RecordsTableSectionProps = {
    personType: Exclude<PersonTypeKey, "visitors">;
    activeTab: RecordTabKey;
    onTabChange: (nextTab: RecordTabKey) => void;
    isFaculty?: boolean;
    counts?: {
        attendance?: number | null;
        violations?: number | null;
        non_compliant?: number | null;
        flagged?: number | null;
    };
    attendanceRows: AttendanceRecordRow[];
    violationRows: ViolationRecordRow[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    search: string;
    onSearchChange: (value: string) => void;
    sortBy?: RecordSortColumn;
    sortDir?: "asc" | "desc";
    onSort?: (column: RecordSortColumn) => void;
    onPageChange: (page: number) => void;
};

const TAB_CONFIG: Array<{
    key: RecordTabKey;
    label: string;
    color: string;
}> = [
    { key: "attendance", label: "Attendance", color: "#111111" },
    { key: "violations", label: "Violations", color: "#111111" },
];

type PageItem = number | "ellipsis-prev" | "ellipsis-next";

function buildPageItems(currentPage: number, lastPage: number): PageItem[] {
    if (lastPage <= 7) {
        return Array.from({ length: lastPage }, (_, i) => i + 1);
    }

    const pages = new Set<number>([1, lastPage]);
    for (let p = currentPage - 1; p <= currentPage + 1; p++) {
        if (p > 1 && p < lastPage) {
            pages.add(p);
        }
    }

    const sorted = Array.from(pages).sort((a, b) => a - b);
    const items: PageItem[] = [];

    for (let i = 0; i < sorted.length; i++) {
        const page = sorted[i];
        const prev = sorted[i - 1];

        if (prev !== undefined && page - prev > 1) {
            items.push(prev === 1 ? "ellipsis-prev" : "ellipsis-next");
        }
        items.push(page);
    }

    return items;
}

export default function RecordsTableSection({
    personType,
    activeTab,
    onTabChange,
    isFaculty = false,
    attendanceRows,
    violationRows,
    pagination,
    search,
    onSearchChange,
    sortBy,
    sortDir = "asc",
    onSort,
    onPageChange,
}: RecordsTableSectionProps) {
    const [draftSearch, setDraftSearch] = useState(search);
    const [selectedViolation, setSelectedViolation] =
        useState<ViolationRecordModalPayload | null>(null);
    const [selectedAttendance, setSelectedAttendance] =
        useState<AttendanceRecordModalPayload | null>(null);

    useEffect(() => {
        setDraftSearch(search);
    }, [search]);

    useEffect(() => {
        const timer = window.setTimeout(() => {
            if (draftSearch !== search) {
                onSearchChange(draftSearch);
            }
        }, 250);
        return () => window.clearTimeout(timer);
    }, [draftSearch, search, onSearchChange]);

    const codeColumnLabel =
        personType === "students"
            ? "Student No."
            : personType === "faculty" || personType === "employees"
              ? "Employee No."
              : "ID / No.";

    const headingText =
        activeTab === "violations"
            ? personType === "all"
                ? "All Violations"
                : `${
                      personType === "students"
                          ? "Student"
                          : personType === "faculty"
                            ? "Faculty"
                            : "Employee"
                  } Violations`
            : personType === "all"
              ? "All Records"
              : `${
                    personType === "students"
                        ? "Student"
                        : personType === "faculty"
                          ? "Faculty"
                          : "Employee"
                } Records`;

    const startItem =
        pagination.total === 0
            ? 0
            : (pagination.current_page - 1) * pagination.per_page + 1;
    const endItem = Math.min(
        pagination.total,
        pagination.current_page * pagination.per_page,
    );

    const renderSortButton = (label: string, column: RecordSortColumn) => {
        if (!onSort) {
            return <span>{label}</span>;
        }

        const isActive = sortBy === column;
        const Icon = !isActive
            ? ChevronsUpDown
            : sortDir === "asc"
              ? ChevronUp
              : ChevronDown;

        return (
            <button
                type="button"
                onClick={() => onSort(column)}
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
        <div className="mt-6 mb-20">
            {/* tabs */}
            {!isFaculty && (<div className="flex flex-col items-center gap-4 mb-2 md:flex-row md:mb-0">
                {TAB_CONFIG.map((tab) => {
                    const isSelected = activeTab === tab.key;

                    return (
                        <button
                            key={tab.key}
                            type="button"
                            onClick={() => onTabChange(tab.key)}
                            className={`relative mb-4 flex flex-1 w-full md:w-auto cursor-pointer items-center justify-between overflow-hidden border pl-10 pr-4 py-2.5 text-xl font-semibold transition ${
                                isSelected
                                    ? "rounded-r-xl z-10 bg-white md:mb-0! md:pb-6 md:top-0.5 md:rounded-t-xl md:rounded-br-none! md:border-b-0 md:border-b-white"
                                    : "border-transparent! hover:bg-neutral-100"
                            }`}
                        >
                            {/* accent bar */}
                            <span
                                aria-hidden="true"
                                className="absolute top-0 bottom-0 left-0 w-7"
                                style={{ backgroundColor: tab.color }}
                            />
                            <span className="text-neutral-900">
                                {tab.label}
                            </span>
                        </button>
                    );
                })}
            </div>)}

            {/* table card */}
            <div
                className={`rounded-2xl border bg-white py-8 shadow-xs ${
                    activeTab === "attendance"
                        ? !isFaculty && "md:rounded-tl-none!"
                        : activeTab === "violations"
                          ? "md:rounded-tr-none"
                          : ""
                }`}
            >
                {/* heading + search */}
                <div className="mb-6 flex flex-wrap items-center justify-between gap-3 px-8">
                    <h2 className="text-2xl font-bold text-neutral-900">
                        {headingText}
                    </h2>
                    <label className="relative w-full max-w-xs">
                        <span className="sr-only">Search records</span>
                        <Search className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-neutral-400" />
                        <input
                            id="RecordsSearch"
                            type="text"
                            value={draftSearch}
                            onChange={(e) => setDraftSearch(e.target.value)}
                            placeholder="Search"
                            className="h-10 w-full rounded-lg border border-neutral-300 bg-white pr-3 pl-9 text-base text-neutral-800 placeholder:text-neutral-400 focus:border-neutral-600 focus:outline-none"
                        />
                    </label>
                </div>

                {/* data table */}
                <div className="overflow-x-auto">
                    {activeTab === "attendance" ? (
                        <table className="w-full border-collapse text-left text-lg">
                            <thead>
                                <tr className="border-b border-neutral-200 text-neutral-500">
                                    <th className="py-3 pl-8 pr-4 font-medium w-150">
                                        {renderSortButton("Name", "name")}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton(
                                            codeColumnLabel,
                                            "code",
                                        )}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton("Present", "present")}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton("Absent", "absent")}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton("Late", "late")}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100 text-neutral-900">
                                {attendanceRows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="py-8 text-center text-neutral-400"
                                        >
                                            No attendance records found for this
                                            selection.
                                        </td>
                                    </tr>
                                ) : (
                                    attendanceRows.map((row) => (
                                        <tr
                                            key={row.id}
                                            onClick={() =>
                                                setSelectedAttendance({
                                                    name: row.name,
                                                    code: row.code,
                                                    meta: row.meta,
                                                    records: row.records ?? [],
                                                })
                                            }
                                            className="hover:bg-neutral-50/80 cursor-pointer"
                                        >
                                            <td className="pl-8 pr-4 py-4 font-medium whitespace-nowrap">
                                                {row.name}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.code}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.present}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.absent}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.late}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    ) : (
                        <table className="w-full border-collapse text-left text-lg">
                            <thead>
                                <tr className="border-b border-neutral-200 text-neutral-500">
                                    <th className="py-3 pl-8 pr-4 font-medium w-150">
                                        {renderSortButton("Name", "name")}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton(
                                            codeColumnLabel,
                                            "code",
                                        )}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton(
                                            "Uniform Non-Compliant",
                                            "non_compliant",
                                        )}
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        {renderSortButton(
                                            "Flagged Entry",
                                            "flagged",
                                        )}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-neutral-100 text-neutral-900">
                                {violationRows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={4}
                                            className="py-8 text-center text-neutral-400"
                                        >
                                            No violations found for this
                                            selection.
                                        </td>
                                    </tr>
                                ) : (
                                    violationRows.map((row) => (
                                        <tr
                                            key={row.id}
                                            onClick={() =>
                                                setSelectedViolation({
                                                    name: row.name,
                                                    code: row.code,
                                                    meta: row.meta,
                                                    violations:
                                                        row.violations ?? [],
                                                })
                                            }
                                            className="hover:bg-neutral-50/80 cursor-pointer"
                                        >
                                            <td className="py-4 pl-8 pr-4 font-medium whitespace-nowrap">
                                                {row.name}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.code}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.non_compliant}
                                            </td>
                                            <td className="px-4 py-4 whitespace-nowrap">
                                                {row.flagged}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    )}
                </div>

                {/* footer + pagination */}
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3 px-8 pt-2 text-lg">
                    <div className="text-neutral-400">
                        Showing {startItem}-{endItem} of{" "}
                        {pagination.total.toLocaleString()} records
                    </div>

                    {pagination.last_page > 1 && (
                        <div className="flex items-center gap-1">
                            <button
                                type="button"
                                disabled={pagination.current_page <= 1}
                                onClick={() =>
                                    onPageChange(pagination.current_page - 1)
                                }
                                aria-label="Previous page"
                                className="mr-1 flex h-8 w-8 cursor-pointer items-center justify-center rounded-md text-neutral-700 hover:bg-neutral-100 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <ChevronLeft />
                            </button>

                            {buildPageItems(
                                pagination.current_page,
                                pagination.last_page,
                            ).map((item) => {
                                if (typeof item !== "number") {
                                    return (
                                        <span
                                            key={item}
                                            aria-hidden="true"
                                            className="flex h-8 min-w-8 items-center justify-center px-1 text-neutral-400 select-none"
                                        >
                                            ...
                                        </span>
                                    );
                                }

                                const isCurrent =
                                    item === pagination.current_page;
                                return (
                                    <button
                                        key={item}
                                        type="button"
                                        onClick={() => onPageChange(item)}
                                        aria-current={
                                            isCurrent ? "page" : undefined
                                        }
                                        style={
                                            isCurrent
                                                ? { backgroundColor: "#2B8132" }
                                                : undefined
                                        }
                                        className={`h-8 min-w-8 cursor-pointer rounded-md px-2 text-lg font-semibold transition ${
                                            isCurrent
                                                ? "text-white"
                                                : "text-neutral-700 hover:bg-neutral-100"
                                        }`}
                                    >
                                        {item}
                                    </button>
                                );
                            })}

                            <button
                                type="button"
                                disabled={
                                    pagination.current_page >=
                                    pagination.last_page
                                }
                                onClick={() =>
                                    onPageChange(pagination.current_page + 1)
                                }
                                aria-label="Next page"
                                className="ml-1 flex h-8 w-8 cursor-pointer items-center justify-center rounded-md text-neutral-700 hover:bg-neutral-100 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                <ChevronRight className="h-4 w-4" />
                            </button>
                        </div>
                    )}
                </div>
            </div>
            <AttendanceRecordsModal
                payload={selectedAttendance}
                showInstructor={!isFaculty}
                onClose={() => setSelectedAttendance(null)}
            />
            <ViolationRecordsModal
                payload={selectedViolation}
                onClose={() => setSelectedViolation(null)}
            />
        </div>
    );
}
