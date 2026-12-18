import { Pencil, RotateCcw, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { GRAY } from '@/components/reports/colors';
import { cn } from '@/lib/utils';
import type { GuardianRow } from '@/types/visitors';

const BUTTON =
    'inline-flex size-10 items-center justify-center rounded-md border border-black bg-white text-black transition-colors focus-visible:ring-2 focus-visible:ring-[#15325A]/40 focus-visible:outline-none';
const HOVER_NAVY = 'hover:border-[#15325A] hover:bg-[#15325A] hover:text-white';
const HOVER_RED = 'hover:border-[#C52F37] hover:bg-[#C52F37] hover:text-white';
const HOVER_GREEN =
    'hover:border-[#2B8132] hover:bg-[#2B8132] hover:text-white';

type Props = {
    rows: GuardianRow[];
    canManage: boolean;
    onEdit: (row: GuardianRow) => void;
    onToggleActive: (row: GuardianRow) => void;
};

function RowButton({
    label,
    hover,
    onClick,
    children,
}: {
    label: string;
    hover: string;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            onClick={onClick}
            className={cn(BUTTON, hover)}
        >
            {children}
        </button>
    );
}

export default function GuardiansTable({
    rows,
    canManage,
    onEdit,
    onToggleActive,
}: Props) {
    return (
        <table className="w-full text-left text-lg">
            <thead style={{ color: GRAY }}>
                <tr className="border-b border-neutral-300">
                    <th className="pr-4 pb-3 font-normal">Name</th>
                    <th className="pr-4 pb-3 font-normal">Mobile Number</th>
                    <th className="pr-4 pb-3 font-normal">Students</th>
                    <th className="pr-4 pb-3 font-normal">Status</th>
                    {canManage && <th className="pb-3 font-normal">Actions</th>}
                </tr>
            </thead>
            <tbody>
                {rows.length === 0 && (
                    <tr>
                        <td
                            colSpan={canManage ? 5 : 4}
                            className="py-6 text-center"
                            style={{ color: GRAY }}
                        >
                            No guardians to show.
                        </td>
                    </tr>
                )}
                {rows.map((row) => (
                    <tr
                        key={row.id}
                        className={cn(
                            'border-b border-neutral-300',
                            !row.is_active && 'text-neutral-500',
                        )}
                    >
                        <td className="py-4 pr-4">
                            <span
                                className="block max-w-[24rem] truncate"
                                title={row.name}
                            >
                                {row.name}
                            </span>
                        </td>
                        <td className="py-4 pr-4">{row.mobile_hint ?? '—'}</td>
                        <td className="py-4 pr-4">{row.students}</td>
                        <td className="py-4 pr-4">
                            {row.is_active ? (
                                'Active'
                            ) : (
                                <span className="rounded-full bg-neutral-200 px-2 py-0.5 text-sm text-neutral-600">
                                    Inactive
                                </span>
                            )}
                        </td>
                        {canManage && (
                            <td className="py-4">
                                <div className="flex gap-1.5">
                                    <RowButton
                                        label={`Edit ${row.name}`}
                                        hover={HOVER_NAVY}
                                        onClick={() => onEdit(row)}
                                    >
                                        <Pencil className="size-4" />
                                    </RowButton>
                                    {row.is_active ? (
                                        <RowButton
                                            label={`Deactivate ${row.name}`}
                                            hover={HOVER_RED}
                                            onClick={() => onToggleActive(row)}
                                        >
                                            <Trash2 className="size-4" />
                                        </RowButton>
                                    ) : (
                                        <RowButton
                                            label={`Reactivate ${row.name}`}
                                            hover={HOVER_GREEN}
                                            onClick={() => onToggleActive(row)}
                                        >
                                            <RotateCcw className="size-4" />
                                        </RowButton>
                                    )}
                                </div>
                            </td>
                        )}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
