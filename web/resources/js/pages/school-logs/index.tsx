import { Head } from "@inertiajs/react";
import { useState } from "react";
import ReportsSidebarLayout from "@/components/reports-sidebar";
import PeriodDropdown, {type PeriodKey} from "@/components/period-dropdown";
import DateStripPicker from "@/components/date-strip-picker";

export default function LogsPage() {
  const [period, setPeriod] = useState<PeriodKey>('daily')
  const [selectedDate, setSelectedDate] = useState<string>(() => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  })

  function handleDateChange(nextDate: string) {
    setSelectedDate(nextDate);
    // Fetch logs for `nextDate` (e.g., router.get('/logs', { period: granularity, date: nextDate }, { preserveState: true }))
  }

  return (
    <ReportsSidebarLayout>
      <Head title="School Logs"/>

      <div className="flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-3xl font-bold">School Logs</h1>
        <PeriodDropdown
          value={period}
          onChange={(next: PeriodKey) => setPeriod(next)}
        />
      </div>

      {period === 'daily' && (
        <div className="mt-5">
          <DateStripPicker value={selectedDate} onChange={handleDateChange}/>
        </div>
      )}
    </ReportsSidebarLayout>
  )
}