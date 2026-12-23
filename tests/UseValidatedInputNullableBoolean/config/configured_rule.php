<?php declare(strict_types=1);

use Rector\Config\RectorConfig;
use SanderMuller\FluentValidationRector\Rector\UseValidatedInputNullableBooleanRector;

return RectorConfig::configure()
    ->withRules([
        UseValidatedInputNullableBooleanRector::class,
    ]);
