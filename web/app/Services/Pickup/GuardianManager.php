<?php

namespace App\Services\Pickup;

use App\Enums\Visitors\AuditAction;
use App\Models\Guardian;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class GuardianManager
{
    private const FIELDS = ['last_name', 'first_name', 'middle_name', 'suffix', 'mobile_number', 'external_ref'];

    public function __construct(private VisitorAuditor $audit)
    {
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): Guardian
    {
        return DB::transaction(function () use ($actor, $data) {
            $guardian = (new Guardian)->forceFill($this->clean($data) + ['is_active' => true]);
            $guardian->save();

            $this->audit->record($actor, AuditAction::GuardianCreated, $guardian);

            return $guardian;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $actor, Guardian $guardian, array $data): Guardian
    {
        return DB::transaction(function () use ($actor, $guardian, $data) {
            $guardian->forceFill($this->clean($data));
            $changed = array_keys($guardian->getDirty());

            if ($changed === []) {
                return $guardian;
            }

            $guardian->save();
            $this->audit->record($actor, AuditAction::GuardianUpdated, $guardian, null, ['fields' => $changed]);

            return $guardian;
        });
    }

    public function deactivate(User $actor, Guardian $guardian): void
    {
        $this->setActive($actor, $guardian, false, AuditAction::GuardianDeactivated);
    }

    public function reactivate(User $actor, Guardian $guardian): void
    {
        $this->setActive($actor, $guardian, true, AuditAction::GuardianReactivated);
    }

    private function setActive(User $actor, Guardian $guardian, bool $active, AuditAction $action): void
    {
        DB::transaction(function () use ($actor, $guardian, $active, $action) {
            $current = Guardian::whereKey($guardian->getKey())->lockForUpdate()->firstOrFail();

            if ($current->is_active === $active) {
                return;   // already in that state: nothing to change, nothing to log
            }

            $current->forceFill(['is_active' => $active])->save();
            $this->audit->record($actor, $action, $current);
        });

        $guardian->refresh();
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string|null>
     */
    private function clean(array $data): array
    {
        return collect(Arr::only($data, self::FIELDS))
            ->map(fn ($value) => is_string($value) && trim($value) !== '' ? trim($value) : null)
            ->all();
    }
}
