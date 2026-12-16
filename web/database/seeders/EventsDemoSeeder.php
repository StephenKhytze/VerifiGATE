<?php

namespace Database\Seeders;

use App\Enums\Events\EventType;
use App\Enums\Gate\DecidedBy;
use App\Enums\Gate\Direction;
use App\Enums\Gate\GateStatus;
use App\Enums\Gate\PersonType;
use App\Enums\Gate\UniformStatus;
use App\Enums\Gate\VerificationMethod;
use App\Models\Department;
use App\Models\Event;
use App\Models\EventPayment;
use App\Models\ExemptionType;
use App\Models\GateEvent;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Support\SchoolClock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Fictitious demo events, ticket payment statuses, and archived event entries/exits.
 * Safe to run standalone or after GateDemoSeeder/AccountsDemoSeeder.
 */
class EventsDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->environment('production'), 403, 'Demo data is for dev only');

        DB::transaction(function () {
            $today = SchoolClock::now();

            $schoolYear = SchoolYear::where('is_current', true)->first()
                ?? SchoolYear::create([
                    'label' => '2026-2027 (DEMO)',
                    'starts_on' => '2026-06-01',
                    'ends_on' => '2027-03-31',
                    'is_current' => true,
                ]);

            $itDept = Department::firstOrCreate(['name' => 'DEMO Information Technology']);
            $nursingDept = Department::firstOrCreate(['name' => 'DEMO Nursing & Allied Health']);
            $businessDept = Department::firstOrCreate(['name' => 'DEMO Business Administration']);

            $bsit = Program::firstOrCreate(['code' => 'BSIT'], ['department_id' => $itDept->id, 'name' => 'BS Information Technology']);
            $bsn = Program::firstOrCreate(['code' => 'BSN'], ['department_id' => $nursingDept->id, 'name' => 'BS Nursing']);
            $bsba = Program::firstOrCreate(['code' => 'BSBA'], ['department_id' => $businessDept->id, 'name' => 'BS Business Administration']);

            $itSection = Section::firstOrCreate([
                'school_year_id' => $schoolYear->id,
                'level' => 'college',
                'program_id' => $bsit->id,
                'year_or_grade' => 1,
                'name' => '1A',
            ]);
            $bsnSection = Section::firstOrCreate([
                'school_year_id' => $schoolYear->id,
                'level' => 'college',
                'program_id' => $bsn->id,
                'year_or_grade' => 2,
                'name' => '2A',
            ]);
            $bsbaSection = Section::firstOrCreate([
                'school_year_id' => $schoolYear->id,
                'level' => 'college',
                'program_id' => $bsba->id,
                'year_or_grade' => 1,
                'name' => '1B',
            ]);

            $demoStudents = [
                ['C24-9101', 'SANTOS', 'MIGUEL', 'D', 'male', $bsnSection],
                ['C24-9102', 'REYES', 'CLAIRE', 'M', 'female', $bsnSection],
                ['C24-9103', 'MENDOZA', 'LUCAS', 'A', 'male', $bsbaSection],
                ['C24-9104', 'GARCIA', 'ELENA', 'R', 'female', $bsbaSection],
                ['C24-9105', 'TORRES', 'PAOLO', 'C', 'male', $itSection],
            ];
            foreach ($demoStudents as [$number, $last, $first, $mid, $sex, $sec]) {
                Student::firstOrCreate(
                    ['student_number' => $number],
                    [
                        'last_name' => $last,
                        'first_name' => $first,
                        'middle_name' => $mid,
                        'sex' => $sex,
                        'section_id' => $sec->id,
                        'enrollment_status' => 'active',
                    ],
                );
            }

            $civilian = ExemptionType::firstOrCreate(['name' => 'Civilian']);
            $peUniform = ExemptionType::firstOrCreate(['name' => 'P.E. Uniform']);
            $deptShirt = ExemptionType::firstOrCreate(['name' => 'Department Shirt']);

            $adminId = User::where('account_type', 'admin')->value('id');
            $students = Student::orderBy('id')->take(8)->get();

            $seededTitles = [
                'Battle of the Bands 2026',
                'BSN Pinning & Capping Ceremony',
                'Foundation Day Concert',
                'ITE Tech Summit 2026',
            ];
            $oldEventIds = Event::whereIn('name', $seededTitles)->pluck('id');
            if ($oldEventIds->isNotEmpty()) {
                GateEvent::whereIn('event_id', $oldEventIds)->whereNotNull('paired_entry_id')->delete();
                GateEvent::whereIn('event_id', $oldEventIds)->delete();
                EventPayment::whereIn('event_id', $oldEventIds)->delete();
                DB::table('event_exemption_types')->whereIn('event_id', $oldEventIds)->delete();
                Event::whereIn('id', $oldEventIds)->delete();
            }

            // Past major ticketed event (10 Manila days ago) with multi-department attendees & exits
            $bandsDate = $today->copy()->subDays(10);
            $bands = Event::create([
                'school_year_id' => $schoolYear->id,
                'name' => 'Battle of the Bands 2026',
                'event_type' => EventType::Major,
                'event_date' => $bandsDate->toDateString(),
                'start_time' => '13:00:00',
                'end_time' => '20:00:00',
                'requires_ticket' => true,
                'requires_uniform_check' => false,
                'capacity' => 500,
                'created_by' => $adminId,
            ]);
            $bands->exemptionTypes()->sync([$civilian->id]);

            foreach ($students as $index => $student) {
                $isPaid = $index < 6;
                EventPayment::create([
                    'event_id' => $bands->id,
                    'student_id' => $student->id,
                    'is_paid' => $isPaid,
                    'marked_by' => $adminId,
                    'marked_at' => $bandsDate->copy()->subDay()->setTime(10, 0),
                ]);

                if ($isPaid) {
                    $entryTime = SchoolClock::forQuery($bandsDate->copy()->setTime(13, 15 + $index * 4));
                    $entry = GateEvent::create([
                        'school_year_id' => $schoolYear->id,
                        'direction' => Direction::In,
                        'person_type' => PersonType::Student,
                        'student_id' => $student->id,
                        'id_type' => 'lc_card',
                        'status' => GateStatus::Approved,
                        'decided_by' => DecidedBy::System,
                        'verification_method' => VerificationMethod::OcrAuto,
                        'attendance_status' => null,
                        'event_id' => $bands->id,
                        'scan_attempts' => 1,
                        'ocr_confidence' => 97.5,
                        'match_score' => 98.0,
                        'scanned_at' => $entryTime,
                        'decided_at' => $entryTime,
                    ]);

                    // Seed exit scans for first 4 attendees; leave others without exit to reflect roadmap
                    if ($index < 4) {
                        $exitTime = SchoolClock::forQuery($bandsDate->copy()->setTime(17, 10 + $index * 5));
                        GateEvent::create([
                            'school_year_id' => $schoolYear->id,
                            'direction' => Direction::Out,
                            'person_type' => PersonType::Student,
                            'student_id' => $student->id,
                            'id_type' => 'lc_card',
                            'status' => GateStatus::Approved,
                            'decided_by' => DecidedBy::System,
                            'verification_method' => VerificationMethod::OcrAuto,
                            'attendance_status' => null,
                            'event_id' => $bands->id,
                            'paired_entry_id' => $entry->id,
                            'scanned_at' => $exitTime,
                            'decided_at' => $exitTime,
                        ]);
                    }
                }
            }

            // Visitor entry during Battle of the Bands
            $visitorTime = SchoolClock::forQuery($bandsDate->copy()->setTime(14, 5));
            GateEvent::create([
                'school_year_id' => $schoolYear->id,
                'direction' => Direction::In,
                'person_type' => PersonType::Visitor,
                'visitor_name' => 'MARCO VILLANUEVA',
                'id_type' => 'National ID',
                'status' => GateStatus::Approved,
                'decided_by' => DecidedBy::Guard,
                'verification_method' => VerificationMethod::OcrAuto,
                'attendance_status' => null,
                'event_id' => $bands->id,
                'scan_attempts' => 1,
                'scanned_at' => $visitorTime,
                'decided_at' => $visitorTime,
            ]);

            // Past department event (4 Manila days ago) with uniform check enabled
            $pinningDate = $today->copy()->subDays(4);
            $pinning = Event::create([
                'school_year_id' => $schoolYear->id,
                'name' => 'BSN Pinning & Capping Ceremony',
                'event_type' => EventType::Department,
                'department_id' => $nursingDept->id,
                'event_date' => $pinningDate->toDateString(),
                'start_time' => '08:00:00',
                'end_time' => '12:00:00',
                'requires_ticket' => false,
                'requires_uniform_check' => true,
                'capacity' => 250,
                'created_by' => $adminId,
            ]);
            $pinning->exemptionTypes()->sync([$deptShirt->id]);

            foreach ($students->take(3) as $index => $student) {
                $entryTime = SchoolClock::forQuery($pinningDate->copy()->setTime(8, 5 + $index * 6));
                $entry = GateEvent::create([
                    'school_year_id' => $schoolYear->id,
                    'direction' => Direction::In,
                    'person_type' => PersonType::Student,
                    'student_id' => $student->id,
                    'id_type' => 'lc_card',
                    'status' => GateStatus::Approved,
                    'decided_by' => DecidedBy::System,
                    'verification_method' => VerificationMethod::OcrAuto,
                    'uniform_status' => UniformStatus::Compliant,
                    'uniform_confidence' => 94.0,
                    'attendance_status' => null,
                    'event_id' => $pinning->id,
                    'scan_attempts' => 1,
                    'ocr_confidence' => 96.0,
                    'match_score' => 97.0,
                    'scanned_at' => $entryTime,
                    'decided_at' => $entryTime,
                ]);

                if ($index === 0) {
                    $exitTime = SchoolClock::forQuery($pinningDate->copy()->setTime(11, 50));
                    GateEvent::create([
                        'school_year_id' => $schoolYear->id,
                        'direction' => Direction::Out,
                        'person_type' => PersonType::Student,
                        'student_id' => $student->id,
                        'id_type' => 'lc_card',
                        'status' => GateStatus::Approved,
                        'decided_by' => DecidedBy::System,
                        'verification_method' => VerificationMethod::OcrAuto,
                        'attendance_status' => null,
                        'event_id' => $pinning->id,
                        'paired_entry_id' => $entry->id,
                        'scanned_at' => $exitTime,
                        'decided_at' => $exitTime,
                    ]);
                }
            }

            // Upcoming major event (+5 days)
            $concert = Event::create([
                'school_year_id' => $schoolYear->id,
                'name' => 'Foundation Day Concert',
                'event_type' => EventType::Major,
                'event_date' => $today->copy()->addDays(5)->toDateString(),
                'start_time' => '16:00:00',
                'end_time' => '21:00:00',
                'requires_ticket' => true,
                'requires_uniform_check' => false,
                'capacity' => 800,
                'created_by' => $adminId,
            ]);
            $concert->exemptionTypes()->sync([$civilian->id, $deptShirt->id]);

            foreach ($students->take(3) as $student) {
                EventPayment::create([
                    'event_id' => $concert->id,
                    'student_id' => $student->id,
                    'is_paid' => true,
                    'marked_by' => $adminId,
                    'marked_at' => now(),
                ]);
            }

            // Upcoming department event (+12 days)
            $summit = Event::create([
                'school_year_id' => $schoolYear->id,
                'name' => 'ITE Tech Summit 2026',
                'event_type' => EventType::Department,
                'department_id' => $itDept->id,
                'event_date' => $today->copy()->addDays(12)->toDateString(),
                'start_time' => '09:00:00',
                'end_time' => '16:00:00',
                'requires_ticket' => false,
                'requires_uniform_check' => true,
                'capacity' => 300,
                'created_by' => $adminId,
            ]);
            $summit->exemptionTypes()->sync([$deptShirt->id, $peUniform->id]);
        });
    }
}
