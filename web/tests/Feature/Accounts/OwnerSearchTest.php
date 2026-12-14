<?php

use App\Enums\Accounts\AccountType;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use App\Services\Accounts\OwnerSearch;
use Illuminate\Support\Facades\DB;

function ownerSearchMake(string $kind, string $last, string $first = 'TEST', string $status = 'active', ?string $number = null): Faculty|Employee
{
    static $count = 0;
    $count++;

    $attributes = [
        'employee_no' => $number ?? sprintf('O-%04d', $count),
        'last_name' => $last,
        'first_name' => $first,
        'status' => $status,
    ];

    return $kind === 'faculty'
        ? Faculty::unguarded(fn () => Faculty::create($attributes))
        : Employee::unguarded(fn () => Employee::create($attributes));
}

function ownerSearchNames($owners): array
{
    return $owners->map(fn ($owner) => $owner->last_name)->values()->all();
}

it('offers only active owners without an account', function () {
    ownerSearchMake('faculty', 'AVAILABLE');
    ownerSearchMake('faculty', 'INACTIVE', 'TEST', 'inactive');
    $taken = ownerSearchMake('faculty', 'TAKEN');
    User::factory()->faculty()->ownedBy($taken)->create();

    $found = app(OwnerSearch::class)->available(AccountType::Faculty, null);

    expect(ownerSearchNames($found))->toBe(['AVAILABLE']);
});

it('offers employees for admin and guard accounts and faculty for faculty accounts', function () {
    ownerSearchMake('faculty', 'FACULTYONE');
    ownerSearchMake('employee', 'EMPLOYEEONE');

    $search = app(OwnerSearch::class);

    expect(ownerSearchNames($search->available(AccountType::Faculty, null)))->toBe(['FACULTYONE'])
        ->and(ownerSearchNames($search->available(AccountType::Admin, null)))->toBe(['EMPLOYEEONE'])
        ->and(ownerSearchNames($search->available(AccountType::Guard, null)))->toBe(['EMPLOYEEONE']);
});

it('keeps the edited account\'s own owner available', function () {
    $owner = ownerSearchMake('employee', 'MINE');
    $user = User::factory()->guard()->ownedBy($owner)->create();

    $search = app(OwnerSearch::class);

    expect(ownerSearchNames($search->available(AccountType::Guard, null)))->toBe([])
        ->and(ownerSearchNames($search->available(AccountType::Guard, null, $user)))->toBe(['MINE']);
});

it('searches names and employee numbers, one word at a time', function () {
    ownerSearchMake('faculty', 'ALCANTARA', 'JOSHUA MIGUEL', 'active', 'FAC-1234');
    ownerSearchMake('faculty', 'BAUTISTA', 'MARIA', 'active', 'FAC-5678');

    $search = app(OwnerSearch::class);

    expect(ownerSearchNames($search->available(AccountType::Faculty, 'alcantara')))->toBe(['ALCANTARA'])
        ->and(ownerSearchNames($search->available(AccountType::Faculty, 'joshua alcantara')))->toBe(['ALCANTARA'])
        ->and(ownerSearchNames($search->available(AccountType::Faculty, '5678')))->toBe(['BAUTISTA'])
        ->and(ownerSearchNames($search->available(AccountType::Faculty, 'joshua bautista')))->toBe([]);
});

it('treats LIKE wildcards in the search as plain characters', function () {
    ownerSearchMake('faculty', 'UNDER_SCORE');
    ownerSearchMake('faculty', 'PLAIN');

    $search = app(OwnerSearch::class);

    expect(ownerSearchNames($search->available(AccountType::Faculty, '_')))->toBe(['UNDER_SCORE'])
        ->and(ownerSearchNames($search->available(AccountType::Faculty, '%')))->toBe([])
        ->and(ownerSearchNames($search->available(AccountType::Faculty, "' OR 1=1 --")))->toBe([]);
});

it('returns at most twenty owners, sorted by name', function () {
    foreach (range(1, 25) as $i) {
        ownerSearchMake('employee', sprintf('NAME%02d', $i));
    }

    $found = app(OwnerSearch::class)->available(AccountType::Guard, null);

    expect($found)->toHaveCount(20)
        ->and($found->first()->last_name)->toBe('NAME01')
        ->and($found->last()->last_name)->toBe('NAME20');
});

it('finds an owner only when it is available', function () {
    $free = ownerSearchMake('faculty', 'FREE');
    $inactive = ownerSearchMake('faculty', 'INACTIVE', 'TEST', 'inactive');
    $taken = ownerSearchMake('faculty', 'TAKEN');
    $user = User::factory()->faculty()->ownedBy($taken)->create();

    $search = app(OwnerSearch::class);

    expect($search->find(AccountType::Faculty, $free->id)?->is($free))->toBeTrue()
        ->and($search->find(AccountType::Faculty, $inactive->id))->toBeNull()
        ->and($search->find(AccountType::Faculty, $taken->id))->toBeNull()
        ->and($search->find(AccountType::Faculty, $taken->id, $user)?->is($taken))->toBeTrue()
        ->and($search->find(AccountType::Faculty, 999999))->toBeNull();
});

it('limits the owner endpoint to accounts that can create or edit', function () {
    $url = route('accounts.owners', ['type' => 'guard']);

    $this->getJson($url)->assertUnauthorized();
    $this->actingAs(User::factory()->faculty()->create())->getJson($url)->assertForbidden();

    $viewOnly = User::factory()->guard()->create();
    DB::table('user_permissions')->insert(['user_id' => $viewOnly->id, 'permission' => 'accounts.view', 'allowed' => true]);
    $this->actingAs($viewOnly)->getJson($url)->assertForbidden();

    $editor = User::factory()->guard()->create();
    DB::table('user_permissions')->insert(['user_id' => $editor->id, 'permission' => 'accounts.edit', 'allowed' => true]);
    $this->actingAs($editor)->getJson($url)->assertOk();
});

it('validates the owner endpoint input', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->getJson(route('accounts.owners'))->assertJsonValidationErrors('type');
    $this->getJson(route('accounts.owners', ['type' => 'bogus']))->assertJsonValidationErrors('type');
    $this->getJson(route('accounts.owners', ['type' => 'guard', 'search' => str_repeat('a', 101)]))
        ->assertJsonValidationErrors('search');
});

it('returns owners as id, name and employee number', function () {
    $owner = ownerSearchMake('employee', 'BAUTISTA', 'MARIA ANGELICA', 'active', 'EMP-777');
    $this->actingAs(User::factory()->admin()->create());

    $this->getJson(route('accounts.owners', ['type' => 'guard', 'search' => 'bautista']))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id' => $owner->id,
            'name' => 'BAUTISTA, MARIA ANGELICA',
            'employee_no' => 'EMP-777',
        ]]]);
});

it('includes the edited account\'s owner when asked', function () {
    $owner = ownerSearchMake('employee', 'MINE');
    $account = User::factory()->guard()->ownedBy($owner)->create();
    $this->actingAs(User::factory()->admin()->create());

    $without = $this->getJson(route('accounts.owners', ['type' => 'guard', 'search' => 'mine']));
    $with = $this->getJson(route('accounts.owners', ['type' => 'guard', 'search' => 'mine', 'for' => $account->id]));

    expect($without->json('data'))->toBe([])
        ->and($with->json('data.0.id'))->toBe($owner->id);
});
