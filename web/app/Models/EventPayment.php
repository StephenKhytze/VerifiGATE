<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-student payment record for a ticketed event. Defaults is_paid to false
 * so unrecorded students never gain automatic ticketed entry.
 */
class EventPayment extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'is_paid' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'marked_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function marker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'marked_by');
    }
}
