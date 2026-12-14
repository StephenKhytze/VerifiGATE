<?php

use App\Models\Faculty;
use App\Models\User;
use Database\Seeders\AccountsDemoSeeder;
use Database\Seeders\GateDemoSeeder;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('creates five demo accounts with owners and names', function () {
    $this->seed(AccountsDemoSeeder::class);

    $accounts = User::query()->orderBy('username')->get();

    expect($accounts)->toHaveCount(5)
        ->and($accounts->countBy(fn (User $user) => $user->account_type->value)->all())
        ->toEqual(['admin' => 1, 'faculty' => 2, 'guard' => 2])
        ->and($accounts->every(fn (User $user) => $user->owner !== null))->toBeTrue()
        ->and($accounts->firstWhere('username', 'admin.schuyler')->name)->toBe('Maria Schuyler');
});

it('lets the demo accounts log in without a forced password change', function () {
    $this->seed(AccountsDemoSeeder::class);

    $account = User::query()->where('username', 'reyes.carla')->sole();

    expect(Hash::check('password', $account->password))->toBeTrue()
        ->and($account->must_change_password)->toBeFalse()
        ->and($account->isActive())->toBeTrue();
});

it('can be run again without duplicating anything', function () {
    $this->seed(AccountsDemoSeeder::class);
    $this->seed(AccountsDemoSeeder::class);

    expect(User::query()->count())->toBe(5)
        ->and(Faculty::query()->where('employee_no', 'FAC-9001')->count())->toBe(1);
});

it('reuses the owners the gate demo seeder creates', function () {
    $this->seed(GateDemoSeeder::class);
    $this->seed(AccountsDemoSeeder::class);

    $account = User::query()->where('username', 'reyes.carla')->sole();

    expect(User::query()->count())->toBe(5)
        ->and(Faculty::query()->where('employee_no', 'FAC-9001')->count())->toBe(1)
        ->and($account->owner->last_name)->toBe('REYES');
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new AccountsDemoSeeder)->run())->toThrow(HttpException::class);
});
