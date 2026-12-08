<?php

namespace Tests\Unit\App;

use Illuminate\Validation\Rules\Password;

it('uses a four-character password minimum in local development', function () {
    config(['app.env' => 'local']);

    expect(Password::default()->appliedRules())->toMatchArray([
        'min' => 4,
        'max' => null,
        'uncompromised' => false,
    ]);
});

it('requires longer uncompromised passwords outside local development', function () {
    config(['app.env' => 'production']);

    expect(Password::default()->appliedRules())->toMatchArray([
        'min' => 12,
        'max' => 128,
        'uncompromised' => true,
    ]);
});
