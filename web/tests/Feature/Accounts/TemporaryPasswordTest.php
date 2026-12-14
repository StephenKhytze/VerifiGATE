<?php

use App\Services\Accounts\TemporaryPassword;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

it('generates three groups of four characters', function () {
    $password = app(TemporaryPassword::class)->generate();

    expect($password)->toMatch('/^[A-Za-z0-9]{4}(-[A-Za-z0-9]{4}){2}$/')
        ->and(strlen($password))->toBe(14);
});

it('always contains upper case, lower case and a digit', function () {
    for ($i = 0; $i < 50; $i++) {
        $password = app(TemporaryPassword::class)->generate();

        expect($password)->toMatch('/[A-Z]/')->toMatch('/[a-z]/')->toMatch('/[0-9]/');
    }
});

it('satisfies the production password rules', function () {
    $rules = Password::min(12)->mixedCase()->letters()->numbers()->symbols();

    for ($i = 0; $i < 20; $i++) {
        $validator = Validator::make(
            ['password' => app(TemporaryPassword::class)->generate()],
            ['password' => $rules],
        );

        expect($validator->passes())->toBeTrue();
    }
});

it('does not repeat itself', function () {
    $generator = app(TemporaryPassword::class);

    expect($generator->generate())->not->toBe($generator->generate());
});
