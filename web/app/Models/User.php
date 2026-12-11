<?php

namespace App\Models;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\Permission;
use App\Services\Accounts\PermissionResolver;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @property int $id
 * @property string $name
 * @property string|null $username
 * @property string|null $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property AccountType $account_type
 * @property string|null $owner_type
 * @property int|null $owner_id
 * @property bool $must_change_password
 * @property Carbon|null $deactivated_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_type' => AccountType::class,
            'must_change_password' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    /** The Faculty or Employee record this account belongs to. */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /** @return Collection<int, Permission> */
    public function effectivePermissions(): Collection
    {
        return $this->isActive()
            ? app(PermissionResolver::class)->effective($this)
            : collect();
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->effectivePermissions()->contains($permission);
    }

    /** The owner's "LAST, FIRST M." name, or the account's own name when it has no owner. */
    public function ownerName(): string
    {
        return $this->owner?->displayName() ?? $this->name;
    }
}
