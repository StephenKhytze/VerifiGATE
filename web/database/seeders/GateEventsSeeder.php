<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GateEventsSeeder extends Seeder
{
    public function run(): void
    {
        $tz = config('app.timezone', 'Asia/Manila');
        $schoolYearId = DB::table('school_years')->value('id') ?? 1;
        $guardUserId = DB::table('users')->value('id');
        $hasAttendanceColumn = Schema::hasColumn('gate_events', 'attendance_status');

        $studentIds = DB::table('students')->orderBy('id')->pluck('id');
        $facultyId = DB::table('faculties')->where('id', 1)->value('id');
        $employeeId = DB::table('employees')->where('id', 1)->value('id');

        if ($studentIds->isEmpty()) {
            return;
        }

        $s1 = $studentIds->get(0);
        $s2 = $studentIds->get(1) ?? $s1;
        $s3 = $studentIds->get(2) ?? $s1;
        $s4 = $studentIds->get(3) ?? $s1;
        $s5 = $studentIds->get(4) ?? $s1;
        $s6 = $studentIds->get(5) ?? $s1;
        $s7 = $studentIds->get(6) ?? $s1;
        $s8 = $studentIds->get(7) ?? $s1;

        $makeRow = function (
            string $direction,
            string $personType,
            ?int $studentId,
            ?int $facId,
            ?int $empId,
            ?string $visitorName,
            string $status,
            string $localDateTime,
            ?string $attendanceStatus = null,
            ?int $pairedEntryId = null
        ) use ($schoolYearId, $guardUserId, $tz, $hasAttendanceColumn): array {
            $scannedLocal = Carbon::parse($localDateTime, $tz);
            $decidedLocal = $status === 'pending' ? null : $scannedLocal->copy()->addSeconds(18);
            $scannedUtc = $scannedLocal->copy()->utc();
            $decidedUtc = $decidedLocal ? $decidedLocal->copy()->utc() : null;

            $row = [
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

            if ($hasAttendanceColumn) {
                $row['attendance_status'] = $attendanceStatus;
            }

            return $row;
        };

        $entries = [
            // --- Wednesday, Nov 25, 2026 ---
            'w25_s1_in' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-11-25 07:45:10.000', 'present'),
            'w25_s2_in' => $makeRow('in', 'student', $s2, null, null, null, 'approved', '2026-11-25 08:32:05.000', 'late'),
            'w25_s4_in' => $makeRow('in', 'student', $s4, null, null, null, 'approved', '2026-11-25 07:52:40.000', 'present'),
            'w25_fac_in' => $facultyId ? $makeRow('in', 'faculty', null, $facultyId, null, null, 'approved', '2026-11-25 07:38:00.000', 'present') : null,
            'w25_emp_in' => $employeeId ? $makeRow('in', 'employee', null, null, $employeeId, null, 'approved', '2026-11-25 07:42:15.000', 'present') : null,

            // --- Monday, Nov 30, 2026 ---
            'm30_s1_in' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-11-30 07:50:00.000', 'present'),
            'm30_s2_in' => $makeRow('in', 'student', $s2, null, null, null, 'approved', '2026-11-30 08:28:15.000', 'late'),
            'm30_s5_in' => $makeRow('in', 'student', $s5, null, null, null, 'flagged', '2026-11-30 09:10:00.000', 'present'),
            'm30_vis_in' => $makeRow('in', 'visitor', null, null, null, 'SANTOS, ELENA R.', 'approved', '2026-11-30 09:45:00.000', null),

            // --- Tuesday, Dec 1, 2026 ---
            't01_s5_in' => $makeRow('in', 'student', $s5, null, null, null, 'approved', '2026-12-01 09:50:12.000', 'present'),
            't01_s6_in' => $makeRow('in', 'student', $s6, null, null, null, 'approved', '2026-12-01 10:25:30.000', 'late'),
            't01_s7_in' => $makeRow('in', 'student', $s7, null, null, null, 'pending', '2026-12-01 10:02:00.000', 'present'),

            // --- Wednesday, Dec 2, 2026 ---
            'w02_s1_in_1' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-12-02 07:44:00.000', 'present'),
            'w02_s1_in_2' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-12-02 07:46:20.000', 'present'),
            'w02_s2_in' => $makeRow('in', 'student', $s2, null, null, null, 'approved', '2026-12-02 08:22:10.000', 'late'),
            'w02_s8_in' => $makeRow('in', 'student', $s8, null, null, null, 'approved', '2026-12-02 07:55:00.000', 'present'),
            'w02_fac_in' => $facultyId ? $makeRow('in', 'faculty', null, $facultyId, null, null, 'approved', '2026-12-02 07:40:00.000', 'present') : null,
            'w02_emp_in' => $employeeId ? $makeRow('in', 'employee', null, null, $employeeId, null, 'approved', '2026-12-02 07:49:30.000', 'present') : null,

            // --- Friday, Dec 4, 2026 ---
            'f04_s1_in' => $makeRow('in', 'student', $s1, null, null, null, 'approved', '2026-12-04 12:48:00.000', 'present'),
            'f04_s3_in' => $makeRow('in', 'student', $s3, null, null, null, 'approved', '2026-12-04 13:20:00.000', 'late'),
            'f04_vis_in' => $makeRow('in', 'visitor', null, null, null, 'REYES, MARCO T.', 'approved', '2026-12-04 10:15:00.000', null),
        ];

        $insertedEntryIds = [];
        foreach ($entries as $key => $row) {
            if ($row === null) {
                continue;
            }
            $insertedEntryIds[$key] = DB::table('gate_events')->insertGetId($row);
        }

        // Exit events don't set attendance_status (keeps entry attendance status as the day's status)
        $exits = array_filter([
            isset($insertedEntryIds['w25_s1_in'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-11-25 16:05:00.000', null, $insertedEntryIds['w25_s1_in'])
                : null,
            isset($insertedEntryIds['w25_s2_in'])
                ? $makeRow('out', 'student', $s2, null, null, null, 'approved', '2026-11-25 15:50:00.000', null, $insertedEntryIds['w25_s2_in'])
                : null,
            isset($insertedEntryIds['w25_emp_in']) && $employeeId
                ? $makeRow('out', 'employee', null, null, $employeeId, null, 'approved', '2026-11-25 17:02:00.000', null, $insertedEntryIds['w25_emp_in'])
                : null,
            isset($insertedEntryIds['m30_s1_in'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-11-30 16:10:00.000', null, $insertedEntryIds['m30_s1_in'])
                : null,
            isset($insertedEntryIds['m30_vis_in'])
                ? $makeRow('out', 'visitor', null, null, null, 'SANTOS, ELENA R.', 'approved', '2026-11-30 11:20:00.000', null, $insertedEntryIds['m30_vis_in'])
                : null,
            isset($insertedEntryIds['w02_s1_in_1'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-12-02 15:30:00.000', null, $insertedEntryIds['w02_s1_in_1'])
                : null,
            isset($insertedEntryIds['w02_emp_in']) && $employeeId
                ? $makeRow('out', 'employee', null, null, $employeeId, null, 'approved', '2026-12-02 17:01:00.000', null, $insertedEntryIds['w02_emp_in'])
                : null,
            isset($insertedEntryIds['f04_s1_in'])
                ? $makeRow('out', 'student', $s1, null, null, null, 'approved', '2026-12-04 16:00:00.000', null, $insertedEntryIds['f04_s1_in'])
                : null,
            isset($insertedEntryIds['f04_vis_in'])
                ? $makeRow('out', 'visitor', null, null, null, 'REYES, MARCO T.', 'approved', '2026-12-04 11:05:00.000', null, $insertedEntryIds['f04_vis_in'])
                : null,
        ]);

        if (!empty($exits)) {
            DB::table('gate_events')->insert($exits);
        }
    }
}