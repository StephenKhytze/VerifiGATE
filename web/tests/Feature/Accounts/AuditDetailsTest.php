<?php

use App\Enums\Accounts\AuditAction;
use App\Models\AccountAuditLog;
use App\Services\Accounts\AuditDetails;

function auditDetailsLines(AuditAction $action, ?array $details = null): array
{
    $log = new AccountAuditLog(['action' => $action, 'details' => $details]);

    return app(AuditDetails::class)->lines($log);
}

it('describes a created account', function () {
    expect(auditDetailsLines(AuditAction::AccountCreated, [
        'username' => 'new.one', 'account_type' => 'guard', 'owner' => 'BAUTISTA, MARIA',
    ]))->toBe(['Type: Guard', 'Owner: BAUTISTA, MARIA']);
});

it('describes edits, one line per changed field', function () {
    expect(auditDetailsLines(AuditAction::AccountEdited, ['changes' => [
        'username' => ['from' => 'old.name', 'to' => 'new.name'],
        'owner' => ['from' => 'ONE, A', 'to' => 'TWO, B'],
    ]]))->toBe(['Username: old.name → new.name', 'Owner: ONE, A → TWO, B']);

    expect(auditDetailsLines(AuditAction::AccountEdited, ['changes' => [
        'username' => ['from' => 'a.b', 'to' => 'c.d'],
    ]]))->toBe(['Username: a.b → c.d']);
});

it('describes a type change and the permissions it cleared', function () {
    expect(auditDetailsLines(AuditAction::TypeChanged, [
        'from' => 'guard', 'to' => 'faculty', 'permission_differences_cleared' => 2,
    ]))->toBe(['Guard → Faculty', '2 custom permissions cleared']);

    expect(auditDetailsLines(AuditAction::TypeChanged, [
        'from' => 'admin', 'to' => 'guard', 'permission_differences_cleared' => 1,
    ]))->toBe(['Admin → Guard', '1 custom permission cleared']);

    expect(auditDetailsLines(AuditAction::TypeChanged, [
        'from' => 'admin', 'to' => 'guard', 'permission_differences_cleared' => 0,
    ]))->toBe(['Admin → Guard']);
});

it('describes permission changes with labels and falls back to unknown keys', function () {
    expect(auditDetailsLines(AuditAction::PermissionsChanged, [
        'added' => ['student_records.manage', 'gate.turnstile'],
        'removed' => ['old.removed.key'],
    ]))->toBe(['Added: Manage Students, Control Turnstile', 'Removed: old.removed.key']);

    expect(auditDetailsLines(AuditAction::PermissionsChanged, [
        'added' => ['gate.turnstile'], 'removed' => [],
    ]))->toBe(['Added: Control Turnstile']);
});

it('has no details for deactivation, reactivation and password issue', function () {
    expect(auditDetailsLines(AuditAction::AccountDeactivated))->toBe([])
        ->and(auditDetailsLines(AuditAction::AccountReactivated))->toBe([])
        ->and(auditDetailsLines(AuditAction::TemporaryPasswordIssued))->toBe([]);
});

it('copes with missing or empty details', function () {
    foreach (AuditAction::cases() as $action) {
        expect(auditDetailsLines($action))->toBeArray()
            ->and(auditDetailsLines($action, []))->toBeArray();
    }
});
