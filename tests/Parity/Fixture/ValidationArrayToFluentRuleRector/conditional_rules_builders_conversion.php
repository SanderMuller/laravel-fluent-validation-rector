<?php declare(strict_types=1);

use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

/**
 * `Rule::when()` / `Rule::unless()` with no implicit or flow rule in a branch
 * convert to `->rule(Rule::when(...))`. The harness skips closures, so the
 * conditions here are bool literals, one field per branch outcome.
 */
return [
    'rules_before' => [
        'slug' => ['nullable', Rule::when(true, ['alpha_dash', 'max:8'])],
        'status' => ['string', Rule::unless(false, [Rule::in(['live', 'archived'])], 'max:3')],
        'title' => ['required', 'string', Rule::unless(true, 'max:20', ['min:3', 'max:10'])],
        'tags' => ['nullable', 'array', Rule::when(true, [['max', 2]])],
    ],
    'rules_after' => [
        'slug' => FluentRule::field()->nullable()->rule(Rule::when(true, ['alpha_dash', 'max:8'])),
        'status' => FluentRule::string()->rule(Rule::unless(false, [Rule::in(['live', 'archived'])], 'max:3')),
        'title' => FluentRule::string()->required()->rule(Rule::unless(true, 'max:20', ['min:3', 'max:10'])),
        'tags' => FluentRule::array()->nullable()->rule(Rule::when(true, [['max', 2]])),
    ],
    'payloads' => [
        'missing' => [],
        'nulls' => ['slug' => null, 'status' => null, 'title' => null, 'tags' => null],
        'empty' => ['slug' => '', 'status' => '', 'title' => '', 'tags' => []],
        'valid' => ['slug' => 'a-b', 'status' => 'live', 'title' => 'abcd', 'tags' => ['x']],
        'branch rules fail' => ['slug' => 'a b c d e', 'status' => 'draft', 'title' => 'ab', 'tags' => ['x', 'y', 'z']],
        'wrong types' => ['slug' => ['x'], 'status' => 5, 'title' => ['x'], 'tags' => 'x'],
    ],
];
