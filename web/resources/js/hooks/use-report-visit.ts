import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { PeriodKey } from '@/types/reports';

/** Reloads only the report data for a new period, and tracks loading and failure. */
export function useReportVisit(url: string, current: { period: PeriodKey }) {
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const succeeded = useRef(false);

    function visit(next: { period?: PeriodKey }) {
        router.get(
            url,
            { period: next.period ?? current.period },
            {
                only: ['dashboard'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
                onStart: () => {
                    succeeded.current = false;
                    setFailed(false);
                    setLoading(true);
                },
                onSuccess: () => {
                    succeeded.current = true;
                },
                onFinish: () => {
                    setLoading(false);
                    if (!succeeded.current) {
                        setFailed(true);
                    }
                },
            },
        );
    }

    return { loading, failed, visit };
}
