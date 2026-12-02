import { Pencil, RotateCcw, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { GRAY } from '@/components/reports/colors';
import { cn } from '@/lib/utils';
import type { AccountRow } from '@/types/accounts';

// Hover colours are NAVY, RED and GREEN from reports/colors.
const BUTTON =
    'inline-flex items-center justify-center rounded-md border border-black bg-white text-black transition-colors focus-visible:ring-2 focus-visible:ring-[#15325A]/40 focus-visible:outline-none';
const HOVER_NAVY = 'hover:border-[#15325A] hover:bg-[#15325A] hover:text-white';
const HOVER_RED = 'hover:border-[#C52F37] hover:bg-[#C52F37] hover:text-white';
const HOVER_GREEN =
    'hover:border-[#2B8132] hover:bg-[#2B8132] hover:text-white';

type Props = {
    rows: AccountRow[];
    typeLabels: Record<string, string>;
    canEdit: boolean;
    canDeactivate: boolean;
    viewerIsAdmin: boolean;
    onViewPermissions?: (row: AccountRow) => void;
    onEdit?: (row: AccountRow) => void;
    onToggleActive?: (row: AccountRow) => void;
};

function RowButton({
    label,
    hover,
    onClick,
    blockedReason,
    className,
    children,
}: {
    label: string;
    hover: string;
    onClick?: () => void;
    blockedReason?: string;
    className?: string;
    children: ReactNode;
}) {
    const blocked = blockedReason !== undefined;
    const inactive = blocked || onClick === undefined;

    return (
        <button
            type="button"
            aria-label={label}
            aria-disabled={inactive || undefined}
            title={
                blockedReason ??
                (onClick === undefined ? 'Not available yet' : label)
            }
            onClick={inactive ? undefined : onClick}
            className={cn(BUTTON, blocked ? 'opacity-40' : hover, className)}
        >
            {children}
        </button>
    );
}

export default function AccountsTable({
    rows,
    typeLabels,
    canEdit,
    canDeactivate,
    viewerIsAdmin,
    onViewPermissions,
    onEdit,
    onToggleActive,
}: Props) {
    const showActions = canEdit || canDeactivate;

    return (
        <table className="w-full text-left text-lg">
            <thead style={{ color: GRAY }}>
                <tr className="border-b border-neutral-300">
                    <th className="pr-4 pb-3 font-normal">Username</th>
                    <th className="pr-4 pb-3 font-normal">Account Owner</th>
                    <th className="pr-4 pb-3 font-normal">Account Type</th>
                    <th className="pr-4 pb-3 font-normal">Permissions</th>
                    {showActions && (
                        <th className="pb-3 font-normal">Actions</th>
                    )}
                </tr>
            </thead>
            <tbody>
                {rows.length === 0 && (
                    <tr>
                        <td
                            colSpan={showActions ? 5 : 4}
                            className="py-6 text-center"
                            style={{ color: GRAY }}
                        >
                            No accounts to show.
                        </td>
                    </tr>
                )}
                {rows.map((row) => {
                    const label = row.username ?? row.owner;
                    const adminOnly =
                        row.account_type === 'admin' && !viewerIsAdmin
                            ? 'Only an admin can manage admin accounts'
                            : undefined;

                    return (
                        <tr
                            key={row.id}
                            className={cn(
                                'border-b border-neutral-300',
                                !row.is_active && 'text-neutral-500',
                            )}
                        >
                            <td className="py-4 pr-4">
                                <span
                                    className="block max-w-[14rem] truncate"
                                    title={row.username ?? undefined}
                                >
                                    {row.username ?? '—'}
                                </span>
                            </td>
                            <td className="py-4 pr-4">
                                <span
                                    className="block max-w-[24rem] truncate"
                                    title={row.owner}
                                >
                                    {row.owner}
                                </span>
                            </td>
                            <td className="py-4 pr-4">
                                <span>{typeLabels[row.account_type]}</span>
                                {!row.is_active && (
                                    <span className="ml-2 rounded-full bg-neutral-200 px-2 py-0.5 text-sm text-neutral-600">
                                        Deactivated
                                    </span>
                                )}
                            </td>
                            <td className="py-4 pr-4">
                                <RowButton
                                    label={`View permissions of ${label}`}
                                    hover={HOVER_NAVY}
                                    onClick={
                                        onViewPermissions &&
                                        (() => onViewPermissions(row))
                                    }
                                    className="h-10 px-4"
                                >
                                    View Permissions
                                </RowButton>
                            </td>
                            {showActions && (
                                <td className="py-4">
                                    <div className="flex gap-1.5">
                                        {canEdit && (
                                            <RowButton
                                                label={`Edit ${label}`}
                                                hover={HOVER_NAVY}
                                                onClick={
                                                    onEdit &&
                                                    (() => onEdit(row))
                                                }
                                                blockedReason={adminOnly}
                                                className="size-10"
                                            >
                                                <Pencil className="size-4" />
                                            </RowButton>
                                        )}
                                        {canDeactivate &&
                                            (row.is_active ? (
                                                <RowButton
                                                    label={`Deactivate ${label}`}
                                                    hover={HOVER_RED}
                                                    onClick={
                                                        onToggleActive &&
                                                        (() =>
                                                            onToggleActive(row))
                                                    }
                                                    blockedReason={
                                                        row.is_self
                                                            ? "You can't deactivate your own account"
                                                            : adminOnly
                                                    }
                                                    className="size-10"
                                                >
                                                    <Trash2 className="size-4" />
                                                </RowButton>
                                            ) : (
                                                <RowButton
                                                    label={`Reactivate ${label}`}
                                                    hover={HOVER_GREEN}
                                                    onClick={
                                                        onToggleActive &&
                                                        (() =>
                                                            onToggleActive(row))
                                                    }
                                                    blockedReason={adminOnly}
                                                    className="size-10"
                                                >
                                                    <RotateCcw className="size-4" />
                                                </RowButton>
                                            ))}
                                    </div>
                                </td>
                            )}
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}
