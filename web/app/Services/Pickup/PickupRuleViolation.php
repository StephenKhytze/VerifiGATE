<?php

namespace App\Services\Pickup;

use RuntimeException;

/** A pickup rule said no. The message is safe to show to the admin. */
final class PickupRuleViolation extends RuntimeException
{
    public const CAP_REACHED = 'cap_reached';
    public const ALREADY_AUTHORIZED = 'already_authorized';
    public const NOT_ELIGIBLE_LEVEL = 'not_eligible_level';
    public const GUARDIAN_INACTIVE = 'guardian_inactive';
    public const ASSIGNED_GUARDIAN = 'assigned_guardian';

    private function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }

    public static function capReached(): self
    {
        $max = (int) config('verifigate.pickup.max_authorizations');

        return new self("This student already has the maximum of {$max} active pickup authorizations.", self::CAP_REACHED);
    }

    public static function alreadyAuthorized(): self
    {
        return new self('This guardian is already authorized for this student.', self::ALREADY_AUTHORIZED);
    }

    public static function notEligibleLevel(): self
    {
        return new self('Only elementary and junior-high students can have pickup authorizations.', self::NOT_ELIGIBLE_LEVEL);
    }

    public static function guardianInactive(): self
    {
        return new self('This guardian is deactivated. Reactivate them first.', self::GUARDIAN_INACTIVE);
    }

    public static function assignedGuardian(): self
    {
        return new self("The assigned guardian's authorization cannot be removed here.", self::ASSIGNED_GUARDIAN);
    }
}
