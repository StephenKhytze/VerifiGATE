import { useEffect, useId, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { GRAY } from '@/components/reports/colors';
import { guardians } from '@/routes/visitors/students';
import type { GuardianOption } from '@/types/visitors';

type Props = {
    studentId: number;
    value: GuardianOption | null;
    error?: string;
    onChange: (guardian: GuardianOption | null) => void;
};

async function fetchGuardians(
    studentId: number,
    search: string,
    signal: AbortSignal,
): Promise<GuardianOption[]> {
    const query: Record<string, string> = {};

    if (search !== '') {
        query.search = search;
    }

    const response = await fetch(guardians.url(studentId, { query }), {
        headers: { Accept: 'application/json' },
        signal,
    });

    if (!response.ok) {
        throw new Error(String(response.status));
    }

    return ((await response.json()) as { data: GuardianOption[] }).data;
}

export default function GuardianPicker({
    studentId,
    value,
    error,
    onChange,
}: Props) {
    const labelId = useId();
    const [search, setSearch] = useState('');
    const [term, setTerm] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [results, setResults] = useState<GuardianOption[]>([]);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>(
        'loading',
    );
    const timer = useRef<number | undefined>(undefined);
    const selected = value !== null;

    useEffect(() => {
        if (selected) {
            return;
        }

        const controller = new AbortController();

        fetchGuardians(studentId, term, controller.signal)
            .then((found) => {
                setResults(found);
                setStatus('ready');
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setStatus('failed');
                }
            });

        return () => controller.abort();
    }, [selected, studentId, term, attempt]);

    useEffect(() => () => window.clearTimeout(timer.current), []);

    function typing(text: string) {
        setSearch(text);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            const next = text.trim();

            if (next !== term) {
                setStatus('loading');
                setTerm(next);
            }
        }, 250);
    }

    function clear() {
        setStatus('loading');
        onChange(null);
    }

    function retry() {
        setStatus('loading');
        setAttempt((count) => count + 1);
    }

    return (
        <div className="grid gap-1.5">
            <div
                className={`rounded-xl border bg-white px-4 py-2 shadow-sm focus-within:border-[#15325A]/60 focus-within:ring-2 focus-within:ring-[#15325A]/20 ${error ? 'border-red-500' : 'border-neutral-200'}`}
            >
                <span
                    id={labelId}
                    className="block text-base leading-tight text-neutral-500"
                >
                    Guardian
                </span>

                {value ? (
                    <div className="flex items-center justify-between gap-3">
                        <span className="truncate text-lg">{value.name}</span>
                        <button
                            type="button"
                            onClick={clear}
                            className="shrink-0 text-lg text-neutral-500 hover:text-black hover:underline"
                        >
                            Change
                        </button>
                    </div>
                ) : (
                    <input
                        type="search"
                        aria-labelledby={labelId}
                        placeholder="Search guardians by name"
                        value={search}
                        maxLength={100}
                        autoComplete="off"
                        onChange={(event) => typing(event.target.value)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                            }
                        }}
                        className="block w-full bg-transparent text-lg leading-tight text-black outline-none"
                    />
                )}
            </div>

            {!value && (
                <ul className="max-h-52 overflow-y-auto rounded-xl border border-neutral-300 bg-white">
                    {status === 'loading' && (
                        <li
                            className="px-4 py-3 text-lg"
                            style={{ color: GRAY }}
                        >
                            Searching…
                        </li>
                    )}
                    {status === 'failed' && (
                        <li className="px-4 py-3 text-lg" role="alert">
                            Couldn&apos;t load guardians.{' '}
                            <button
                                type="button"
                                onClick={retry}
                                className="underline"
                            >
                                Try again
                            </button>
                        </li>
                    )}
                    {status === 'ready' && results.length === 0 && (
                        <li
                            className="px-4 py-3 text-lg"
                            style={{ color: GRAY }}
                        >
                            No active guardians to add.
                        </li>
                    )}
                    {status === 'ready' &&
                        results.map((guardian) => (
                            <li key={guardian.id}>
                                <button
                                    type="button"
                                    onClick={() => onChange(guardian)}
                                    className="flex w-full items-center px-4 py-2 text-left text-lg hover:bg-neutral-100 focus-visible:bg-neutral-100 focus-visible:outline-none"
                                >
                                    <span className="truncate">
                                        {guardian.name}
                                    </span>
                                </button>
                            </li>
                        ))}
                </ul>
            )}

            <InputError message={error} className="dark:text-red-600" />
        </div>
    );
}
