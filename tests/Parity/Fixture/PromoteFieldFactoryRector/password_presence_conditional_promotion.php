<?php declare(strict_types=1);

use Illuminate\Validation\Rules\Password;
use SanderMuller\FluentValidation\FluentRule;

/**
 * Promotion of a closure or bool presence conditional to `password()`.
 * Pair copied from tests/PromoteFieldFactory/Fixture/
 * promote_password_with_closure_conditional.php.inc.
 */

return [
    'rules_before' => [
        'password' => FluentRule::string()->excludeIf(fn (): bool => true)->rule(Password::default()),
        'secret' => FluentRule::string()->rule(Password::default())->requiredIf(true),
    ],
    'rules_after' => [
        'password' => FluentRule::password()->excludeIf(fn (): bool => true),
        'secret' => FluentRule::password()->requiredIf(true),
    ],
    'payloads' => [
        'missing' => [],
        'empty' => ['password' => '', 'secret' => ''],
        'too short' => ['password' => 'abc', 'secret' => 'abc'],
        'not a string' => ['password' => ['abc'], 'secret' => 12345],
        'valid' => ['password' => 'abc', 'secret' => 'long-enough-value'],
    ],
];
