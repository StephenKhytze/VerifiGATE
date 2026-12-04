<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SchedulesAndClassesSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        // Adjust these IDs if your school_years or sections tables use different IDs
        $schoolYearId = DB::table('school_years')->value('id') ?? 1;
        $sectionIds = DB::table('sections')->orderBy('id')->pluck('id');

        $sectionA = $sectionIds->get(0) ?? 1;
        $sectionB = $sectionIds->get(1) ?? $sectionA;

        // Ensure faculty & employee IDs 1 exist if running seeder standalone
        $facultyId = DB::table('faculties')->where('id', 1)->value('id');
        $employeeId = DB::table('employees')->where('id', 1)->value('id');

        // 1. Seed 3 academic classes
        $classes = [
            [
                'school_year_id' => $schoolYearId,
                'section_id' => $sectionA,
                'faculty_id' => $facultyId,
                'subject_code' => 'CS-101',
                'subject_name' => 'Introduction to Computing',
                'room' => 'Room 201',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'school_year_id' => $schoolYearId,
                'section_id' => $sectionA,
                'faculty_id' => $facultyId,
                'subject_code' => 'MATH-101',
                'subject_name' => 'College Algebra',
                'room' => 'Room 202',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'school_year_id' => $schoolYearId,
                'section_id' => $sectionB,
                'faculty_id' => $facultyId,
                'subject_code' => 'ENG-101',
                'subject_name' => 'Purposive Communication',
                'room' => 'Room 305',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($classes as $classData) {
            DB::table('classes')->updateOrInsert(
                [
                    'school_year_id' => $classData['school_year_id'],
                    'subject_code' => $classData['subject_code'],
                    'section_id' => $classData['section_id'],
                ],
                $classData,
            );
        }

        $classIdsByCode = DB::table('classes')
            ->where('school_year_id', $schoolYearId)
            ->pluck('id', 'subject_code');

        // 2. Seed academic schedules (day_of_week: 1 = Mon ... 7 = Sun)
        $acadSchedules = [
            [
                'class_id' => $classIdsByCode['CS-101'],
                'day_of_week' => 1, // Monday
                'start_time' => '08:00:00',
                'end_time' => '09:30:00',
                'grace_minutes' => 15,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'class_id' => $classIdsByCode['CS-101'],
                'day_of_week' => 3, // Wednesday
                'start_time' => '08:00:00',
                'end_time' => '09:30:00',
                'grace_minutes' => 15,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'class_id' => $classIdsByCode['MATH-101'],
                'day_of_week' => 2, // Tuesday
                'start_time' => '10:00:00',
                'end_time' => '11:30:00',
                'grace_minutes' => 15,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'class_id' => $classIdsByCode['ENG-101'],
                'day_of_week' => 5, // Friday
                'start_time' => '13:00:00',
                'end_time' => '14:30:00',
                'grace_minutes' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ];

        foreach ($acadSchedules as $sched) {
            DB::table('schedules_acad')->updateOrInsert(
                [
                    'class_id' => $sched['class_id'],
                    'day_of_week' => $sched['day_of_week'],
                ],
                $sched,
            );
        }

        // 3. Seed employee schedules (3 days for employee #1)
        if ($employeeId) {
            $empSchedules = [
                [
                    'employee_id' => $employeeId,
                    'day_of_week' => 1, // Monday
                    'start_time' => '08:00:00',
                    'end_time' => '17:00:00',
                    'grace_minutes' => 15,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'employee_id' => $employeeId,
                    'day_of_week' => 3, // Wednesday
                    'start_time' => '08:00:00',
                    'end_time' => '17:00:00',
                    'grace_minutes' => 15,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'employee_id' => $employeeId,
                    'day_of_week' => 5, // Friday
                    'start_time' => '08:00:00',
                    'end_time' => '17:00:00',
                    'grace_minutes' => 15,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ];

            foreach ($empSchedules as $empSched) {
                DB::table('schedules_emp')->updateOrInsert(
                    [
                        'employee_id' => $empSched['employee_id'],
                        'day_of_week' => $empSched['day_of_week'],
                    ],
                    $empSched,
                );
            }
        }
    }
}