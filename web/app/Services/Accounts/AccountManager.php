<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\AuditAction;
use App\Models\Employee;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountManager
{
    public function __construct(
        private OwnerSearch $owners,
        private TemporaryPassword $passwords,
        private AccountAuditor $auditor,
    ) {}

    /**
     * @param  array{username: string, account_type: AccountType, owner_id: int}  $data
     * @return array{user: User, temporary_password: string}
     */
    public function create(User $actor, array $data): array
    {
        $type = $data['account_type'];

        $this->ensureMayAssign($actor, $type);
        $owner = $this->owners->find($type, $data['owner_id']) ?? throw $this->invalidOwner();
        $password = $this->passwords->generate();

        $user = $this->guardUnique(fn () => DB::transaction(function () use ($actor, $data, $type, $owner, $password) {
            $user = (new User)->forceFill([
                'name' => $this->accountName($owner),
                'username' => $data['username'],
                'account_type' => $type,
                'owner_type' => $type->ownerKey(),
                'owner_id' => $owner->getKey(),
                'password' => $password,
                'must_change_password' => true,
            ]);
            $user->save();

            $this->auditor->record($actor, $user, AuditAction::AccountCreated, [
                'username' => $user->username,
                'account_type' => $type->value,
                'owner' => $owner->displayName(),
            ]);

            return $user;
        }));

        return ['user' => $user, 'temporary_password' => $password];
    }

    /** @param  array{username: string, account_type: AccountType, owner_id: int}  $data */
    public function update(User $actor, User $target, array $data): User
    {
        $this->ensureMayManage($actor, $target);

        $type = $data['account_type'];
        $typeChanged = $type !== $target->account_type;

        if ($typeChanged) {
            $this->ensureMayAssign($actor, $type);

            if ($actor->is($target)) {
                throw ValidationException::withMessages([
                    'account_type' => "You can't change your own account type.",
                ]);
            }
        }

        $owner = $this->owners->find($type, $data['owner_id'], $target) ?? throw $this->invalidOwner();

        return $this->guardUnique(fn () => DB::transaction(function () use ($actor, $target, $data, $type, $typeChanged, $owner) {
            if ($typeChanged) {
                $this->ensureNotLastActiveAdmin($target, 'change the type of');
            }

            $previousType = $target->account_type;
            $previousUsername = $target->username;
            $previousOwner = $target->ownerName();

            $usernameChanged = $previousUsername !== $data['username'];
            $ownerChanged = $target->owner_type !== $type->ownerKey()
                || (int) $target->owner_id !== (int) $owner->getKey();

            if (! $typeChanged && ! $usernameChanged && ! $ownerChanged) {
                return $target;
            }

            $target->forceFill([
                'username' => $data['username'],
                'account_type' => $type,
                'owner_type' => $type->ownerKey(),
                'owner_id' => $owner->getKey(),
            ]);

            if ($ownerChanged) {
                $target->name = $this->accountName($owner);
            }

            $target->save();
            $target->unsetRelation('owner');

            if ($typeChanged) {
                $cleared = DB::table('user_permissions')->where('user_id', $target->id)->delete();

                $this->auditor->record($actor, $target, AuditAction::TypeChanged, [
                    'from' => $previousType->value,
                    'to' => $type->value,
                    'permission_differences_cleared' => $cleared,
                ]);
            }

            $changes = [];

            if ($usernameChanged) {
                $changes['username'] = ['from' => $previousUsername, 'to' => $target->username];
            }

            if ($ownerChanged) {
                $changes['owner'] = ['from' => $previousOwner, 'to' => $owner->displayName()];
            }

            if ($changes !== []) {
                $this->auditor->record($actor, $target, AuditAction::AccountEdited, ['changes' => $changes]);
            }

            return $target;
        }));
    }

    public function deactivate(User $actor, User $target): void
    {
        $this->ensureMayManage($actor, $target);

        if ($actor->is($target)) {
            throw ValidationException::withMessages(['account' => "You can't deactivate your own account."]);
        }

        if (! $target->isActive()) {
            return;
        }

        DB::transaction(function () use ($actor, $target) {
            $this->ensureNotLastActiveAdmin($target, 'deactivate');

            $target->forceFill(['deactivated_at' => now()]);
            $target->setRememberToken(Str::random(60));
            $target->save();

            $this->endSessions($target);
            $this->auditor->record($actor, $target, AuditAction::AccountDeactivated);
        });
    }

    public function reactivate(User $actor, User $target): void
    {
        $this->ensureMayManage($actor, $target);

        if ($target->isActive()) {
            return;
        }

        DB::transaction(function () use ($actor, $target) {
            $target->forceFill(['deactivated_at' => null])->save();

            $this->auditor->record($actor, $target, AuditAction::AccountReactivated);
        });
    }

    /** Issues a new temporary password and returns it. It is never stored or logged in plain text. */
    public function resetPassword(User $actor, User $target): string
    {
        $this->ensureMayManage($actor, $target);

        if ($actor->is($target)) {
            throw ValidationException::withMessages([
                'account' => 'Use your settings page to change your own password.',
            ]);
        }

        $password = $this->passwords->generate();

        DB::transaction(function () use ($actor, $target, $password) {
            $target->forceFill(['password' => $password, 'must_change_password' => true]);
            $target->setRememberToken(Str::random(60));
            $target->save();

            $this->endSessions($target);
            $this->auditor->record($actor, $target, AuditAction::TemporaryPasswordIssued);
        });

        return $password;
    }

    /** Only an Admin can touch an Admin account. */
    private function ensureMayManage(User $actor, User $target): void
    {
        if ($target->account_type === AccountType::Admin && $actor->account_type !== AccountType::Admin) {
            throw new AuthorizationException('Only an admin can manage admin accounts.');
        }
    }

    /** Only an Admin can create or promote to an Admin account. */
    private function ensureMayAssign(User $actor, AccountType $type): void
    {
        if ($type === AccountType::Admin && $actor->account_type !== AccountType::Admin) {
            throw new AuthorizationException('Only an admin can create or promote admin accounts.');
        }
    }

    /** Call inside a transaction: it locks the other active admins while it checks. */
    private function ensureNotLastActiveAdmin(User $target, string $action): void
    {
        if ($target->account_type !== AccountType::Admin || ! $target->isActive()) {
            return;
        }

        $othersRemain = User::query()
            ->where('account_type', AccountType::Admin->value)
            ->whereNull('deactivated_at')
            ->whereKeyNot($target->id)
            ->lockForUpdate()
            ->exists();

        if (! $othersRemain) {
            throw ValidationException::withMessages([
                'account' => "You can't {$action} the last active admin account.",
            ]);
        }
    }

    /** Signs the account out everywhere that uses the database session driver. */
    private function endSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    /** "JOSHUA MIGUEL" + "ALCANTARA" becomes "Joshua Miguel Alcantara". */
    private function accountName(Faculty|Employee $owner): string
    {
        return Str::title(Str::lower(trim("{$owner->first_name} {$owner->last_name}")));
    }

    private function invalidOwner(): ValidationException
    {
        return ValidationException::withMessages([
            'owner_id' => 'Choose an active owner who does not have an account yet.',
        ]);
    }

    /** A race on the unique username or owner becomes a normal validation error. */
    private function guardUnique(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'username' => 'That username or owner is already in use.',
            ]);
        }
    }
}
