<?php

use App\Models\AccountAuditLog;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

function accountCreateOwner(string $kind = 'employee', string $last = 'BAUTISTA', string $first = 'MARIA ANGELICA', string $status = 'active'): Faculty|Employee
{
    static $count = 0;
    $count++;

    $attributes = [
        'employee_no' => sprintf('C-%04d', $count),
        'last_name' => $last,
        'first_name' => $first,
        'status' => $status,
    ];

    return $kind === 'faculty'
        ? Faculty::unguarded(fn () => Faculty::create($attributes))
        : Employee::unguarded(fn () => Employee::create($attributes));
}

function accountCreatePost(User $actor, array $data): TestResponse
{
    return test()->actingAs($actor)->from(route('accounts.index'))->post(route('accounts.store'), $data);
}

function accountCreateProps(TestResponse $response): array
{
    $props = [];

    $response->assertInertia(function (Assert $page) use (&$props) {
        $props = $page->toArray()['props'];
    });

    return $props;
}

it('requires the create permission', function () {
    $owner = accountCreateOwner();
    $data = ['username' => 'new.guard', 'account_type' => 'guard', 'owner_id' => $owner->id];

    accountCreatePost(User::factory()->faculty()->create(), $data)->assertForbidden();
    accountCreatePost(User::factory()->guard()->create(), $data)->assertForbidden();
    expect(User::query()->where('username', 'new.guard')->exists())->toBeFalse();
});

it('creates an account with a hashed temporary password and the owner\'s name', function () {
    $admin = User::factory()->admin()->create();
    $owner = accountCreateOwner('employee', 'BAUTISTA', 'MARIA ANGELICA');

    $response = accountCreatePost($admin, [
        'username' => 'Batista.SAM', 'account_type' => 'guard', 'owner_id' => $owner->id,
    ])->assertOk();

    $credentials = accountCreateProps($response)['credentials'];
    $user = User::query()->where('username', 'Batista.SAM')->sole();

    expect($credentials['username'])->toBe('Batista.SAM')
        ->and($credentials['password'])->toMatch('/^[A-Za-z0-9]{4}(-[A-Za-z0-9]{4}){2}$/')
        ->and($user->name)->toBe('Maria Angelica Bautista')
        ->and($user->account_type->value)->toBe('guard')
        ->and($user->owner_type)->toBe('employee')
        ->and($user->owner_id)->toBe($owner->id)
        ->and($user->email)->toBeNull()
        ->and($user->isActive())->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->password)->not->toBe($credentials['password'])
        ->and(Hash::check($credentials['password'], $user->password))->toBeTrue();
});

it('links a faculty account to a faculty record', function () {
    $owner = accountCreateOwner('faculty', 'ALCANTARA', 'JOSHUA MIGUEL');

    accountCreatePost(User::factory()->admin()->create(), [
        'username' => 'jm.falcon', 'account_type' => 'faculty', 'owner_id' => $owner->id,
    ])->assertOk();

    $user = User::query()->where('username', 'jm.falcon')->sole();

    expect($user->owner_type)->toBe('faculty')
        ->and($user->owner->is($owner))->toBeTrue();
});

it('lets the new user log in and forces a password change', function () {
    $admin = User::factory()->admin()->create();
    $owner = accountCreateOwner();

    $response = accountCreatePost($admin, [
        'username' => 'fresh.account', 'account_type' => 'guard', 'owner_id' => $owner->id,
    ]);
    $password = accountCreateProps($response)['credentials']['password'];

    auth()->guard()->logout();
    $this->flushSession();

    $this->post(route('login.store'), ['username' => 'fresh.account', 'password' => $password])
        ->assertRedirect(config('fortify.home'));

    $this->assertAuthenticated();
    $this->get(route('dashboard'))->assertRedirect(route('password.change'));
});

it('writes an audit entry without the password', function () {
    $admin = User::factory()->admin()->create(['username' => 'the.admin']);
    $owner = accountCreateOwner('employee', 'BAUTISTA', 'MARIA ANGELICA');

    $response = accountCreatePost($admin, [
        'username' => 'audited.one', 'account_type' => 'guard', 'owner_id' => $owner->id,
    ]);
    $password = accountCreateProps($response)['credentials']['password'];

    $log = AccountAuditLog::query()->sole();

    expect($log->action->value)->toBe('account.created')
        ->and($log->actor_id)->toBe($admin->id)
        ->and($log->subject_label)->toBe('audited.one')
        ->and($log->details)->toBe([
            'username' => 'audited.one',
            'account_type' => 'guard',
            'owner' => 'BAUTISTA, MARIA ANGELICA',
        ])
        ->and(json_encode($log->toArray()))->not->toContain($password);
});

it('does not keep the password in the session', function () {
    $owner = accountCreateOwner();

    $response = accountCreatePost(User::factory()->admin()->create(), [
        'username' => 'no.session', 'account_type' => 'guard', 'owner_id' => $owner->id,
    ]);
    $password = accountCreateProps($response)['credentials']['password'];

    expect(json_encode(session()->all()))->not->toContain($password);
});

it('validates the username', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['username' => 'Taken.Name']);

    $cases = [
        'ab' => 'too short',
        str_repeat('a', 51) => 'too long',
        'has space' => 'space',
        'has@sign' => 'at sign',
        'semi;colon' => 'punctuation',
        "' OR 1=1 --" => 'sql',
        'taken.name' => 'duplicate in another letter case',
        '' => 'empty',
    ];

    foreach (array_keys($cases) as $username) {
        $owner = accountCreateOwner();

        accountCreatePost($admin, [
            'username' => $username, 'account_type' => 'guard', 'owner_id' => $owner->id,
        ])->assertSessionHasErrors('username');
    }

    expect(User::query()->count())->toBe(2);
});

it('accepts the usernames used in the mockups', function () {
    $admin = User::factory()->admin()->create();

    foreach (['JM.Falcon37', 'DaCruzLLLL', 'CC_MiguelG', 'MK_Concepcion01', 'Victory_N123', 'a-b.c_d'] as $username) {
        accountCreatePost($admin, [
            'username' => $username, 'account_type' => 'guard', 'owner_id' => accountCreateOwner()->id,
        ])->assertSessionHasNoErrors();
    }
});

it('validates the account type and the owner', function () {
    $admin = User::factory()->admin()->create();
    $owner = accountCreateOwner();

    accountCreatePost($admin, ['username' => 'valid.name', 'account_type' => 'bogus', 'owner_id' => $owner->id])
        ->assertSessionHasErrors('account_type');
    accountCreatePost($admin, ['username' => 'valid.name', 'account_type' => 'guard'])
        ->assertSessionHasErrors('owner_id');
    accountCreatePost($admin, ['username' => 'valid.name', 'account_type' => 'guard', 'owner_id' => 'abc'])
        ->assertSessionHasErrors('owner_id');
    accountCreatePost($admin, ['username' => 'valid.name', 'account_type' => 'guard', 'owner_id' => 999999])
        ->assertSessionHasErrors('owner_id');
});

it('rejects an inactive owner and an owner that already has an account', function () {
    $admin = User::factory()->admin()->create();
    $inactive = accountCreateOwner('employee', 'INACTIVE', 'TEST', 'inactive');
    $taken = accountCreateOwner('employee', 'TAKEN');
    User::factory()->guard()->ownedBy($taken)->create();

    accountCreatePost($admin, ['username' => 'one.name', 'account_type' => 'guard', 'owner_id' => $inactive->id])
        ->assertSessionHasErrors('owner_id');
    accountCreatePost($admin, ['username' => 'two.name', 'account_type' => 'admin', 'owner_id' => $taken->id])
        ->assertSessionHasErrors('owner_id');
});

it('rejects an owner of the wrong kind', function () {
    $admin = User::factory()->admin()->create();
    $employee = accountCreateOwner('employee');
    DB::table('faculties')->where('id', $employee->id)->delete();

    accountCreatePost($admin, ['username' => 'kind.check', 'account_type' => 'faculty', 'owner_id' => $employee->id])
        ->assertSessionHasErrors('owner_id');
});

it('only lets an admin create an admin account', function () {
    $delegate = User::factory()->guard()->create();
    DB::table('user_permissions')->insert(['user_id' => $delegate->id, 'permission' => 'accounts.create', 'allowed' => true]);

    accountCreatePost($delegate, ['username' => 'sneaky.admin', 'account_type' => 'admin', 'owner_id' => accountCreateOwner()->id])
        ->assertForbidden();
    accountCreatePost($delegate, ['username' => 'honest.guard', 'account_type' => 'guard', 'owner_id' => accountCreateOwner()->id])
        ->assertOk();

    expect(User::query()->where('username', 'sneaky.admin')->exists())->toBeFalse();
});
