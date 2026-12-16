<?php

namespace App\Enums\Accounts;

enum Permission: string
{
    case ViewAccounts = 'accounts.view';
    case CreateAccounts = 'accounts.create';
    case EditAccounts = 'accounts.edit';
    case DeactivateAccounts = 'accounts.deactivate';
    case ManagePermissions = 'accounts.manage_permissions';
    case ViewAuditLog = 'accounts.audit_log';

    case ViewStudentRecords = 'student_records.view';
    case ManageStudents = 'student_records.manage';
    case ExportRecords = 'student_records.export';

    case UseGuardScreen = 'gate.guard_screen';
    case ManualEntry = 'gate.manual_entry';
    case ViewSchoolLogs = 'gate.view_logs';
    case ControlTurnstile = 'gate.turnstile';

    case ViewVisitors = 'visitors.view';
    case ManageVisitors = 'visitors.manage';
    case AuthorizePickups = 'visitors.authorize_pickup';

    case ViewEvents = 'events.view';
    case ManageEvents = 'events.manage';
    case EventEntry = 'events.entry';
    case MarkEventPayment = 'events.mark_payment';

    case MarkAttendance = 'attendance.mark';
    case ViewClasses = 'classes.view';
    case ManageClasses = 'classes.manage';

    case ViewFacultyDashboard = 'reports.faculty_dashboard';
    case ViewAdminDashboard = 'reports.admin_dashboard';
    case ExportReports = 'reports.export';

    case ViewSmsNotifications = 'notifications.view';

    public function section(): PermissionSection
    {
        return match ($this) {
            self::ViewAccounts, self::CreateAccounts, self::EditAccounts,
            self::DeactivateAccounts, self::ManagePermissions, self::ViewAuditLog => PermissionSection::Accounts,

            self::ViewStudentRecords, self::ManageStudents, self::ExportRecords => PermissionSection::StudentRecords,

            self::UseGuardScreen, self::ManualEntry, self::ViewSchoolLogs,
            self::ControlTurnstile => PermissionSection::GateVerification,

            self::ViewVisitors, self::ManageVisitors, self::AuthorizePickups => PermissionSection::Visitors,

            self::ViewEvents, self::ManageEvents, self::EventEntry,
            self::MarkEventPayment => PermissionSection::EventManagement,

            self::MarkAttendance, self::ViewClasses, self::ManageClasses => PermissionSection::AttendanceClasses,

            self::ViewFacultyDashboard, self::ViewAdminDashboard, self::ExportReports => PermissionSection::Reports,

            self::ViewSmsNotifications => PermissionSection::Notifications,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ViewAccounts => 'View Accounts',
            self::CreateAccounts => 'Create Accounts',
            self::EditAccounts => 'Edit Accounts',
            self::DeactivateAccounts => 'Deactivate Accounts',
            self::ManagePermissions => 'Manage Permissions',
            self::ViewAuditLog => 'View Audit Log',
            self::ViewStudentRecords => 'View Student Records',
            self::ManageStudents => 'Manage Students',
            self::ExportRecords => 'Export Records',
            self::UseGuardScreen => 'Use Guard Screen',
            self::ManualEntry => 'Manual Entry and Override',
            self::ViewSchoolLogs => 'View School Logs',
            self::ControlTurnstile => 'Control Turnstile',
            self::ViewVisitors => 'View Visitors',
            self::ManageVisitors => 'Manage Visitors',
            self::AuthorizePickups => 'Authorize Pickups',
            self::ViewEvents => 'View Events',
            self::ManageEvents => 'Manage Events',
            self::EventEntry => 'Event Entry',
            self::MarkEventPayment => 'Mark Event Payments',
            self::MarkAttendance => 'Mark Attendance',
            self::ViewClasses => 'View Classes',
            self::ManageClasses => 'Manage Classes',
            self::ViewFacultyDashboard => 'View Faculty Dashboard',
            self::ViewAdminDashboard => 'View Admin Dashboard',
            self::ExportReports => 'Export Reports',
            self::ViewSmsNotifications => 'View SMS Notifications',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ViewAccounts => 'Allows the user to view a list of all accounts on the system.',
            self::CreateAccounts => 'Allows the user to create accounts.',
            self::EditAccounts => 'Allows the user to edit account details.',
            self::DeactivateAccounts => 'Allows the user to deactivate the account of another user.',
            self::ManagePermissions => 'Allows the user to manage account permissions.',
            self::ViewAuditLog => 'Allows the user to view the history of account and permission changes.',
            self::ViewStudentRecords => 'Allows the user to view student records and the record list.',
            self::ManageStudents => 'Allows the user to add and edit student records.',
            self::ExportRecords => 'Allows the user to export student records.',
            self::UseGuardScreen => 'Allows the user to use the guard screen to verify students and visitors at the gate.',
            self::ManualEntry => 'Allows the user to log an entry by hand and to override a scan result.',
            self::ViewSchoolLogs => 'Allows the user to view the log of gate entries.',
            self::ControlTurnstile => 'Allows the user to control the turnstile at the gate.',
            self::ViewVisitors => 'Allows the user to view visitors and guardians.',
            self::ManageVisitors => 'Allows the user to add and edit visitor and guardian records.',
            self::AuthorizePickups => 'Allows the user to authorize the pickup of a student by a visitor.',
            self::ViewEvents => 'Allows the user to view events.',
            self::ManageEvents => 'Allows the user to create and edit events.',
            self::EventEntry => 'Allows the user to check people in at an event.',
            self::MarkEventPayment => 'Allows the user to mark students as paid or unpaid for ticketed events.',
            self::MarkAttendance => 'Allows the user to mark attendance.',
            self::ViewClasses => 'Allows the user to view classes.',
            self::ManageClasses => 'Allows the user to create and edit classes.',
            self::ViewFacultyDashboard => 'Allows the user to open the faculty dashboard.',
            self::ViewAdminDashboard => 'Allows the user to open the admin dashboard.',
            self::ExportReports => 'Allows the user to print and export dashboard reports.',
            self::ViewSmsNotifications => 'Allows the user to view SMS notification status.',
        };
    }
}
