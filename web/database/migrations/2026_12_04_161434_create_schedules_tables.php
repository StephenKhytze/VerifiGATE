<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
// 1. Academic classes (links a section & faculty member to a subject in a school year)
        Schema::create('classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_year_id')->constrained('school_years')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->foreignId('faculty_id')->nullable()->constrained('faculties')->nullOnDelete();
            $table->string('subject_code', 30);
            $table->string('subject_name', 150);
            $table->string('room', 50)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['school_year_id', 'section_id']);
            $table->index(['school_year_id', 'faculty_id']);
        });

        // 2. Weekly meeting times for each academic class (drives student & faculty attendance)
        Schema::create('schedules_acad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 = Monday ... 7 = Sunday
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->timestamps();

            $table->index(['class_id', 'day_of_week']);
            $table->index(['day_of_week', 'start_time']);
        });

        // 3. Weekly work shifts for non-teaching employees (links to employees.id)
        Schema::create('schedules_emp', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 1 = Monday ... 7 = Sunday
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('grace_minutes')->default(15);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['employee_id', 'day_of_week']);
            $table->index(['day_of_week', 'start_time']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedules_emp');
        Schema::dropIfExists('schedules_acad');
        Schema::dropIfExists('classes');
    }
};
