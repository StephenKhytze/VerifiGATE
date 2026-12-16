<?php

use App\Enums\Gate\FlagReason;

it('has a label for every flag reason', function () {
    foreach (FlagReason::cases() as $reason) {
        expect($reason->label())->toBeString()->not->toBeEmpty();
    }
});

it('keeps every reason within the 40 characters of the database column', function () {
    foreach (FlagReason::cases() as $reason) {
        expect(strlen($reason->value))->toBeLessThanOrEqual(40);
    }
});

it('defines the wrong-ID and no-pickup reasons', function () {
    expect(FlagReason::NonSchoolId->value)->toBe('non_school_id')
        ->and(FlagReason::NonSchoolId->label())->toBe('Not a Laguna College ID')
        ->and(FlagReason::VisitorNoPickupAuthorization->value)->toBe('visitor_no_pickup_authorization')
        ->and(FlagReason::VisitorNoPickupAuthorization->label())->toBe('No pickup authorization');
});
