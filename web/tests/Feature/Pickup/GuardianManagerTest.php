<?php

use App\Models\Guardian;
use App\Models\User;
use App\Models\VisitorAuditLog;
use App\Services\Pickup\GuardianManager;

function guardianManagerCreate(User $admin, array $data = []): Guardian
{
    return app(GuardianManager::class)->create($admin, $data + [
        'last_name' => 'MANAGERTEST',
        'first_name' => 'SAMPLE',
    ]);
}

it('creates an active guardian and logs it', function () {
    $admin = User::factory()->create();

    $guardian = guardianManagerCreate($admin, [
        'last_name' => '  MANAGERTEST ',
        'middle_name' => '',
        'mobile_number' => '09000000004',   // FAKE
    ]);

    $this->assertDatabaseHas('guardians', [
        'id' => $guardian->id,
        'last_name' => 'MANAGERTEST',
        'middle_name' => null,
        'is_active' => true,
    ]);
    $this->assertDatabaseHas('visitor_audit_logs', [
        'guardian_id' => $guardian->id,
        'action' => 'guardian_created',
        'actor_id' => $admin->id,
        'actor_label' => $admin->username,
    ]);
});

it('logs only the fields that changed', function () {
    $admin = User::factory()->create();
    $guardian = guardianManagerCreate($admin);

    app(GuardianManager::class)->update($admin, $guardian, [
        'last_name' => 'MANAGERTEST',
        'mobile_number' => '09000000005',   // FAKE
    ]);

    $log = VisitorAuditLog::where('action', 'guardian_updated')->firstOrFail();
    expect($log->details)->toBe(['fields' => ['mobile_number']]);
});

it('logs nothing when an edit changes nothing', function () {
    $admin = User::factory()->create();
    $guardian = guardianManagerCreate($admin);

    app(GuardianManager::class)->update($admin, $guardian, ['last_name' => 'MANAGERTEST', 'first_name' => 'SAMPLE']);

    expect(VisitorAuditLog::where('action', 'guardian_updated')->count())->toBe(0);
});

it('deactivates and reactivates a guardian, logging each once', function () {
    $admin = User::factory()->create();
    $guardian = guardianManagerCreate($admin);
    $manager = app(GuardianManager::class);

    $manager->deactivate($admin, $guardian);
    $manager->deactivate($admin, $guardian);
    expect($guardian->is_active)->toBeFalse()
        ->and(VisitorAuditLog::where('action', 'guardian_deactivated')->count())->toBe(1);

    $manager->reactivate($admin, $guardian);
    $manager->reactivate($admin, $guardian);
    expect($guardian->is_active)->toBeTrue()
        ->and(VisitorAuditLog::where('action', 'guardian_reactivated')->count())->toBe(1);
});

it('does not let audit entries be changed or deleted', function () {
    $admin = User::factory()->create();
    guardianManagerCreate($admin);
    $log = VisitorAuditLog::firstOrFail();

    expect(fn () => $log->update(['action' => 'guardian_updated']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});
