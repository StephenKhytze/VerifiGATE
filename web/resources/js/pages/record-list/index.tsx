import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import DateStripPicker from "@/components/date-strip-picker";
import PeriodDropdown, { type PeriodKey } from "@/components/period-dropdown";
import PersonTypeSegmented, {
    type PersonTypeKey,
} from "@/components/person-type-segmented";
import RecordsTableSection, {
    AttendanceRecordRow,
    RecordSortColumn,
    RecordTabKey,
    ViolationRecordRow,
} from "@/components/record-list/records-table-section";
import type { Viewer } from "@/types/reports";
import type { ViolationDetailItem } from "@/components/record-list/violations-records-modal";
import { AttendanceDetailItem } from "@/components/record-list/attendance-records-modal";

type RecordListPersonType = Exclude<PersonTypeKey, "visitors">;

type RecordListFilters = {
    tab: RecordTabKey;
    period: PeriodKey;
    person_type: RecordListPersonType;
    date: string;
    search: string;
    sort_by?: RecordSortColumn;
    sort_dir: "asc" | "desc";
};

type AttendanceSummaryRow = {
    id: string | number;
    name: string;
    code: string;
    meta?: string;
    present: number;
    absent: number;
    late: number;
    records?: AttendanceDetailItem;
};

type ViolationRow = {
    id: string | number;
    name: string;
    code: string;
    meta?: string;
    non_compliant: number;
    flagged: number;
    violations: ViolationDetailItem[];
};

type RecordListCounts = {
    attendance?: number | null;
    violations?: number | null;
    non_compliant?: number | null;
    flagged?: number | null;
};

type Props = {
    viewer: Viewer;
    is_faculty?: boolean;
    filters: RecordListFilters;
    counts?: RecordListCounts;
    records: {
        data: Array<AttendanceSummaryRow | ViolationRow>;
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
};

const EXCLUDED_PERSON_TYPES: PersonTypeKey[] = ["visitors"];

export default function RecordListPage({
    viewer,
    is_faculty = false,
    filters,
    counts,
    records,
}: Props) {
    console.log("RecordList props:", { is_faculty, filters, viewer });
    const [search, setSearch] = useState(filters.search);
    const currentSortBy: RecordSortColumn =
        filters.sort_by ?? (filters.tab === "violations" ? "flagged" : "name");
    const currentSortDir: "asc" | "desc" = filters.sort_dir ?? "asc";

    function handleSort(column: RecordSortColumn) {
        const nextDir: "asc" | "desc" =
            currentSortBy === column && currentSortDir === "asc"
                ? "desc"
                : "asc";

        visit({
            sort_by: column,
            sort_dir: nextDir,
            page: 1,
        });
    }

    function visit(overrides: Partial<RecordListFilters> & { page?: number }) {
        router.get(
            "/records",
            {
                tab: overrides.tab ?? filters.tab,
                period: overrides.period ?? filters.period,
                person_type: overrides.person_type ?? filters.person_type,
                date: overrides.date ?? filters.date,
                search: overrides.search ?? search,
                sort_by: overrides.sort_by ?? filters.sort_by,
                sort_dir: overrides.sort_dir ?? filters.sort_dir,
                ...(overrides.page ? { page: overrides.page } : {}),
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Record List" />

            <div className="relative flex flex-wrap items-center justify-between gap-3">
                <h1 className="mb-15 text-3xl font-bold md:mb-0">
                    Record List
                </h1>

                <div className="absolute top-0 left-0 right-0 flex w-full flex-col-reverse items-end justify-between gap-3 md:relative md:flex-row md:items-baseline lg:flex-1">
                    {!is_faculty ? (
                        <PersonTypeSegmented
                            value={filters.person_type}
                            exclude={EXCLUDED_PERSON_TYPES}
                            onChange={(next) => {
                                if (next !== "visitors") {
                                    visit({ person_type: next });
                                }
                            }}
                        />
                    ) : (
                        <div />
                    )}

                    <PeriodDropdown
                        value={filters.period}
                        onChange={(period) => visit({ period })}
                    />
                </div>
            </div>

            {/* date strip */}
            <div className="mt-3 md:mt-5">
                <DateStripPicker
                    value={filters.date}
                    period={filters.period}
                    onChange={(date) => visit({ date })}
                />
            </div>

            {/* records table */}
            <RecordsTableSection
                personType={filters.person_type}
                activeTab={filters.tab}
                onTabChange={(tab) => visit({ tab })}
                isFaculty={Boolean(is_faculty)}
                counts={counts}
                attendanceRows={
                    filters.tab === "attendance"
                        ? (records.data as AttendanceRecordRow[])
                        : []
                }
                violationRows={
                    filters.tab === "violations"
                        ? (records.data as ViolationRecordRow[])
                        : []
                }
                pagination={{
                    current_page: records.current_page,
                    last_page: records.last_page,
                    total: records.total,
                    per_page: records.per_page,
                }}
                search={search}
                onSearchChange={(nextSearch) => {
                    setSearch(nextSearch);
                    visit({ search: nextSearch });
                }}
                sortBy={currentSortBy}
                sortDir={currentSortDir}
                onSort={handleSort}
                onPageChange={(page) => visit({ page })}
            />
        </>
    );
}
