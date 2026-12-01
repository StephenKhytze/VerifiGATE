<?php

namespace App\Enums\Accounts;

enum PermissionSection: string
{
    case Accounts = 'accounts';
    case StudentRecords = 'student_records';
    case GateVerification = 'gate_verification';
    case EventManagement = 'event_management';
    case Visitors = 'visitors';
    case AttendanceClasses = 'attendance_classes';
    case Reports = 'reports';
    case Notifications = 'notifications';

    public function label(): string
    {
        return match ($this) {
            self::Accounts => 'Accounts',
            self::StudentRecords => 'Student Records',
            self::GateVerification => 'Gate Verification',
            self::EventManagement => 'Event Management',
            self::Visitors => 'Visitors',
            self::AttendanceClasses => 'Attendance and Classes',
            self::Reports => 'Reports',
            self::Notifications => 'Notifications',
        };
    }
}
