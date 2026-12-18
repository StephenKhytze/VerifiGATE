import { Head, router } from "@inertiajs/react";
import PeriodDropdown, { type PeriodKey } from "@/components/period-dropdown";
import DateStripPicker from "@/components/date-strip-picker";
import PersonTypeSegmented, {
    PersonTypeKey,
} from "@/components/person-type-segmented";
import LogsTableSection, {
    type LogRow,
    type StatusTabKey,
} from "@/components/logs-table-section";

const GREEN = "#2B8132";
const RED = "#C52F37";

type LogsPageProps = {
    filters: {
        period: PeriodKey;
        date: string;
        person_type: PersonTypeKey;
        status_tab: StatusTabKey | null;
        search: string;
        sort_by: "name" | "code" | "group" | "entered" | "exited";
        sort_dir: "asc" | "desc";
    };
    stats: {
        entered: number;
        exited: number;
        dateLabel: string;
        present: number;
        absent: number;
        late: number;
    };
    logs: {
        data: LogRow[];
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
};

/**
 * School Logs page (/logs, ReportsLayout).
 * Backend: SchoolLogsController@index; filterable by daily/weekly/monthly window, person type,
 * attendance status tab, search, and sortable columns.
 */
export default function SchoolLogsPage({
    filters,
    stats,
    logs,
}: LogsPageProps) {
    const activePersonType: PersonTypeKey = filters.person_type ?? "students";

    function updateFilters(next: {
        period?: PeriodKey;
        date?: string;
        person_type?: PersonTypeKey;
        status_tab?: StatusTabKey | null;
        search?: string;
        sort_by?: "name" | "code" | "group" | "entered" | "exited";
        sort_dir?: "asc" | "desc";
        page?: number;
    }) {
        const nextStatusTab =
            "status_tab" in next
                ? next.status_tab
                : (filters.status_tab ?? null);

        router.get(
            "/logs",
            {
                period: next.period ?? filters.period,
                date: next.date ?? filters.date,
                person_type: next.person_type ?? activePersonType,
                status_tab: nextStatusTab ?? undefined,
                search: next.search ?? filters.search ?? "",
                sort_by: next.sort_by ?? filters.sort_by ?? "name",
                sort_dir: next.sort_dir ?? filters.sort_dir ?? "asc",
                page: next.page ?? logs.current_page,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    }

    return (
        <>
            <Head title="School Logs" />

            <div className="relative flex flex-wrap items-center justify-between gap-3">
                <h1 className="mb-15 text-3xl font-bold md:mb-0">
                    School Logs
                </h1>
                <div className="absolute top-0 left-0 right-0 flex w-full flex-col-reverse items-end justify-between gap-3 md:relative md:flex-row md:items-baseline lg:flex-1">
                    <PersonTypeSegmented
                        value={activePersonType}
                        onChange={(nextPersonType) =>
                            updateFilters({
                                person_type: nextPersonType,
                                status_tab: null,
                                page: 1,
                            })
                        }
                    />
                    <PeriodDropdown
                        value={filters.period}
                        onChange={(nextPeriod) =>
                            updateFilters({ period: nextPeriod, page: 1 })
                        }
                    />
                </div>
            </div>

            {/* date strip */}
            <div className="mt-3 md:mt-5">
                <DateStripPicker
                    value={filters.date}
                    period={filters.period}
                    onChange={(nextDate) => updateFilters({ date: nextDate, page: 1 })}
                />
            </div>

            {/* summary cards */}
            <div className="mt-6 grid grid-cols-1 gap-5 md:grid-cols-2">
                <div
                    className="rounded-2xl border-2 bg-white px-7 py-5 shadow-xs"
                    style={{ borderColor: GREEN }}
                >
                    <div className="text-xl font-bold" style={{ color: GREEN }}>
                        Total Entered
                    </div>
                    <div className="mt-0.5 text-sm text-neutral-500">
                        {stats.dateLabel}
                    </div>
                    <div
                        className="mt-2 text-4xl font-bold tracking-tight"
                        style={{ color: GREEN }}
                    >
                        {stats.entered.toLocaleString()}
                    </div>
                </div>
                <div
                    className="rounded-2xl border-2 bg-white px-7 py-5 shadow-xs"
                    style={{ borderColor: RED }}
                >
                    <div className="text-xl font-bold" style={{ color: RED }}>
                        Total Exited
                    </div>
                    <div className="mt-0.5 text-sm text-neutral-500">
                        {stats.dateLabel}
                    </div>
                    <div
                        className="mt-2 text-4xl font-bold tracking-tight"
                        style={{ color: RED }}
                    >
                        {stats.exited.toLocaleString()}
                    </div>
                </div>
            </div>

            {/* line element */}
            <div className="my-6 h-px w-full bg-neutral-500 md:my-10"></div>

            {/* logs table */}
            <LogsTableSection
                period={filters.period}
                personType={activePersonType}
                activeTab={filters.status_tab ?? null}
                onTabChange={(nextTab) =>
                    updateFilters({ status_tab: nextTab, page: 1 })
                }
                counts={{
                    present: stats.present ?? 0,
                    absent: stats.absent ?? 0,
                    late: stats.late ?? 0,
                }}
                rows={logs.data}
                pagination={{
                    current_page: logs.current_page,
                    last_page: logs.last_page,
                    total: logs.total,
                    per_page: logs.per_page,
                }}
                search={filters.search ?? ""}
                onSearchChange={(nextSearch) =>
                  updateFilters({ search: nextSearch, page: 1 })
                }
                sortBy={filters.sort_by ?? "name"}
                sortDir={filters.sort_dir ?? "asc"}
                onSort={(col) => {
                  const nextDir =
                    (filters.sort_by ?? "name") === col &&
                    filters.sort_dir === "asc"
                      ? "desc"
                      : "asc";
                  updateFilters({ sort_by: col, sort_dir: nextDir });
                }}
                onPageChange={(nextPage) => updateFilters({ page: nextPage })}
            />
        </>
    );
}
