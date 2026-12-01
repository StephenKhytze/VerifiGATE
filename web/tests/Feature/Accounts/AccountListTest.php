<?php

use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    // The accounts page is built in Stage 4.
    config(['inertia.testing.ensure_pages_exist' => false]);

    $this->viewer = User::factory()->admin()->create([
        'username' => 'viewer',
        'name' => 'ZZZ VIEWER',
    ]);
});

function accountListOwner(string $kind, string $last, string $first = 'TEST', ?string $middle = null): Faculty|Employee
{
    static $number = 0;
    $number++;

    $attributes = [
        'employee_no' => sprintf('T-%04d', $number),
        'last_name' => $last,
        'first_name' => $first,
        'middle_name' => $middle,
    ];

    return $kind === 'faculty'
        ? Faculty::unguarded(fn () => Faculty::create($attributes))
        : Employee::unguarded(fn () => Employee::create($attributes));
}

function accountListGet(array $query = [], ?User $as = null): TestResponse
{
    return test()->actingAs($as ?? test()->viewer)->get(route('accounts.index', $query));
}

function accountListProps(TestResponse $response): array
{
    $props = [];

    $response->assertInertia(function (Assert $page) use (&$props) {
        $props = $page->toArray()['props'];
    });

    return $props;
}

/** Usernames in list order, without the viewer's own row. */
function accountListUsernames(array $props): array
{
    return collect($props['accounts']['data'])
        ->pluck('username')
        ->reject(fn ($username) => $username === 'viewer')
        ->values()
        ->all();
}

function accountListRow(array $props, string $username): ?array
{
    return collect($props['accounts']['data'])->firstWhere('username', $username);
}

it('sends guests to the login page', function () {
    $this->get(route('accounts.index'))->assertRedirect(route('login'));
});

it('forbids accounts without the accounts.view permission', function () {
    accountListGet([], User::factory()->faculty()->create())->assertForbidden();
    accountListGet([], User::factory()->guard()->create())->assertForbidden();
});

it('allows an account that was granted accounts.view', function () {
    $guard = User::factory()->guard()->create();
    DB::table('user_permissions')->insert([
        'user_id' => $guard->id, 'permission' => 'accounts.view', 'allowed' => true,
    ]);

    accountListGet([], $guard)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('accounts/index'));
});

it('shows one row per account with only the expected fields', function () {
    $faculty = accountListOwner('faculty', 'ALCANTARA', 'JOSHUA MIGUEL', 'P');
    $user = User::factory()->faculty()->ownedBy($faculty)->create([
        'username' => 'JM.Falcon37', 'name' => 'Account One',
    ]);

    $row = accountListRow(accountListProps(accountListGet()), 'JM.Falcon37');

    expect($row)->toBe([
        'id' => $user->id,
        'username' => 'JM.Falcon37',
        'owner' => 'ALCANTARA, JOSHUA MIGUEL P.',
        'account_type' => 'faculty',
        'is_active' => true,
        'is_self' => false,
    ]);
});

it('falls back to the account name when there is no owner', function () {
    User::factory()->create(['username' => 'dev.account', 'name' => 'Dev Account']);

    $row = accountListRow(accountListProps(accountListGet()), 'dev.account');

    expect($row['owner'])->toBe('Dev Account');
});

it('marks the viewer\'s own row', function () {
    User::factory()->create(['username' => 'someone.else']);

    $props = accountListProps(accountListGet());

    expect(accountListRow($props, 'viewer')['is_self'])->toBeTrue()
        ->and(accountListRow($props, 'someone.else')['is_self'])->toBeFalse();
});

it('keeps deactivated accounts in the list', function () {
    User::factory()->deactivated()->create(['username' => 'gone.user']);

    $row = accountListRow(accountListProps(accountListGet()), 'gone.user');

    expect($row['is_active'])->toBeFalse();
});

it('sorts by owner name across faculty and employee records', function () {
    User::factory()->admin()->ownedBy(accountListOwner('employee', 'CRUZ'))->create(['username' => 'cruz.u']);
    User::factory()->faculty()->ownedBy(accountListOwner('faculty', 'ALCANTARA'))->create(['username' => 'alcantara.u']);
    User::factory()->guard()->ownedBy(accountListOwner('employee', 'BAUTISTA'))->create(['username' => 'bautista.u']);

    expect(accountListUsernames(accountListProps(accountListGet())))
        ->toBe(['alcantara.u', 'bautista.u', 'cruz.u']);
});

it('breaks owner ties by first name', function () {
    User::factory()->faculty()->ownedBy(accountListOwner('faculty', 'DELA CRUZ', 'SOFIA'))->create(['username' => 'sofia.u']);
    User::factory()->faculty()->ownedBy(accountListOwner('faculty', 'DELA CRUZ', 'ANA'))->create(['username' => 'ana.u']);

    expect(accountListUsernames(accountListProps(accountListGet())))
        ->toBe(['ana.u', 'sofia.u']);
});

it('sorts by username', function () {
    User::factory()->create(['username' => 'c.user']);
    User::factory()->create(['username' => 'a.user']);
    User::factory()->create(['username' => 'b.user']);

    expect(accountListUsernames(accountListProps(accountListGet(['sort' => 'username']))))
        ->toBe(['a.user', 'b.user', 'c.user']);
});

it('sorts by account type', function () {
    User::factory()->guard()->create(['username' => 'g.user', 'name' => 'A']);
    User::factory()->faculty()->create(['username' => 'f.user', 'name' => 'B']);
    User::factory()->admin()->create(['username' => 'a.user', 'name' => 'C']);

    expect(accountListUsernames(accountListProps(accountListGet(['sort' => 'type']))))
        ->toBe(['a.user', 'f.user', 'g.user']);
});

it('sorts newest first', function () {
    User::factory()->create(['username' => 'old.user', 'created_at' => now()->subDays(3)]);
    User::factory()->create(['username' => 'new.user', 'created_at' => now()->subDay()]);
    User::factory()->create(['username' => 'mid.user', 'created_at' => now()->subDays(2)]);

    expect(accountListUsernames(accountListProps(accountListGet(['sort' => 'newest']))))
        ->toBe(['new.user', 'mid.user', 'old.user']);
});

it('filters by account type', function () {
    User::factory()->faculty()->create(['username' => 'f.one']);
    User::factory()->guard()->create(['username' => 'g.one']);

    $props = accountListProps(accountListGet(['type' => 'faculty']));

    expect(accountListUsernames($props))->toBe(['f.one'])
        ->and($props['accounts']['meta']['total'])->toBe(1)
        ->and($props['filters']['type'])->toBe('faculty');
});

it('ignores an unknown type, an unknown sort and array parameters', function () {
    User::factory()->faculty()->create(['username' => 'f.one']);

    $props = accountListProps(accountListGet([
        'type' => 'bogus',
        'sort' => 'password; DROP TABLE users',
    ]));

    expect($props['accounts']['meta']['total'])->toBe(2)
        ->and($props['filters'])->toMatchArray(['type' => null, 'sort' => 'owner']);

    $props = accountListProps(accountListGet([
        'type' => ['faculty'],
        'search' => ['x'],
        'sort' => ['username'],
    ]));

    expect($props['accounts']['meta']['total'])->toBe(2);
});

it('searches usernames and owner names in any letter case', function () {
    User::factory()->faculty()
        ->ownedBy(accountListOwner('faculty', 'ALCANTARA', 'JOSHUA MIGUEL', 'P'))
        ->create(['username' => 'JM.Falcon37', 'name' => 'Account One']);
    User::factory()->guard()
        ->ownedBy(accountListOwner('employee', 'BAUTISTA', 'MARIA ANGELICA', 'S'))
        ->create(['username' => 'Batista.SAM', 'name' => 'Account Two']);

    $expected = [
        'falcon' => 'JM.Falcon37',
        'ALCANTARA' => 'JM.Falcon37',
        'angelica' => 'Batista.SAM',
        'sam' => 'Batista.SAM',
    ];

    foreach ($expected as $term => $username) {
        expect(accountListUsernames(accountListProps(accountListGet(['search' => $term]))))
            ->toBe([$username]);
    }
});

it('requires every search word to match', function () {
    User::factory()->faculty()
        ->ownedBy(accountListOwner('faculty', 'ALCANTARA', 'JOSHUA MIGUEL', 'P'))
        ->create(['username' => 'JM.Falcon37', 'name' => 'Account One']);

    expect(accountListUsernames(accountListProps(accountListGet(['search' => 'alcantara joshua']))))
        ->toBe(['JM.Falcon37'])
        ->and(accountListUsernames(accountListProps(accountListGet(['search' => 'joshua bautista']))))
        ->toBe([]);
});

it('treats LIKE wildcards in the search as plain characters', function () {
    User::factory()->create(['username' => 'has_underscore', 'name' => 'Account One']);
    User::factory()->create(['username' => 'nounderscore', 'name' => 'Account Two']);

    expect(accountListUsernames(accountListProps(accountListGet(['search' => '_']))))
        ->toBe(['has_underscore'])
        ->and(accountListUsernames(accountListProps(accountListGet(['search' => '%']))))
        ->toBe([]);
});

it('treats SQL-looking search text as plain text', function () {
    User::factory()->create(['username' => 'real.user', 'name' => 'Real User']);
    $before = User::query()->count();

    foreach (["' OR 1=1 --", "x'; DROP TABLE users; --", '") OR ("1"="1', '\\'] as $term) {
        $props = accountListProps(accountListGet(['search' => $term]));

        expect($props['accounts']['data'])->toBe([]);
    }

    expect(User::query()->count())->toBe($before);
});

it('copes with a very long search', function () {
    accountListGet(['search' => str_repeat('word ', 200)])->assertOk();
});

it('paginates ten accounts per page', function () {
    User::factory()->count(11)->create();

    $first = accountListProps(accountListGet());
    $second = accountListProps(accountListGet(['page' => 2]));

    expect($first['accounts']['data'])->toHaveCount(10)
        ->and($first['accounts']['meta'])->toMatchArray([
            'current_page' => 1, 'last_page' => 2, 'per_page' => 10,
            'total' => 12, 'from' => 1, 'to' => 10,
        ])
        ->and($second['accounts']['data'])->toHaveCount(2)
        ->and($second['accounts']['meta'])->toMatchArray([
            'current_page' => 2, 'from' => 11, 'to' => 12,
        ]);
});

it('falls back when the page is too high or invalid', function () {
    User::factory()->count(11)->create();

    $tooHigh = accountListProps(accountListGet(['page' => 99]));
    $invalid = accountListProps(accountListGet(['page' => 'abc']));

    expect($tooHigh['accounts']['meta']['current_page'])->toBe(2)
        ->and($invalid['accounts']['meta']['current_page'])->toBe(1);
});

it('echoes the cleaned filters and the dropdown options', function () {
    $props = accountListProps(accountListGet([
        'search' => "  alca\tntara  ",
        'type' => 'guard',
        'sort' => 'newest',
    ]));

    expect($props['filters'])->toBe(['search' => 'alca ntara', 'type' => 'guard', 'sort' => 'newest'])
        ->and(collect($props['options']['types'])->pluck('value')->all())
        ->toBe(['admin', 'faculty', 'guard'])
        ->and(collect($props['options']['sorts'])->pluck('value')->all())
        ->toBe(['owner', 'username', 'type', 'newest']);
});

it('describes the viewer for the layout', function () {
    expect(accountListProps(accountListGet())['viewer'])
        ->toBe(['name' => 'ZZZ VIEWER', 'title' => 'Admin', 'role' => 'admin']);

    $faculty = User::factory()->faculty()->create(['name' => 'Sir Test']);
    DB::table('user_permissions')->insert([
        'user_id' => $faculty->id, 'permission' => 'accounts.view', 'allowed' => true,
    ]);

    expect(accountListProps(accountListGet([], $faculty))['viewer'])
        ->toBe(['name' => 'Sir Test', 'title' => 'Faculty', 'role' => 'faculty']);
});
