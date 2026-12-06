import { ArrowUpDown, ChevronLeft, ChevronRight, Search } from "lucide-react";
import { useEffect, useState } from "react";
import type { PersonTypeKey } from "./person-type-segmented";
import LogDetailModal, {
    type LogDetailData,
    type SelectedLogModalPayload,
} from "./log-detail-modal";

export type StatusTabKey = "present" | "absent" | "late";

export type LogRow = {
    id: string;
    name: string;
    code: string;
    group: string;
    entered: string;
    exited: string;
    entered_date?: string | null;
    exited_date?: string | null;
    attendance_status: StatusTabKey | null;
    detail?: LogDetailData | null;
};

type LogsTableSectionProps = {
    period?: 'daily' | 'weekly' | 'monthly';
    personType: PersonTypeKey;
    activeTab: StatusTabKey | null;
    onTabChange: (nextTab: StatusTabKey | null) => void;
    counts: {
        present: number;
        absent: number;
        late: number;
    };
    rows: LogRow[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    search: string;
    onSearchChange: (value: string) => void;
    sortBy: string;
    sortDir: "asc" | "desc";
    onSort: (column: "name" | "code" | "group" | "entered" | "exited") => void;
    onPageChange: (page: number) => void;
};

const TAB_CONFIG: Array<{
    key: StatusTabKey;
    label: string;
    color: string;
    countKey: "present" | "absent" | "late";
}> = [
    { key: "present", label: "Present", color: "#2B8132", countKey: "present" },
    { key: "absent", label: "Absent", color: "#C52F37", countKey: "absent" },
    { key: "late", label: "Late", color: "#FF9831", countKey: "late" },
];

export default function LogsTableSection({
    period,
    personType,
    activeTab,
    onTabChange,
    counts,
    rows,
    pagination,
    search,
    onSearchChange,
    sortBy,
    sortDir,
    onSort,
    onPageChange,
}: LogsTableSectionProps) {
    const [draftSearch, setDraftSearch] = useState(search);
    const [selectedModal, setSelectedModal] =
        useState<SelectedLogModalPayload | null>(null);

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

    const showTabs =
        personType === "students" ||
        personType === "faculty" ||
        personType === "employees";

    const activeMeta = TAB_CONFIG.find((t) => t.key === activeTab) ?? null;
    const containerBorderColor = activeMeta ? activeMeta.color : "#E5E5E5";

    const entityTitle =
        personType === "students"
            ? "Student Logs"
            : personType === "faculty"
              ? "Faculty Logs"
              : personType === "employees"
                ? "Employee Logs"
                : personType === "visitors"
                  ? "Visitor Logs"
                  : "All Gate Logs";

    const headingText = activeMeta
        ? `${entityTitle} - ${activeMeta.label}`
        : entityTitle;

    const codeColumnLabel =
        personType === "students"
            ? "Student No."
            : personType === "faculty" || personType === "employees"
              ? "Employee No."
              : "ID / Pass";

    const groupColumnLabel =
        personType === "students"
            ? "Level / Section"
            : personType === "employees"
              ? "Office"
              : "Category";

    function handleTabClick(key: StatusTabKey) {
        if (!showTabs) return;
        onTabChange(activeTab === key ? null : key);
    }

    const startItem =
        pagination.total === 0
            ? 0
            : (pagination.current_page - 1) * pagination.per_page + 1;
    const endItem = Math.min(
        pagination.total,
        pagination.current_page * pagination.per_page,
    );

    return (
        <div className="mt-6 mb-20">
            {/* tabs */}
            <div
                aria-hidden={!showTabs}
                className={`flex flex-col items-center gap-4 mb-2 md:flex-row md:mb-0 ${
                    showTabs ? "" : "pointer-events-none invisible"
                }`}
            >
                {TAB_CONFIG.map((tab) => {
                    const isSelected = activeTab === tab.key;
                    return (
                        <button
                            key={tab.key}
                            type="button"
                            disabled={!showTabs}
                            onClick={() => handleTabClick(tab.key)}
                            style={{
                                borderColor: tab.color,
                            }}
                            className={`relative mb-4 flex flex-1 w-full md:w-auto cursor-pointer items-center justify-between overflow-hidden border pl-10 pr-4 py-2.5 text-xl font-semibold transition ${
                                isSelected
                                    ? "rounded-r-xl z-10 bg-white md:mb-0! md:pb-6 md:top-0.5 md:rounded-t-xl md:rounded-br-none! md:border-b-0 md:border-b-white"
                                    : "border-transparent! hover:bg-neutral-100"
                            }`}
                        >
                            {/* accent bar */}
                            <span
                                aria-hidden="true"
                                className="absolute top-0 bottom-0 left-0 w-8"
                                style={{ backgroundColor: tab.color }}
                            />
                            <span className="pl-2" style={{ color: tab.color }}>
                                {tab.label}
                            </span>
                            <span
                                className="font-bold"
                                style={{ color: tab.color }}
                            >
                                {counts[tab.countKey].toLocaleString()}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* table card */}
            <div
                style={{ borderColor: containerBorderColor }}
                className={`rounded-2xl border bg-white p-5 shadow-xs transition-colors ${
                    activeTab === "present"
                        ? "md:rounded-tl-none!"
                        : activeTab === "late"
                          ? "md:rounded-tr-none!"
                          : ""
                }`}
            >
                {/* table title + search */}
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-xl font-bold text-neutral-900">
                        {headingText}
                    </h2>
                    <label className="relative w-full max-w-xs">
                        <span className="sr-only">Search logs</span>
                        <Search className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-5 -translate-y-1/2 text-neutral-400" />
                        <input
                            id="Search"
                            type="text"
                            value={draftSearch}
                            onChange={(e) => setDraftSearch(e.target.value)}
                            placeholder={`Search Name/${codeColumnLabel}`}
                            className="h-10 w-full rounded-lg border border-neutral-300 bg-white pr-3 pl-9 text-sm text-neutral-800 placeholder:text-neutral-400 focus:border-neutral-500 focus:outline-none"
                        />
                    </label>
                </div>

                {/* data table */}
                <div className="overflow-x-auto">
                    <table className="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-neutral-200 text-neutral-500">
                                <th className="py-3 pr-4 font-medium">
                                    <button
                                        type="button"
                                        onClick={() => onSort("name")}
                                        className="inline-flex cursor-pointer items-center gap-1 hover:text-neutral-800"
                                    >
                                        <span>Name</span>
                                        <ArrowUpDown className="h-3.5 w-3.5" />
                                    </button>
                                </th>
                                <th className="px-4 py-3 font-medium">
                                    <button
                                        type="button"
                                        onClick={() => onSort("code")}
                                        className="inline-flex cursor-pointer items-center gap-1 hover:text-neutral-800"
                                    >
                                        <span>{codeColumnLabel}</span>
                                        <ArrowUpDown className="h-3.5 w-3.5" />
                                    </button>
                                </th>
                                <th className="px-4 py-3 font=medium">
                                    <button
                                        type="button"
                                        onClick={() => onSort("group")}
                                        className="inline-flex cursor-pointer items-center gap-1 hover:text-neutral-800"
                                    >
                                        <span>{groupColumnLabel}</span>
                                        <ArrowUpDown className="h-3.5 w-3.5" />
                                    </button>
                                </th>
                                <th className="px-4 py-3 font=medium">
                                    <button
                                        type="button"
                                        onClick={() => onSort("entered")}
                                        className="inline-flex cursor-pointer items-center gap-1 hover:text-neutral-800"
                                    >
                                        <span>Entered</span>
                                        <ArrowUpDown className="h-3.5 w-3.5" />
                                    </button>
                                </th>
                                <th className="px-4 py-3 font=medium">
                                    <button
                                        type="button"
                                        onClick={() => onSort("entered")}
                                        className="inline-flex cursor-pointer items-center gap-1 hover:text-neutral-800"
                                    >
                                        <span>Exited</span>
                                        <ArrowUpDown className="h-3.5 w-3.5" />
                                    </button>
                                </th>
                            </tr>
                        </thead>

                        <tbody className="divide-y divide-neutral-100 text-neutral-800">
                            {rows.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="py-8 text-center text-neutral-400"
                                    >
                                        No logs found for this selection.
                                    </td>
                                </tr>
                            ) : (
                                rows.map((row) => {
                                    const canInspect = Boolean(row.detail);

                                    return (
                                        <tr
                                            key={row.id}
                                            onClick={() => {
                                                if (!row.detail) return;
                                                setSelectedModal({
                                                    name: row.name,
                                                    code: row.code,
                                                    group: row.group,
                                                    detail: row.detail,
                                                });
                                            }}
                                            className={
                                                canInspect
                                                    ? "cursor-pointer hover:bg-neutral-50/70"
                                                    : "hover:bg-neutral-50/79"
                                            }
                                        >
                                            <td className={`py-3.5 pr-4 font-medium whitespace-nowrap`}>
                                                {row.name}
                                                {row.detail?.is_flagged && (
                                                    <span className="ml-2 inline-block rounded bg-red-100 px-1.5 py-0.5 text-[11px] font-semibold text-red-700">
                                                        Flagged
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {row.code}
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {row.group}
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {period !== 'daily' && row.entered_date && row.entered !== '---' && (
                                                    <div className="text-[11px] leading-tight text-neutral-400">
                                                        {row.entered_date}
                                                    </div>
                                                )}
                                                {row.entered}
                                            </td>
                                            <td className="py-3.5 pl-4 whitespace-nowrap">
                                                {period !== 'daily' && row.exited_date && row.exited_date !== '---' && (
                                                    <div className="text-[11px] leading-tight text-neutral-400">
                                                        {row.exited_date}
                                                    </div>
                                                )}
                                                {row.exited}
                                            </td>
                                        </tr>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>

                {/* footer + pagination */}
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3 pt-2 text-sm">
                    <div className="text-neutral-400">
                        Showing {startItem}-{endItem} of{" "}
                        {pagination.total.toLocaleString()} logs
                    </div>

                    {pagination.last_page > 1 && (
                        <div className="flex items-center gap-1">
                            {Array.from(
                                { length: pagination.last_page },
                                (_, i) => i + 1,
                            ).map((pageNum) => {
                                const isCurrent =
                                    pageNum === pagination.current_page;
                                return (
                                    <button
                                        key={pageNum}
                                        type="button"
                                        onClick={() => onPageChange(pageNum)}
                                        style={
                                            isCurrent
                                                ? { backgroundColor: "#2B8132" }
                                                : undefined
                                        }
                                        className={`h-8 min-2-8 cursor-pointer rounded-md px-2 text-xs font-semibold transition ${
                                            isCurrent
                                                ? "text-white"
                                                : "text-neutral-700 hover:bg-neutral-100"
                                        }`}
                                    >
                                        {pageNum}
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
            <LogDetailModal
                payload={selectedModal}
                onClose={() => setSelectedModal(null)}
            />
        </div>
    );
}
