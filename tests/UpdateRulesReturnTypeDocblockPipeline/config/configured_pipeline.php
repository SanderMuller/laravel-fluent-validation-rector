<?php declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector;
use SanderMuller\FluentValidationRector\Rector\UpdateRulesReturnTypeDocblockRector;
use SanderMuller\FluentValidationRector\Rector\ValidationArrayToFluentRuleRector;

/*
 * Runs the docblock narrow after other rules in one pass, with unused-import
 * removal on. RemoveUnusedPrivateMethodRector comes first on purpose: it
 * parses the method docblocks before UpdateRulesReturnTypeDocblockRector
 * rewrites them, which is the order that lost the FluentRuleContract import.
 */
return RectorConfig::configure()
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withRules([
        RemoveUnusedPrivateMethodRector::class,
        ValidationArrayToFluentRuleRector::class,
        UpdateRulesReturnTypeDocblockRector::class,
    ]);
