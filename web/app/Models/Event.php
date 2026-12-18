<?php

namespace App\Models;

use App\Enums\Events\EventType;
use App\Support\SchoolClock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Date;

/**
 * Scheduled school or department event (major ticketed or department activity).
 * Window evaluation uses Asia/Manila via SchoolClock; see scopeActive() and db_utils.py.
 */
class Event extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'event_type' => EventType::class,
            'event_date' => 'date',
            'requires_ticket' => 'boolean',
            'requires_uniform_check' => 'boolean',
            'capacity' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    protected function startTime(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => self::normalizeTime($value),
        );
    }

    protected function endTime(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => self::normalizeTime($value),
        );
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function exemptionTypes(): BelongsToMany
    {
        return $this->belongsToMany(ExemptionType::class, 'event_exemption_types');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EventPayment::class);
    }

    public function gateEvents(): HasMany
    {
        return $this->hasMany(GateEvent::class);
    }

    /**
     * Events active right now in school time (Asia/Manila).
     * Null start_time / end_time means open from start of day / until end of day.
     *
     * SYNC: python/services/unif-scanning/db_utils.py (get_active_event_exemptions)
     * must apply the exact same Asia/Manila date + start_time/end_time rule.
     */
    public function scopeActive(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $now = $at ? SchoolClock::local($at) : SchoolClock::now();
        $date = $now->toDateString();
        $time = $now->format('H:i:s');

        return $query
            ->whereNull('cancelled_at')
            ->whereDate('event_date', $date)
            ->where(fn (Builder $q) => $q->whereNull('start_time')->orWhere('start_time', '<=', $time))
            ->where(fn (Builder $q) => $q->whereNull('end_time')->orWhere('end_time', '>=', $time));
    }

    /**
     * Deterministic precedence when multiple events overlap at the same time:
     * 1. Ticketed events first (so ticket gating is never bypassed by an unticketed event)
     * 2. Major events before department events
     * 3. Bounded-time events before all-day events
     * 4. Most recently created record as tie-breaker
     */
    public function scopePrioritizedForGate(Builder $query): Builder
    {
        return $query
            ->orderByDesc('requires_ticket')
            ->orderByRaw('CASE WHEN event_type = ? THEN 0 ELSE 1 END', [EventType::Major->value])
            ->orderByRaw('CASE WHEN start_time IS NOT NULL OR end_time IS NOT NULL THEN 0 ELSE 1 END')
            ->orderByDesc('id');
    }

    /** Events on today's date (that have not ended yet) or any future date in Asia/Manila. */
    public function scopeUpcoming(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $now = $at ? SchoolClock::local($at) : SchoolClock::now();
        $date = $now->toDateString();
        $time = $now->format('H:i:s');

        return $query
            ->whereNull('cancelled_at')
            ->where(function (Builder $q) use ($date, $time) {
                $q->whereDate('event_date', '>', $date)
                    ->orWhere(function (Builder $today) use ($date, $time) {
                        $today->whereDate('event_date', $date)
                            ->where(fn (Builder $t) => $t->whereNull('end_time')->orWhere('end_time', '>=', $time));
                    });
            })
            ->orderBy('event_date')
            ->orderBy('start_time')
            ->orderBy('id');
    }

    /** Events whose date or end_time has already passed in Asia/Manila, or that were cancelled/archived. */
    public function scopePast(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $now = $at ? SchoolClock::local($at) : SchoolClock::now();
        $date = $now->toDateString();
        $time = $now->format('H:i:s');

        return $query
            ->where(function (Builder $q) use ($date, $time) {
                $q->whereNotNull('cancelled_at')
                    ->orWhereDate('event_date', '<', $date)
                    ->orWhere(function (Builder $today) use ($date, $time) {
                        $today->whereDate('event_date', $date)
                            ->whereNotNull('end_time')
                            ->where('end_time', '<', $time);
                    });
            })
            ->orderByDesc('event_date')
            ->orderByDesc('end_time')
            ->orderByDesc('id');
    }

    /** Non-cancelled events whose window overlaps with the given Manila date and optional time bounds. */
    public function scopeOverlapping(
        Builder $query,
        string $eventDate,
        ?string $startTime = null,
        ?string $endTime = null,
        ?int $ignoreEventId = null,
    ): Builder {
        $start = self::normalizeTime($startTime);
        $end = self::normalizeTime($endTime);

        return $query
            ->whereNull('cancelled_at')
            ->whereDate('event_date', $eventDate)
            ->when($ignoreEventId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreEventId))
            ->when($end !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('start_time')->orWhere('start_time', '<=', $end)))
            ->when($start !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('end_time')->orWhere('end_time', '>=', $start)));
    }

    /** Single authoritative active event for the gate at the given instant (or now). */
    public static function currentActive(?CarbonInterface $at = null): ?self
    {
        return self::query()
            ->with('exemptionTypes')
            ->active($at)
            ->prioritizedForGate()
            ->first();
    }

    public function isCurrentlyActive(?CarbonInterface $at = null): bool
    {
        if ($this->cancelled_at !== null) {
            return false;
        }

        $now = $at ? SchoolClock::local($at) : SchoolClock::now();
        $date = $now->toDateString();
        $time = $now->format('H:i:s');

        if ($this->event_date?->toDateString() !== $date) {
            return false;
        }
        if ($this->start_time !== null && $this->start_time > $time) {
            return false;
        }
        if ($this->end_time !== null && $this->end_time < $time) {
            return false;
        }

        return true;
    }

    /** Only an explicit paid row grants ticketed entry; missing rows are treated as unpaid. */
    public function isPaidFor(Student|int $student): bool
    {
        if (! $this->requires_ticket) {
            return true;
        }

        $studentId = $student instanceof Student ? $student->id : $student;

        return $this->payments()
            ->where('student_id', $studentId)
            ->where('is_paid', true)
            ->exists();
    }

    public static function normalizeTime(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^\d{2}:\d{2}$/', $trimmed) === 1) {
            return "{$trimmed}:00";
        }

        return Date::parse($trimmed)->format('H:i:s');
    }
}
