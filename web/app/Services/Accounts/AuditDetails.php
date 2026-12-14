<?php

namespace App\Services\Accounts;

use App\Enums\Accounts\AccountType;
use App\Enums\Accounts\AuditAction;
use App\Enums\Accounts\Permission;
use App\Models\AccountAuditLog;

class AuditDetails
{
    /** @return list<string> */
    public function lines(AccountAuditLog $log): array
    {
        $details = $log->details ?? [];

        return match ($log->action) {
            AuditAction::AccountCreated => $this->present([
                isset($details['account_type']) ? 'Type: '.$this->typeLabel((string) $details['account_type']) : null,
                isset($details['owner']) ? 'Owner: '.$details['owner'] : null,
            ]),
            AuditAction::AccountEdited => $this->changes((array) ($details['changes'] ?? [])),
            AuditAction::TypeChanged => $this->present([
                isset($details['from'], $details['to'])
                    ? $this->typeLabel((string) $details['from']).' → '.$this->typeLabel((string) $details['to'])
                    : null,
                $this->cleared((int) ($details['permission_differences_cleared'] ?? 0)),
            ]),
            AuditAction::PermissionsChanged => $this->present([
                ($details['added'] ?? []) !== [] ? 'Added: '.$this->permissionLabels((array) $details['added']) : null,
                ($details['removed'] ?? []) !== [] ? 'Removed: '.$this->permissionLabels((array) $details['removed']) : null,
            ]),
            AuditAction::AccountDeactivated,
            AuditAction::AccountReactivated,
            AuditAction::TemporaryPasswordIssued => [],
        };
    }

    /**
     * @param  array<int, string|null>  $lines
     * @return list<string>
     */
    private function present(array $lines): array
    {
        return array_values(array_filter($lines, fn ($line) => $line !== null));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return list<string>
     */
    private function changes(array $changes): array
    {
        $lines = [];

        foreach ($changes as $field => $change) {
            if (is_array($change) && isset($change['from'], $change['to'])) {
                $lines[] = ucfirst((string) $field).': '.$change['from'].' → '.$change['to'];
            }
        }

        return $lines;
    }

    private function cleared(int $count): ?string
    {
        if ($count < 1) {
            return null;
        }

        return $count === 1 ? '1 custom permission cleared' : "{$count} custom permissions cleared";
    }

    private function typeLabel(string $value): string
    {
        return AccountType::tryFrom($value)?->label() ?? $value;
    }

    /** @param  array<int, mixed>  $keys */
    private function permissionLabels(array $keys): string
    {
        return implode(', ', array_map(
            fn ($key) => Permission::tryFrom((string) $key)?->label() ?? (string) $key,
            $keys,
        ));
    }
}
