<?php

namespace App\Services\IdScan;

/** Pure event context snapshot passed into ScanRouter (no database calls). */
final class EventContext
{
    /** @param list<string> $allowedExemptionNames */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $requiresTicket,
        public readonly bool $requiresUniformCheck,
        public readonly bool $isPaid = true,
        public readonly array $allowedExemptionNames = [],
    ) {
    }
}
