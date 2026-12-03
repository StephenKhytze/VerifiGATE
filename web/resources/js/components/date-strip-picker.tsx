import { Calendar as CalendarIcon, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

const GREEN = '#2B8132';
const DAY_SHORT = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT']
const MONTH_NAMES = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December'
]

function toIsoDate(date: Date): string {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`
}

function parseIsoDate(iso: string): Date {
  const [y, m, d] = iso.split('-').map(Number);
  return new Date(y, (m || 1) - 1 , d || 1)
}

function addDays(date: Date, days: number): Date {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days)
}

type DateStripPickerProps = {
  value: string; // 'YYYY-MM-DD'
  onChange: (nextIsoDate: string) => void;
  visibleCount?: number
};

export default function DateStripPicker({
  value,
  onChange,
  visibleCount = 9,
}: DateStripPickerProps) {
  const selectedDate = useMemo(() => parseIsoDate(value), [value])
  const todayIso = useMemo(() => toIsoDate(new Date()), [])

  // anchor once
  const [anchorDate, setAnchorDate] = useState<Date>(() => parseIsoDate(todayIso));
  const [calendarOpen, setCalendarOpen] = useState(false);
  const [viewMonth, setViewMonth] = useState<Date>(
    () => new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1)
  )
  const [isMd, setIsMd] = useState<boolean>(true)

  useEffect(() => {
    const mq = window.matchMedia('(min-width: 768px)');
    const update = () => setIsMd(mq.matches);
    update();
    mq.addEventListener('change', update);
    return () => mq.removeEventListener('change', update);
  }, []);

  const effectiveCount = isMd ? visibleCount : Math.min(visibleCount, 3)

  const containerRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (calendarOpen) {
      setViewMonth(new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1))
    }
  }, [calendarOpen, selectedDate])

  useEffect(() => {
    if (!calendarOpen) return;
    function handleOutsideClick(e: MouseEvent) {
      if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
        setCalendarOpen(false);
      }
    }
    document.addEventListener('mousedown', handleOutsideClick);
    return () => document.removeEventListener('mousedown', handleOutsideClick);
  }, [calendarOpen]);

  // build days of strip
  const stripDays = useMemo(() => {
    const half = Math.floor(effectiveCount / 2)
    return Array.from({ length: effectiveCount }, (_, idx) => {
      const d = addDays(anchorDate, idx - half);
      const iso = toIsoDate(d)
      return {
        date: d,
        iso,
        dayLabel: DAY_SHORT[d.getDay()],
        dayNum: d.getDate(),
        isFuture: iso > todayIso,
        isSelected: iso === value,
      };
    });
  }, [anchorDate, effectiveCount, todayIso, value]);

  // build days of calendar
  const calendarCells = useMemo(() => {
    const year = viewMonth.getFullYear();
    const month = viewMonth.getMonth();
    const firstWeekday = new Date(year, month, 1).getDay();
    const daysInMonth = new Date(year, month + 1, 0).getDate();

    const cells: Array<{ iso: string; dayNum: number; isFuture: boolean; isSelected: boolean; } | null> = [];
    for (let i = 0; i < firstWeekday; i++) {
      cells.push(null)
    }
    for (let day = 1; day <= daysInMonth; day++) {
      const d = new Date(year, month, day);
      const iso = toIsoDate(d);
      cells.push({
        iso,
        dayNum: day,
        isFuture: iso > todayIso,
        isSelected: iso === value,
      });
    }
    return cells;
  }, [viewMonth, todayIso, value])

  // currently set to effectiveCount; change if necessary
  function shiftStrip(deltaDays: number) {
    setAnchorDate((prev) => addDays(prev, deltaDays))
  }

  function selectDate(iso: string, fromCalendar = false) {
    if (iso > todayIso) return;
    onChange(iso);
    
    if (fromCalendar) {
      const picked = parseIsoDate(iso);
      const isVisible = stripDays.some((d) => d.iso === iso);
      if (!isVisible) {
        setAnchorDate(picked);
      }
    }

    setCalendarOpen(false);
  }

  return (
    <div ref={containerRef} className="relative">
      <div className="flex gap-3 h-25 md:h-30">
        {/* main date strip */}
        <div className="flex flex-1 items-center justify-between rounded-xl border border-neutral-200 bg-white px-3 py-2 shadow-xs">
          <button
            type="button"
            onClick={() => shiftStrip(-effectiveCount)}
            aria-label="Previous days"
            className='flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-neutral-700 hover:bg-neutral-100 cursor-pointer'
          >
            <ChevronLeft className='h-5 w-5' />
          </button>
          <div className="flex-1 flex justify-evenly">
            {stripDays.map((item) => (
              <button
                key={item.iso}
                type="button"
                disabled={item.isFuture}
                onClick={() => selectDate(item.iso)}
                className={`flex flex-col items-center justify-center rounded-xl py-1.5 transition w-15 h-15 md:w-20 md:h-20 shrink-0 mx-1 md:mx-2 ${
                  item.isFuture
                    ? 'cursor-not-allowed text-neutral-300'
                    : item.isSelected
                      ? 'font-bold text-white shadow-xs'
                      : 'cursor-pointer text-neutral-800 hover:bg-neutral-100'
                }`}
                style={item.isSelected && !item.isFuture ? { backgroundColor: GREEN } : undefined}
              >
                <span className="text-[10px] font-semibold tracking-wider uppercase">
                  {item.dayLabel}
                </span>
                <span className="text-xl leading-tight font-bold">
                  {item.dayNum}
                </span>
              </button>
            ))}
          </div>
          <button
            type="button"
            onClick={() => shiftStrip(effectiveCount)}
            aria-label="Next days"
            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-neutral-700 hover:bg-neutral-100 cursor-pointer"
          >
            <ChevronRight className="h-5 w-5" />
          </button>
        </div>
        {/* calendar popup button */}
        <button
          type="button"
          onClick={() => setCalendarOpen((o) => !o)}
          aria-label="Open calendar"
          aria-expanded={calendarOpen}
          className="flex w-20 md:w-25 shrink-0 items-center justify-center rounded-xl border border-neutral-200 bg-white text-neutral-800 shadow-xs hover:bg-neutral-50 cursor-pointer"
        >
          <CalendarIcon className="h-6 w-6" />
        </button>
      </div>

      {/* month calendar popover */}
      {calendarOpen && (
        <div className="absolute top-full right-0 z-30 mt-2 w-80 rounded-2xl border border-neutral-200 bg-white p-4 shadow-lg">
          <div className="mb-3 flex items-center justify-between">
            <button
              type="button"
              onClick={() => {
                setViewMonth((m) => new Date(m.getFullYear(), m.getMonth() -1, 1))
              }}
              aria-label="Previous month"
              className="rounded-lg p-1.5 hover:bg-neutral-100 cursor-pointer"
            >
              <ChevronLeft className="h-4 w-4" />
            </button>
            <div className="text-base font-bold">
              {MONTH_NAMES[viewMonth.getMonth()]} {viewMonth.getFullYear()}
            </div>
            <button
              type="button"
              onClick={() =>
                setViewMonth((m) => new Date(m.getFullYear(), m.getMonth() + 1, 1))
              }
              aria-label="Next month"
              className="rounded-lg p-1.5 hover:bg-neutral-100 cursor-pointer"
            >
              <ChevronRight className="h-4 w-4"/>
            </button>
          </div>

          <div className="grid grid-cols-7 gap-1 text-center text-[11px] font-semibold text-neutral-400">
              {DAY_SHORT.map((d) => (
                <div key={d} className="py-1">
                  {d}
                </div>
              ))}
          </div>

          <div className="mt-1 grid grid-cols-7 gap-1 text-center text-sm">
              {calendarCells.map((cell, i) => {
                if (!cell) {
                  return <div key={`empty-${i}`} className="h-9" />;
                }
                return (
                  <button
                    key={cell.iso}
                    type="button"
                    disabled={cell.isFuture}
                    onClick={() => selectDate(cell.iso, true)}
                    className={`h-9 w-full rounded-lg font-medium transition ${
                      cell.isFuture
                        ? 'cursor-not-allowed text-neutral-300'
                        : cell.isSelected
                          ? 'font-bold text-white'
                          : 'cursor-pointer text-neutral-800 hover:bg-neutral-100'
                    }`}
                    style={
                      cell.isSelected && !cell.isFuture
                        ? { backgroundColor: GREEN}
                        : undefined 
                    }
                  >
                    {cell.dayNum}
                  </button>
                );
              })}
          </div>
        </div>
      )}

      {/* line element */}
      <div className="w-full h-px bg-[#00000050] my-6 md:my-10"></div>
    </div>
  );
}