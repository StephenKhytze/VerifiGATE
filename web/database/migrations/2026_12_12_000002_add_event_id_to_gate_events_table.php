<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gate_events', function (Blueprint $table) {
            $table->foreignId('event_id')
                ->nullable()
                ->after('exemption_id')
                ->constrained('events')
                ->nullOnDelete();
            $table->index(['event_id', 'scanned_at']);
        });
    }

    public function down(): void
    {
        Schema::table('gate_events', function (Blueprint $table) {
            $table->dropIndex(['event_id', 'scanned_at']);
            $table->dropConstrainedForeignId('event_id');
        });
    }
};
