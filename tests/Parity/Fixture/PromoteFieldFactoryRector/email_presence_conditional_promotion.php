<?php declare(strict_types=1);

use Illuminate\Validation\Rules\Email;
use SanderMuller\FluentValidation\FluentRule;

/**
 * Promotion of a closure or bool presence conditional to `email()`.
 * Pair copied from tests/PromoteFieldFactory/Fixture/
 * promote_email_with_closure_conditional.php.inc, with prohibitedIf(true)
 * added so the conditional fails.
 */

return [
    'rules_before' => [
        'email' => FluentRule::string()->excludeIf(fn (): bool => true)->rule(Email::default()),
        'backup_email' => FluentRule::string()->rule(Email::default())->prohibitedIf(false),
        'old_email' => FluentRule::string()->rule(Email::default())->prohibitedIf(true),
    ],
    'rules_after' => [
        'email' => FluentRule::email()->excludeIf(fn (): bool => true),
        'backup_email' => FluentRule::email()->prohibitedIf(false),
        'old_email' => FluentRule::email()->prohibitedIf(true),
    ],
    'payloads' => [
        'missing' => [],
        'invalid' => ['email' => 'not-an-email', 'backup_email' => 'not-an-email', 'old_email' => 'not-an-email'],
        'valid' => ['email' => 'a@example.com', 'backup_email' => 'b@example.com'],
        'prohibited and valid' => ['old_email' => 'c@example.com'],
    ],
];
