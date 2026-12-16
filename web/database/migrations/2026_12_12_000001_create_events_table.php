<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained();
            $table->string('name');
            $table->string('event_type', 20);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->date('event_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('requires_ticket')->default(false);
            $table->boolean('requires_uniform_check')->default(true);
            $table->unsignedInteger('capacity')->nullable();
            $table->string('letter_path')->nullable();
            $table->string('letter_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('event_date');
        });

        Schema::create('event_exemption_types', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exemption_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['event_id', 'exemption_type_id']);
        });

        Schema::create('event_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // Default false so missing or newly created rows never grant ticketed event entry.
            $table->boolean('is_paid')->default(false);
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marked_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_payments');
        Schema::dropIfExists('event_exemption_types');
        Schema::dropIfExists('events');
    }
};
