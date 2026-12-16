<?php

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\Permission;
use App\Enums\Accounts\PermissionSection;

it('describes every permission', function () {
    foreach (Permission::cases() as $permission) {
        expect($permission->label())->not->toBeEmpty()
            ->and($permission->description())->not->toBeEmpty()
            ->and($permission->section())->toBeInstanceOf(PermissionSection::class);
    }
});

it('keeps the five mockup permissions in the Accounts section', function () {
    $labels = collect(Permission::cases())
        ->filter(fn (Permission $p) => $p->section() === PermissionSection::Accounts)
        ->map(fn (Permission $p) => $p->label())
        ->all();

    expect($labels)->toContain(
        'View Accounts',
        'Create Accounts',
        'Edit Accounts',
        'Deactivate Accounts',
        'Manage Permissions',
    );
});

it('only lists real permissions in the role defaults', function () {
    foreach (config('verifigate.accounts.role_defaults') as $role => $keys) {
        expect(AccountType::tryFrom($role))->not->toBeNull();

        foreach (array_diff($keys, ['*']) as $key) {
            expect(Permission::tryFrom($key))->not->toBeNull();
        }
    }
});

it('has a default list for every account type', function () {
    foreach (AccountType::cases() as $type) {
        expect(config('verifigate.accounts.role_defaults'))->toHaveKey($type->value);
    }
});

it('includes Mark Event Payments in Event Management for admins only by default', function () {
    expect(Permission::MarkEventPayment->section())->toBe(PermissionSection::EventManagement)
        ->and(Permission::MarkEventPayment->label())->toBe('Mark Event Payments')
        ->and(config('verifigate.accounts.role_defaults.faculty'))->not->toContain('events.mark_payment')
        ->and(config('verifigate.accounts.role_defaults.guard'))->not->toContain('events.mark_payment');
});
