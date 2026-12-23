<?php declare(strict_types=1);

use SanderMuller\PhpstanPreset\Preset;

return Preset::package()
    ->withPaths([
        'src',
    ])
    ->withIgnoredError(identifier: 'ternary.condNotBoolean', reportUnmatched: false)
    ->withIgnoredError(identifier: 'method.childParameterType', paths: ['src/Rector/*Rector.php'], reportUnmatched: false)
    ->build();
