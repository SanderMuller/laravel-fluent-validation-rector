<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::package()
    ->withPaths([
        'src',
    ])
    ->withParameters([
        'type_perfect' => [
            'narrow_param' => false,
            'no_param_type_removal' => true,
            'no_isset_on_object' => true,
            'no_empty_on_object' => true,
        ],
    ])
    ->withIgnoredError(identifier: 'ternary.condNotBoolean', reportUnmatched: false)
    ->withIgnoredError(identifier: 'method.childParameterType', paths: ['src/Rector/*Rector.php'], reportUnmatched: false)
    ->build();
