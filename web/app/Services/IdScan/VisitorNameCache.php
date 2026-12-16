<?php

namespace App\Services\IdScan;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Short-lived name of an unregistered visitor, shown to the guard only. It is never saved in the database. */
final class VisitorNameCache
{
    public static function put(int $eventId, string $name): void
    {
        try {
            self::store()->put(
                self::key($eventId),
                $name,
                now()->addMinutes((int) config('verifigate.visitors.name_ttl_minutes')),
            );
        } catch (Throwable $e) {
            report($e);   // a convenience for the guard: a cache problem must not stop the scan
        }
    }

    public static function get(int $eventId): ?string
    {
        try {
            return self::store()->get(self::key($eventId));
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function store(): Repository
    {
        return Cache::store(config('verifigate.visitors.name_cache_store'));
    }

    private static function key(int $eventId): string
    {
        return "gate.visitor_name.{$eventId}";
    }
}
