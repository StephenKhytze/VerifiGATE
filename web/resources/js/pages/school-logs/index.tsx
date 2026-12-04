import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import ReportsSidebarLayout from "@/components/reports-sidebar";
import PeriodDropdown, {type PeriodKey} from "@/components/period-dropdown";
import DateStripPicker from "@/components/date-strip-picker";
import PersonTypeSegmented, { PersonTypeKey } from "@/components/person-type-segmented";

const GREEN = '#2B8132';
const RED = '#C52F37';

type LogsPageProps = {
  filters: {
    period: PeriodKey;
    date: string;
    person_type: PersonTypeKey
  };
  stats: {
    entered: number;
    exited: number;
    dateLabel: string;
  };
};

export default function SchoolLogsPage({ filters, stats}: LogsPageProps) {
  function updateFilters(next: { period?: PeriodKey; date?: string; person_type?: PersonTypeKey }) {
    router.get(
      '/logs',
      {
        period: next.period ?? filters.period,
        date: next.date ?? filters.date,
        person_type: next.person_type ?? filters.person_type,
      },
      {
        preserveState: true,
        preserveScroll: true,
        replace: true,
      },
    );
  }

  return (
    <ReportsSidebarLayout>
      <Head title="School Logs"/>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-3xl font-bold">School Logs</h1>
        <div className="w-full flex justify-between gap-3 lg:flex-1">
          <PersonTypeSegmented
            value={filters.person_type}
            onChange={(nextPersonType) => updateFilters({ person_type: nextPersonType })}
          />
          <PeriodDropdown
            value={filters.period}
            onChange={(nextPeriod) => updateFilters({ period: nextPeriod })}
          />
        </div>
      </div>

      {/* date strip */}
      <div className="mt-5">
        < DateStripPicker
           value={filters.date}
           period={filters.period}
           onChange={(nextDate) => updateFilters({ date: nextDate })}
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
      <div className="w-full h-px bg-neutral-500 my-6 md:my-10"></div>

    </ReportsSidebarLayout>
  )
}