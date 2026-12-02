<?php

use App\Enums\Accounts\AuditAction;
use App\Models\User;
use App\Services\Accounts\AccountAuditor;

it('records who did what to whom, with a snapshot of both names', function () {
    $actor = User::factory()->admin()->create(['username' => 'the.admin']);
    $subject = User::factory()->guard()->create(['username' => 'the.guard']);

    $log = app(AccountAuditor::class)->record(
        $actor,
        $subject,
        AuditAction::AccountEdited,
        ['fields' => ['username']],
    );

    $fresh = $log->fresh();

    expect($fresh->actor_id)->toBe($actor->id)
        ->and($fresh->actor_label)->toBe('the.admin')
        ->and($fresh->subject_id)->toBe($subject->id)
        ->and($fresh->subject_label)->toBe('the.guard')
        ->and($fresh->action)->toBe(AuditAction::AccountEdited)
        ->and($fresh->details)->toBe(['fields' => ['username']])
        ->and($fresh->created_at)->not->toBeNull();
});

it('falls back to the account name when there is no username', function () {
    $subject = User::factory()->create(['username' => null, 'name' => 'No Username']);

    $log = app(AccountAuditor::class)->record(null, $subject, AuditAction::AccountCreated);

    expect($log->fresh()->subject_label)->toBe('No Username')
        ->and($log->fresh()->actor_label)->toBeNull()
        ->and($log->fresh()->details)->toBeNull();
});

it('keeps the labels when an account is deleted', function () {
    $subject = User::factory()->create(['username' => 'to.delete']);
    $log = app(AccountAuditor::class)->record(null, $subject, AuditAction::AccountCreated);

    $subject->delete();

    expect($log->fresh()->subject_id)->toBeNull()
        ->and($log->fresh()->subject_label)->toBe('to.delete');
});

it('cannot be changed or deleted', function () {
    $log = app(AccountAuditor::class)->record(null, null, AuditAction::AccountCreated);

    expect(fn () => $log->update(['subject_label' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('labels every audit action', function () {
    foreach (AuditAction::cases() as $action) {
        expect($action->label())->not->toBeEmpty();
    }
});
