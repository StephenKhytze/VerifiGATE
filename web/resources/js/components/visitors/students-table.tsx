import { Link } from '@inertiajs/react';
import { GRAY } from '@/components/reports/colors';
import { show } from '@/routes/visitors/students';
import type { StudentRow } from '@/types/visitors';

type Props = { rows: StudentRow[]; canManage: boolean };

export default function StudentsTable({ rows, canManage }: Props) {
    return (
        <table className="w-full text-left text-lg">
            <thead style={{ color: GRAY }}>
                <tr className="border-b border-neutral-300">
                    <th className="pr-4 pb-3 font-normal">Name</th>
                    <th className="pr-4 pb-3 font-normal">Student No.</th>
                    <th className="pr-4 pb-3 font-normal">Section</th>
                    <th className="pr-4 pb-3 font-normal">Authorizations</th>
                    <th className="pb-3 font-normal">
                        <span className="sr-only">Open</span>
                    </th>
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
                            No students to show.
                        </td>
                    </tr>
                )}
                {rows.map((row) => (
                    <tr key={row.id} className="border-b border-neutral-300">
                        <td className="py-4 pr-4">
                            <span
                                className="block max-w-[24rem] truncate"
                                title={row.name}
                            >
                                {row.name}
                            </span>
                        </td>
                        <td className="py-4 pr-4">{row.student_number}</td>
                        <td className="py-4 pr-4">{row.section ?? '—'}</td>
                        <td className="py-4 pr-4">
                            {row.authorizations} of {row.max}
                        </td>
                        <td className="py-4 text-right">
                            <Link
                                href={show.url(row.id)}
                                className="inline-flex h-10 items-center rounded-md border border-black bg-white px-4 text-lg hover:bg-neutral-100"
                            >
                                {canManage ? 'Manage' : 'View'}
                            </Link>
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
