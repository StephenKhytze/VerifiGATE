import {
    Calendar as CalendarIcon,
    ChevronLeft,
    ChevronRight,
} from "lucide-react";
import { useEffect, useMemo, useRef, useState } from "react";
import { PeriodKey } from "./period-dropdown";

const GREEN = "#2B8132";
const DAY_SHORT = ["SUN", "MON", "TUE", "WED", "THU", "FRI", "SAT"];
const MONTH_SHORT = [
    "JAN",
    "FEB",
    "MAR",
    "APR",
    "MAY",
    "JUN",
    "JUL",
    "AUG",
    "SEP",
    "OCT",
    "NOV",
    "DEC",
];
const MONTH_NAMES = [
    "January",
    "February",
    "March",
    "April",
    "May",
    "June",
    "July",
    "August",
    "September",
    "October",
    "November",
    "December",
];

function toIsoDate(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, "0");
    const d = String(date.getDate()).padStart(2, "0");
    return `${y}-${m}-${d}`;
}

function parseIsoDate(iso: string): Date {
    const [y, m, d] = iso.split("-").map(Number);
    return new Date(y, (m || 1) - 1, d || 1);
}

function addDays(date: Date, days: number): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

function addMonths(date: Date, months: number): Date {
    return new Date(date.getFullYear(), date.getMonth() + months, 1);
}

function startofMondayWeek(date: Date): Date {
    const day = date.getDay();
    const diffToMonday = day === 0 ? -6 : 1 - day;
    return addDays(date, diffToMonday);
}

type StripItem = {
    key: string; // e.g. '2026-12-04', '2026-11-29', '2026-12'
    queryDate: string; // 'YYYY-MM-DD' sent to backend
    topLabel: string; // 'FRI', 'NOV - DEC', or 'DEC'
    mainLabel: string; // '4', '29 - 5', or '2026' (or 'DEC')
    isFuture: boolean;
    isSelected: boolean;
};

type DateStripPickerProps = {
    value: string; // 'YYYY-MM-DD'
    period: PeriodKey;
    onChange: (nextIsoDate: string) => void;
};

export default function DateStripPicker({
    value,
    period,
    onChange,
}: DateStripPickerProps) {
    const selectedDate = useMemo(() => parseIsoDate(value), [value]);
    const todayIso = useMemo(() => toIsoDate(new Date()), []);
    const todayMonthKey = todayIso.slice(0, 7);

    const [isMd, setIsMd] = useState<boolean>(true);

    useEffect(() => {
        const mq = window.matchMedia("(min-width: 768px)");
        const update = () => setIsMd(mq.matches);
        update();
        mq.addEventListener("change", update);
        return () => mq.removeEventListener("change", update);
    }, []);

    const pageCount = useMemo(() => {
        if (period === "daily") return 7;
        if (period === "weekly") return isMd ? 7 : 4;
        return isMd ? 6 : 4;
    }, [period, isMd]);

    // anchor once
    const [anchorDate, setAnchorDate] = useState<Date>(() =>
        startofMondayWeek(selectedDate),
    );
    const [calendarOpen, setCalendarOpen] = useState(false);
    const [viewMonth, setViewMonth] = useState<Date>(
        () => new Date(selectedDate.getFullYear(), selectedDate.getMonth(), 1),
    );

    const containerRef = useRef<HTMLDivElement>(null);
    const lastSelectedByUserRef = useRef<string>(value);

    // re-align strip edge on switch
    useEffect(() => {
        if (lastSelectedByUserRef.current === value) {
            return;
        }
        if (period === "daily" || period === "weekly") {
            setAnchorDate(startofMondayWeek(selectedDate));
        } else {
            const halfStartMonth =
                Math.floor(selectedDate.getMonth() / pageCount) * pageCount;
            setAnchorDate(
                new Date(selectedDate.getFullYear(), halfStartMonth, 1),
            );
        }
    }, [value, selectedDate, period, pageCount]);

    useEffect(() => {
        if (calendarOpen) {
            setViewMonth(
                new Date(
                    selectedDate.getFullYear(),
                    selectedDate.getMonth(),
                    1,
                ),
            );
        }
    }, [calendarOpen, selectedDate]);

    useEffect(() => {
        if (!calendarOpen) return;
        function handleOutsideClick(e: MouseEvent) {
            if (
                containerRef.current &&
                !containerRef.current.contains(e.target as Node)
            ) {
                setCalendarOpen(false);
            }
        }
        document.addEventListener("mousedown", handleOutsideClick);
        return () =>
            document.removeEventListener("mousedown", handleOutsideClick);
    }, [calendarOpen]);

    // build strip
    const stripItems = useMemo<StripItem[]>(() => {
        if (period === "daily") {
            return Array.from({ length: pageCount }, (_, idx) => {
                const d = addDays(anchorDate, idx);
                const iso = toIsoDate(d);
                return {
                    key: iso,
                    queryDate: iso,
                    topLabel: DAY_SHORT[d.getDay()],
                    mainLabel: String(d.getDate()),
                    isFuture: iso > todayIso,
                    isSelected: iso === value,
                };
            });
        }

        if (period === "weekly") {
            const selectedWeekStartIso = toIsoDate(
                startofMondayWeek(selectedDate),
            );
            return Array.from({ length: pageCount }, (_, idx) => {
                const weekStart = addDays(anchorDate, idx * 7);
                const weekEnd = addDays(weekStart, 6);
                const startIso = toIsoDate(weekStart);

                const startMonth = MONTH_SHORT[weekStart.getMonth()];
                const endMonth = MONTH_SHORT[weekEnd.getMonth()];
                const topLabel =
                    startMonth === endMonth
                        ? startMonth
                        : `${startMonth} - ${endMonth}`;

                return {
                    key: startIso,
                    queryDate: startIso,
                    topLabel,
                    mainLabel: `${weekStart.getDate()} - ${weekEnd.getDate()}`,
                    isFuture: startIso > todayIso,
                    isSelected: startIso === selectedWeekStartIso,
                };
            });
        }

        const selectedMonthKey = value.slice(0, 7);
        return Array.from({ length: pageCount }, (_, idx) => {
            const monthStart = addMonths(anchorDate, idx);
            const iso = toIsoDate(monthStart);
            const monthKey = iso.slice(0, 7);
            return {
                key: monthKey,
                queryDate: iso,
                topLabel: String(monthStart.getFullYear()),
                mainLabel: MONTH_SHORT[monthStart.getMonth()],
                isFuture: monthKey > todayMonthKey,
                isSelected: monthKey === selectedMonthKey,
            };
        });
    }, [
        period,
        pageCount,
        anchorDate,
        todayIso,
        todayMonthKey,
        value,
    ]);

    // build days of calendar
    const calendarCells = useMemo(() => {
        const year = viewMonth.getFullYear();
        const month = viewMonth.getMonth();
        const firstWeekday = new Date(year, month, 1).getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();

        const cells: Array<{
            iso: string;
            dayNum: number;
            isFuture: boolean;
            isSelected: boolean;
        } | null> = [];
        for (let i = 0; i < firstWeekday; i++) {
            cells.push(null);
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
    }, [viewMonth, todayIso, value]);

    // shift one page
    function shiftPage(direction: -1 | 1) {
        if (period === "daily") {
            setAnchorDate((prev) => addDays(prev, direction * 7));
        } else if (period === "weekly") {
            setAnchorDate((prev) => addDays(prev, direction * pageCount * 7));
        } else {
            setAnchorDate((prev) => addMonths(prev, direction * pageCount));
        }
    }

    function selectDate(iso: string, fromCalendar = false) {
        if (iso > todayIso) return;
        lastSelectedByUserRef.current = iso;
        onChange(iso);

        if (fromCalendar) {
            const picked = parseIsoDate(iso);
            if (period === "daily" || period === "weekly") {
                setAnchorDate(startofMondayWeek(picked));
            } else {
                const halfStartMonth =
                    Math.floor(picked.getMonth() / pageCount) * pageCount;
                setAnchorDate(
                    new Date(picked.getFullYear(), halfStartMonth, 1),
                );
            }
        }

        setCalendarOpen(false);
    }

    return (
        <div ref={containerRef} className="relative">
            <div className="flex gap-3 lg:h-30 flex-col lg:flex-row">
                {/* main date strip */}
                <div className="flex flex-1 items-center justify-between rounded-xl border border-neutral-200 bg-white px-1 md:px-3 py-2 shadow-xs">
                    <button
                        type="button"
                        onClick={() => shiftPage(-1)}
                        aria-label="Previous"
                        className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-neutral-700 hover:bg-neutral-100 cursor-pointer"
                    >
                        <ChevronLeft className="h-5 w-5" />
                    </button>
                    <div className="flex-1 flex justify-evenly">
                        {stripItems.map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                disabled={item.isFuture}
                                onClick={() => selectDate(item.queryDate)}
                                className={`flex h-16 w-10 shrink-0 flex-col items-center justify-center rounded-xl py-1 transition sm:h-20 sm:w-16 md:w-20 whitespace-nowrap ${
                                    item.isFuture
                                        ? "cursor-not-allowed text-neutral-300"
                                        : item.isSelected
                                          ? "font-bold text-white shadow-xs"
                                          : "cursor-pointer text-neutral-800 hover:bg-neutral-100"
                                }`}
                                style={
                                    item.isSelected && !item.isFuture
                                        ? { backgroundColor: GREEN }
                                        : undefined
                                }
                            >
                                <span className="text-[10px] font-semibold tracking-wider uppercase">
                                    {item.topLabel}
                                </span>
                                <span
                                    className={`leading-tight font-bold ${
                                        period === "weekly"
                                            ? "text-base"
                                            : "text-xl"
                                    }`}
                                >
                                    {item.mainLabel}
                                </span>
                            </button>
                        ))}
                    </div>

                    <button
                        type="button"
                        onClick={() => shiftPage(1)}
                        aria-label="Next"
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
                    className="flex py-2 lg:py-0 w-full lg:w-25 shrink-0 items-center justify-center rounded-xl border border-neutral-200 bg-white text-neutral-800 shadow-xs hover:bg-neutral-50 cursor-pointer"
                >
                    <CalendarIcon className="h-6 w-6" />
                </button>
            </div>

            {/* month calendar popover */}
            {calendarOpen && (
                <div className="absolute right-0 z-30 mt-2 w-full lg:w-80 rounded-2xl border border-neutral-200 bg-white p-4 shadow-lg">
                    <div className="mb-3 flex items-center justify-between">
                        <button
                            type="button"
                            onClick={() => {
                                setViewMonth(
                                    (m) =>
                                        new Date(
                                            m.getFullYear(),
                                            m.getMonth() - 1,
                                            1,
                                        ),
                                );
                            }}
                            aria-label="Previous month"
                            className="rounded-lg p-1.5 hover:bg-neutral-100 cursor-pointer"
                        >
                            <ChevronLeft className="h-4 w-4" />
                        </button>
                        <div className="text-base font-bold">
                            {MONTH_NAMES[viewMonth.getMonth()]}{" "}
                            {viewMonth.getFullYear()}
                        </div>
                        <button
                            type="button"
                            onClick={() =>
                                setViewMonth(
                                    (m) =>
                                        new Date(
                                            m.getFullYear(),
                                            m.getMonth() + 1,
                                            1,
                                        ),
                                )
                            }
                            aria-label="Next month"
                            className="rounded-lg p-1.5 hover:bg-neutral-100 cursor-pointer"
                        >
                            <ChevronRight className="h-4 w-4" />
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
                                return (
                                    <div key={`empty-${i}`} className="h-9" />
                                );
                            }
                            return (
                                <button
                                    key={cell.iso}
                                    type="button"
                                    disabled={cell.isFuture}
                                    onClick={() => selectDate(cell.iso, true)}
                                    className={`h-9 w-full rounded-lg font-medium transition ${
                                        cell.isFuture
                                            ? "cursor-not-allowed text-neutral-300"
                                            : cell.isSelected
                                              ? "font-bold text-white"
                                              : "cursor-pointer text-neutral-800 hover:bg-neutral-100"
                                    }`}
                                    style={
                                        cell.isSelected && !cell.isFuture
                                            ? { backgroundColor: GREEN }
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
            <div className="w-full h-px bg-neutral-500 my-6 md:my-10"></div>
        </div>
    );
}
