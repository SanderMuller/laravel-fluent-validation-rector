<?php declare(strict_types=1);

use Rector\Config\RectorConfig;
use SanderMuller\FluentValidationRector\Rector\ValidatorToRuleSetRector;

// Opt-in, never bundled into ALL: the rule moves an inline validator from
// Laravel's validator to the engine of RuleSet, and that is a choice of the
// codebase.
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->rule(ValidatorToRuleSetRector::class);
};
