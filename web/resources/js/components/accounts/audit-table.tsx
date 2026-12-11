import { GRAY } from '@/components/reports/colors';
import type { AuditRow } from '@/types/audit';

type Props = { rows: AuditRow[] };

export default function AuditTable({ rows }: Props) {
    return (
        <table className="w-full text-left text-lg">
            <thead style={{ color: GRAY }}>
                <tr className="border-b border-neutral-300">
                    <th className="pr-4 pb-3 font-normal whitespace-nowrap">
                        Date &amp; Time
                    </th>
                    <th className="pr-4 pb-3 font-normal">By</th>
                    <th className="pr-4 pb-3 font-normal">Action</th>
                    <th className="pr-4 pb-3 font-normal">Account</th>
                    <th className="pb-3 font-normal">Details</th>
                </tr>
            </thead>
            <tbody>
                {rows.length === 0 && (
                    <tr>
                        <td
                            colSpan={5}
                            className="py-6 text-center"
                            style={{ color: GRAY }}
                        >
                            No audit entries to show.
                        </td>
                    </tr>
                )}
                {rows.map((row) => (
                    <tr
                        key={row.id}
                        className="border-b border-neutral-300 align-top"
                    >
                        <td className="py-4 pr-4 whitespace-nowrap">
                            {row.when}
                        </td>
                        <td className="py-4 pr-4">{row.actor ?? '—'}</td>
                        <td className="py-4 pr-4">{row.action_label}</td>
                        <td className="py-4 pr-4">{row.subject ?? '—'}</td>
                        <td className="py-4">
                            {row.details.length === 0 ? (
                                <span style={{ color: GRAY }}>—</span>
                            ) : (
                                <ul className="space-y-0.5">
                                    {row.details.map((line, index) => (
                                        <li key={`${row.id}-${index}`}>
                                            {line}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
