<?php declare(strict_types=1);

use Rector\Config\RectorConfig;
use SanderMuller\FluentValidationRector\Rector\ValidatorToRuleSetRector;

return RectorConfig::configure()
    ->withImportNames()
    ->withRules([
        ValidatorToRuleSetRector::class,
    ]);
