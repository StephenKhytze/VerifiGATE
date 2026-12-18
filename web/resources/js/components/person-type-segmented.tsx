import "@fontsource/afacad/400.css";
import "@fontsource/afacad/500.css";
import "@fontsource/afacad/600.css";
import "@fontsource/afacad/700.css";
import { useMemo } from "react";

export type PersonTypeKey =
    | "students"
    | "visitors"
    | "faculty"
    | "employees"
    | "all";

const GREEN = "#2B8132";
const FONT = "'Afacad', ui-sans-serif, system-ui, sans-serif";

const ALL_OPTIONS: { value: PersonTypeKey; label: string }[] = [
    { value: "students", label: "Students" },
    { value: "visitors", label: "Visitors" },
    { value: "faculty", label: "Faculty" },
    { value: "employees", label: "Employees" },
    { value: "all", label: "All" },
];

type PersonTypeSegmentedProps = {
    value: PersonTypeKey;
    onChange: (next: PersonTypeKey) => void;
    disabled?: boolean;
    exclude?: PersonTypeKey[];
};

export default function PersonTypeSegmented({
    value,
    onChange,
    disabled = false,
    exclude,
}: PersonTypeSegmentedProps) {
    const visibleOptions = useMemo(
        () => (exclude?.length ? ALL_OPTIONS.filter((o) => !exclude.includes(o.value)) : ALL_OPTIONS),
        [exclude],
    );
    const activeIndex = Math.max(
        0,
        visibleOptions.findIndex((o) => o.value === value),
    );

    return (
        <div
            role="group"
            aria-label="Person type filter"
            style={{ 
                fontFamily: FONT,
                gridTemplateColumns: `repeat(${visibleOptions.length}, minmax(0, 1fr))`
             }}
            className="relative inline-grid items-center rounded-lg border border-neutral-300 p-1 text-sm font-medium h-10 bg-white lg:mx-auto w-full md:w-auto"
        >
            {/* sliding active pill */}
            <span
                aria-hidden="true"
                className="pointer-events-none absolute top-1 bottom-1 left-1 rounded-md transition-transform duration-200 ease-out"
                style={{
                    width: `calc((100% - 0.5rem) / ${visibleOptions.length})`,
                    transform: `translateX(${activeIndex * 100}%)`,
                    backgroundColor: GREEN,
                }}
            />

            {visibleOptions.map((option) => {
                const isActive = option.value === value;
                return (
                    <button
                        key={option.value}
                        type="button"
                        disabled={disabled}
                        onClick={() => onChange(option.value)}
                        className={`relative z-10 cursor-pointer rounded-md px-1.5 md:px-3 py-1.5 text-center whitespace-nowrap transition-colors disabled:cursor-not-allowed disabled:opacity-60 ${
                            isActive
                                ? "font-semibold text-white"
                                : "text-neutral-700 hover:text-black"
                        }`}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
