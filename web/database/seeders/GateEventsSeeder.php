<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GateEventsSeeder extends Seeder
{
    public function run(): void
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $schoolYearId = DB::table('school_years')->value('id') ?? 1;
        $guardUserId = DB::table('users')->value('id');

        // Look up existing students (1..8), faculty (1), and employee (1)
        $studentIds = DB::table('students')->orderBy('id')->pluck('id');
        $facultyId = DB::table('faculties')->where('id', 1)->value('id');
        $employeeId = DB::table('employees')->where('id', 1)->value('id');

        if ($studentIds->isEmpty()) {
            return;
        }

        $s1 = $studentIds->get(0); // H24-0137 DE GUZMAN, JUAN MIGUEL (section 1 -> Mon/Wed 08:00 class)
        $s2 = $studentIds->get(1) ?? $s1; // H24-9001 DEL MUNDO, JUAN (late on Mon)
        $s3 = $studentIds->get(2) ?? $s1; // H24-9002 DE LOS SANTOS, MARIA ALBA (absent on Mon -> no scan)
        $s4 = $studentIds->get(3) ?? $s1; // H24-9003 NUÑEZ, JOSE RAFAEL (present on Wed, no exit yet)
        $s5 = $studentIds->get(4) ?? $s1; // H24-9004 PEÑA, ANA LUISA (section 2 -> Tue 10:00 class)
        $s6 = $studentIds->get(5) ?? $s1; // C24-9001 CRUZ, DANIEL ANDREW (section 3)
        $s7 = $studentIds->get(6) ?? $s1; // C24-9002 DELA CRUZ, SOFIA MAE
        $s8 = $studentIds->get(7) ?? $s1; // C23-0270 GARROVILLO, STEPHEN KHYTZE

        // Helper to build a full gate_events row with consistent timestamps
        $makeRow = function (
            string $direction,
            string $personType,
            ?int $studentId,
            ?int $facId,
            ?int $empId,
            ?string $visitorName,
            string $status,
            string $localDateTime,
            ?int $pairedEntryId = null
        ) use ($schoolYearId, $guardUserId, $tz): array {
            $scannedLocal = Carbon::parse($localDateTime, $tz);
            $decidedLocal = $status === 'pending' ? null : $scannedLocal->copy()->addSeconds(18);
            $scannedUtc = $scannedLocal->copy()->utc();
            $decidedUtc = $decidedLocal ? $decidedLocal->copy()->utc() : null;

            return [
                'school_year_id' => $schoolYearId,
                'direction' => $direction,
                'person_type' => $personType,
                'student_id' => $studentId,
                'faculty_id' => $facId,
                'employee_id' => $empId,
                'guardian_id' => null,
                'visitor_name' => $visitorName,
                'id_type' => $personType === 'visitor' ? 'school_id' : null,
                'status' => $status,
                'decided_by' => $status === 'pending' ? null : ($status === 'approved' ? 'system' : 'guard'),
                'guard_user_id' => $guardUserId,
                'verification_method' => 'ocr_auto',
                'scan_attempts' => 1,
                'ocr_confidence' => $personType === 'visitor' ? null : 98.75,
                'match_score' => $personType === 'visitor' ? null : 100.00,
                'uniform_status' => $status === 'flagged' ? 'non_compliant' : 'compliant',
                'uniform_confidence' => $personType === 'visitor' ? null : 92.40,
                'exemption_id' => null,
                'paired_entry_id' => $pairedEntryId,
                'scanned_at' => $scannedLocal->format('Y-m-d H:i:s.v'),
                'decided_at' => $decidedLocal ? $decidedLocal->format('Y-m-d H:i:s.v') : null,
                'verify_ms' => 4120,
                'created_at' => $scannedUtc->toDateTimeString(),
                'updated_at' => ($decidedUtc ?? $scannedUtc)->toDateTimeString(),
            ];
        };

        // Tag entries with a temporary marker comment/key via insertion order so exits can link unique paired_entry_id
        $entries = [
            // --- Wednesday, Nov 25, 2026 (Mon/Wed 08:00 schedule) ---
            'w25_s1_in' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-11-25 07:45:10.000'),
            'w25_s2_in' => $makeRow('in', 'student', $s2, null, null, null, 'approved', '2026-11-25 08:32:05.000'), // Late (> 08:15)
            'w25_s4_in' => $makeRow('in', 'student', $s4, null, null, null, 'approved', '2026-11-25 07:52:40.000'),
            'w25_fac_in' => $facultyId ? $makeRow('in', 'faculty', null, $facultyId, null, null, 'approved', '2026-11-25 07:38:00.000') : null,
            'w25_emp_in' => $employeeId ? $makeRow('in', 'employee', null, null, $employeeId, null, 'approved', '2026-11-25 07:42:15.000') : null,

            // --- Monday, Nov 30, 2026 (Mon 08:00 schedule) ---
            'm30_s1_in' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-11-30 07:50:00.000'),
            'm30_s2_in' => $makeRow('in', 'student', $s2, null, null, null, 'approved', '2026-11-30 08:28:15.000'), // Late
            'm30_s5_in' => $makeRow('in', 'student', $s5, null, null, null, 'flagged', '2026-11-30 09:10:00.000'),
            'm30_vis_in' => $makeRow('in', 'visitor', null, null, null, 'SANTOS, ELENA R.', 'approved', '2026-11-30 09:45:00.000'),

            // --- Tuesday, Dec 1, 2026 (Tue 10:00 schedule) ---
            't01_s5_in' => $makeRow('in', 'student', $s5, null, null, null, 'approved', '2026-12-01 09:50:12.000'),
            't01_s6_in' => $makeRow('in', 'student', $s6, null, null, null, 'approved', '2026-12-01 10:25:30.000'), // Late
            't01_s7_in' => $makeRow('in', 'student', $s7, null, null, null, 'pending', '2026-12-01 10:02:00.000'),

            // --- Wednesday, Dec 2, 2026 (Mon/Wed 08:00 schedule) ---
            'w02_s1_in_1' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-12-02 07:44:00.000'),
            'w02_s1_in_2' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-12-02 07:46:20.000'), // Same student, same day (tests distinct per day)
            'w02_s2_in' => $makeRow('in', 'student', $s2, null, null, null, 'approved', '2026-12-02 08:22:10.000'), // Late
            'w02_s8_in' => $makeRow('in', 'student', $s8, null, null, null, 'approved', '2026-12-02 07:55:00.000'),
            'w02_fac_in' => $facultyId ? $makeRow('in', 'faculty', null, $facultyId, null, null, 'approved', '2026-12-02 07:40:00.000') : null,
            'w02_emp_in' => $employeeId ? $makeRow('in', 'employee', null, null, $employeeId, null, 'approved', '2026-12-02 07:49:30.000') : null,

            // --- Friday, Dec 4, 2026 (Fri 13:00 schedule) ---
            'f04_s1_in' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-12-04 12:48:00.000'),
            'f04_s3_in' => $makeRow('in', 'student', $s3, null, null, null, 'approved', '2026-12-04 13:20:00.000'), // Late
            'f04_vis_in' => $makeRow('in', 'visitor', null, null, null, 'REYES, MARCO T.', 'approved', '2026-12-04 10:15:00.000'),
        ];

        $insertedEntryIds = [];
        foreach ($entries as $key => $row) {
            if ($row === null) {
                continue;
            }
            $insertedEntryIds[$key] = DB::table('gate_events')->insertGetId($row);
        }

        // Insert paired 'out' events referencing unique entry IDs
        $exits = array_filter([
            isset($insertedEntryIds['w25_s1_in'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-11-25 16:05:00.000', $insertedEntryIds['w25_s1_in'])
                : null,
            isset($insertedEntryIds['w25_s2_in'])
                ? $makeRow('out', 'student', $s2, null, null, null, 'approved', '2026-11-25 15:50:00.000', $insertedEntryIds['w25_s2_in'])
                : null,
            isset($insertedEntryIds['w25_emp_in']) && $employeeId
                ? $makeRow('out', 'employee', null, null, $employeeId, null, 'approved', '2026-11-25 17:02:00.000', $insertedEntryIds['w25_emp_in'])
                : null,
            isset($insertedEntryIds['m30_s1_in'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-11-30 16:10:00.000', $insertedEntryIds['m30_s1_in'])
                : null,
            isset($insertedEntryIds['m30_vis_in'])
                ? $makeRow('out', 'visitor', null, null, null, 'SANTOS, ELENA R.', 'approved', '2026-11-30 11:20:00.000', $insertedEntryIds['m30_vis_in'])
                : null,
            isset($insertedEntryIds['w02_s1_in_1'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-12-02 15:30:00.000', $insertedEntryIds['w02_s1_in_1'])
                : null,
            isset($insertedEntryIds['w02_emp_in']) && $employeeId
                ? $makeRow('out', 'employee', null, null, $employeeId, null, 'approved', '2026-12-02 17:01:00.000', $insertedEntryIds['w02_emp_in'])
                : null,
            isset($insertedEntryIds['f04_s1_in'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-12-04 16:00:00.000', $insertedEntryIds['f04_s1_in'])
                : null,
            isset($insertedEntryIds['f04_vis_in'])
                ? $makeRow('out', 'visitor', null, null, null, 'REYES, MARCO T.', 'approved', '2026-12-04 11:05:00.000', $insertedEntryIds['f04_vis_in'])
                : null,
        ]);

        if (!empty($exits)) {
            DB::table('gate_events')->insert($exits);
        }
    }
}