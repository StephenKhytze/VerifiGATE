<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\AuditAction;
use App\Enums\Accounts\Permission;
use App\Enums\Accounts\PermissionSection;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermissionEditor
{
    /** Permissions an account can never remove from itself. */
    private const SELF_LOCKED = [Permission::ViewAccounts, Permission::ManagePermissions];

    public function __construct(
        private PermissionResolver $resolver,
        private AccountAuditor $auditor,
    ) {}

    /** Whether the actor may change the target's permissions at all. */
    public function canEdit(User $actor, User $target): bool
    {
        return $actor->hasPermission(Permission::ManagePermissions)
            && ($target->account_type !== AccountType::Admin || $actor->account_type === AccountType::Admin);
    }

    /** What the modal shows for this account. @return array<string, mixed> */
    public function state(User $actor, User $target): array
    {
        $effective = $this->resolver->effective($target);
        $defaults = $this->resolver->roleDefaults($target->account_type);
        $held = $actor->effectivePermissions();
        $locked = $actor->is($target) ? self::SELF_LOCKED : [];

        $sections = collect(PermissionSection::cases())->map(
            fn (PermissionSection $section) => [
                'key' => $section->value,
                'label' => $section->label(),
                'permissions' => collect(Permission::cases())
                    ->filter(fn (Permission $permission) => $permission->section() === $section)
                    ->map(fn (Permission $permission) => [
                        'key' => $permission->value,
                        'label' => $permission->label(),
                        'description' => $permission->description(),
                        'granted' => $effective->contains($permission),
                        'role_default' => $defaults->contains($permission),
                        'can_grant' => $held->contains($permission),
                        'locked' => in_array($permission, $locked, true),
                    ])
                    ->values()
                    ->all(),
            ],
        )->values()->all();

        return [
            'account' => [
                'id' => $target->id,
                'username' => $target->username,
                'owner' => $target->ownerName(),
                'account_type' => $target->account_type->value,
                'account_type_label' => $target->account_type->label(),
                'is_self' => $actor->is($target),
                'is_active' => $target->isActive(),
            ],
            'can_edit' => $this->canEdit($actor, $target),
            'sections' => $sections,
        ];
    }

    /**
     * @param  list<string>  $granted  the permission keys the account should end up with
     * @return array{added: list<string>, removed: list<string>}
     */
    public function update(User $actor, User $target, array $granted): array
    {
        if (! $this->canEdit($actor, $target)) {
            throw new AuthorizationException("You cannot edit this account's permissions.");
        }

        $wanted = collect(Permission::cases())
            ->filter(fn (Permission $permission) => in_array($permission->value, $granted, true))
            ->values();
        $before = $this->resolver->effective($target);

        $added = $wanted->reject(fn (Permission $p) => $before->contains($p))->values();
        $removed = $before->reject(fn (Permission $p) => $wanted->contains($p))->values();

        if ($actor->is($target)) {
            foreach (self::SELF_LOCKED as $locked) {
                if (! $wanted->contains($locked)) {
                    throw ValidationException::withMessages([
                        'permissions' => "You can't remove your own {$locked->label()} permission.",
                    ]);
                }
            }
        }

        $held = $actor->effectivePermissions();
        $notHeld = $added->reject(fn (Permission $p) => $held->contains($p));

        if ($notHeld->isNotEmpty()) {
            throw ValidationException::withMessages([
                'permissions' => "You can't grant permissions you don't have yourself: "
                    .$notHeld->map(fn (Permission $p) => $p->label())->implode(', ').'.',
            ]);
        }

        $keys = fn ($permissions) => $permissions->map(fn (Permission $p) => $p->value)->all();

        if ($added->isEmpty() && $removed->isEmpty()) {
            return ['added' => [], 'removed' => []];
        }

        DB::transaction(function () use ($actor, $target, $wanted, $added, $removed, $keys) {
            $defaults = $this->resolver->roleDefaults($target->account_type);

            DB::table('user_permissions')->where('user_id', $target->id)->delete();

            $rows = [];
            foreach (Permission::cases() as $permission) {
                $isGranted = $wanted->contains($permission);

                if ($isGranted !== $defaults->contains($permission)) {
                    $rows[] = [
                        'user_id' => $target->id,
                        'permission' => $permission->value,
                        'allowed' => $isGranted,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            if ($rows !== []) {
                DB::table('user_permissions')->insert($rows);
            }

            $this->auditor->record($actor, $target, AuditAction::PermissionsChanged, [
                'added' => $keys($added),
                'removed' => $keys($removed),
            ]);
        });

        return ['added' => $keys($added), 'removed' => $keys($removed)];
    }
}
