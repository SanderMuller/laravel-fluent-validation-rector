<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\Parity;

use ErrorException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ReflectionClass;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;
use SanderMuller\FluentValidationRector\Rector\ValidatorToRuleSetRector;
use TypeError;

/*
 * ValidatorToRuleSetRector moves rules from Laravel's validator to the engine
 * of RuleSet. Runs the rule shapes that it converts through both, and
 * compares the validated data and the errors, each with its key order.
 */

/**
 * @param  callable(): array<array-key, mixed>  $validate
 * @return array{string, array<array-key, mixed>|string}
 */
function validationOutcome(callable $validate): array
{
    try {
        return ['passed', $validate()];
    } catch (ValidationException $validationException) {
        return ['failed', $validationException->validator->errors()->toArray()];
    } catch (ErrorException $errorException) {
        // Laravel 12 converts an array value to a string in `digits_between`.
        return ['error', $errorException->getMessage()];
    }
}

it('validates like Laravel for the rules the rule converts', function (array $rules, array $payloads, array $messages = [], array $attributes = []): void {
    App::setLocale('en');

    foreach ($payloads as $payload) {
        $native = json_encode(validationOutcome(fn (): array => Validator::make($payload, $rules, $messages, $attributes)->validate()));
        $checked = RuleSet::from($rules)->check($payload, $messages, $attributes);

        expect(json_encode(validationOutcome(fn (): array => RuleSet::from($rules)->validate($payload, $messages, $attributes))))->toBe($native)
            ->and(json_encode($checked->passes() ? ['passed', $checked->validated()] : ['failed', $checked->errors()->toArray()]))->toBe($native);
    }
})->with([
    'string rules' => [
        ['name' => 'required|string|max:5', 'age' => ['nullable', 'integer']],
        [[], ['name' => 'abc', 'age' => 3, 'other' => 1], ['name' => 'abcdefg', 'age' => 'z'], ['age' => null]],
    ],
    'input keys in another order than the rules' => [
        ['name' => 'required|string|max:5', 'age' => ['nullable', 'integer'], 'tag' => 'string'],
        [['tag' => 'x', 'age' => 3, 'name' => 'abc'], ['age' => 3, 'other' => 1, 'name' => 'abc'], ['age' => 'z', 'name' => 'abcdefg']],
    ],
    'dotted keys with input in another order than the rules' => [
        ['name.first' => 'required|string|max:3', 'name.last' => 'string', 'age' => 'integer', 'tag' => ['nullable', 'string']],
        [['tag' => null, 'age' => 3, 'name' => ['last' => 'b', 'middle' => 'z', 'first' => 'ab']], ['age' => 3, 'name' => ['last' => 'b', 'first' => 'abcd']]],
    ],
    'fluent rules with input keys in another order' => [
        ['name' => FluentRule::string()->required()->max(5), 'age' => FluentRule::integer()->nullable(), 'tag' => 'string'],
        [['tag' => 'x', 'age' => 3, 'name' => 'abc'], ['age' => 3, 'other' => 1, 'name' => 'abc'], ['age' => 'z', 'name' => 'abcdefg']],
    ],
    'fluent rules' => [
        ['name' => FluentRule::string()->required()->max(5), 'age' => FluentRule::integer()->nullable()],
        [[], ['name' => 'abc', 'age' => 3, 'other' => 1], ['name' => 'abcdefg', 'age' => 'z']],
    ],
    'dotted keys' => [
        ['name.first' => 'required|string|max:3', 'name.last' => 'string'],
        [['name' => ['first' => 'abcd', 'last' => 2, 'middle' => 'z']], ['name' => ['first' => 'ab', 'middle' => 'z']], []],
    ],
    'exclude rules' => [
        ['kind' => 'required|in:a,b', 'extra' => 'exclude_if:kind,a|required|string', 'count' => 'exclude_unless:kind,b|integer'],
        [['kind' => 'a', 'extra' => 1, 'count' => 'z'], ['kind' => 'b', 'count' => 3], ['kind' => 'b', 'extra' => 'e', 'count' => 'z']],
    ],
    'sometimes and bail' => [
        ['a' => 'sometimes|required|integer', 'b' => 'bail|integer|min:5'],
        [[], ['a' => null, 'b' => 'x'], ['a' => 1, 'b' => 2], ['b' => 9]],
    ],
    'conditional rules' => [
        ['slug' => [Rule::requiredIf(fn (): bool => true), Rule::unless(false, ['alpha_dash', 'max:6']), Rule::when(true, [Rule::in(['draft', 'live-post'])])]],
        [[], ['slug' => 'draft'], ['slug' => 'a b'], ['slug' => 'live-post']],
    ],
    'rule objects in a fluent chain' => [
        ['kind' => FluentRule::string()->required()->rule(Rule::in(['a', 'b']))->rule(['max', 1]), 'day' => FluentRule::field()->rule(['date_format', 'd-m-Y'])],
        [[], ['kind' => 'c', 'day' => 'x'], ['kind' => 'ab', 'day' => '01-02-2024'], ['kind' => 'a', 'other' => 1]],
    ],
    'string parent with a dotted child' => [
        ['opts' => 'required|array', 'opts.k' => 'required|string'],
        [[], ['opts' => ['k' => 'a', 'other' => 1]], ['opts' => ['other' => 1]], ['opts' => 'x']],
    ],
    'conditional rules with an implicit or exclude branch' => [
        ['a' => [Rule::when(true, ['required', 'integer'])], 'b' => [Rule::unless(false, 'exclude'), 'integer'], 'c' => ['nullable', Rule::when(false, 'required', 'sometimes|string')]],
        [[], ['a' => 'x', 'b' => 'y', 'c' => 1], ['a' => 1, 'b' => 2, 'c' => 'z']],
    ],
    'email and date factories' => [
        ['email' => FluentRule::email(defaults: false)->required(), 'day' => FluentRule::date()->required()->format('d-m-Y')->afterOrEqual('01-01-2024')->beforeOrEqual('31-12-2024')],
        [[], ['email' => ' a@b.co', 'day' => '2024-05-01'], ['email' => 'a@b.co', 'day' => '01-05-2023'], ['email' => 'a@b.co', 'day' => '01-05-2024', 'other' => 1]],
    ],
    'fluent dotted keys' => [
        ['name.first' => FluentRule::string()->required()->max(3), 'name.last' => FluentRule::string()],
        [[], ['name' => ['first' => 'abcd', 'last' => 2, 'middle' => 'z']], ['name' => ['first' => 'ab', 'middle' => 'z']], ['name' => 'x']],
    ],
    'string parent with a fluent child' => [
        ['opts' => 'required|array', 'opts.k' => FluentRule::string()->required()],
        [[], ['opts' => ['k' => 'a', 'other' => 1]], ['opts' => ['other' => 1]]],
    ],
    'fluent and string fields' => [
        ['b' => FluentRule::string()->required(), 'a' => FluentRule::integer()->required(), 'c' => 'required', 'd' => ['nullable', 'string']],
        [[], ['b' => 1, 'a' => 'x', 'd' => 2], ['a' => 1, 'b' => 'x', 'c' => 1, 'other' => 2]],
    ],
    'fluent rules with field messages' => [
        ['title' => FluentRule::string()->required()->max(2), 'count' => FluentRule::integer()->required()->min(7)],
        [[], ['title' => 'abc', 'count' => 1], ['title' => 'a', 'count' => 9]],
        ['title.required' => 'Add a title.', 'title.max' => 'Shorter.', 'count.min' => 'More.', 'required' => 'Fill it.'],
    ],
    'fluent rules with wildcard messages' => [
        ['title' => FluentRule::string()->required()->max(2), 'count' => FluentRule::integer()->required()->min(7)],
        [[], ['title' => 'abc', 'count' => 1], ['title' => 'a', 'count' => 9]],
        ['title.*' => 'Fix the title.', 'count.*' => 'Fix the count.'],
    ],
    'fluent rules with an inline message' => [
        ['title' => FluentRule::string()->label('heading')->required(message: 'Add a title.')->max(2, message: 'Shorter.')],
        [[], ['title' => 'abc'], ['title' => 'a']],
    ],
    'conditional rules with a closure condition' => [
        ['a' => [Rule::when(fn (): bool => true, ['required', 'integer'])], 'b' => [Rule::unless(fn (): bool => false, ['integer'])]],
        [[], ['a' => 'x', 'b' => 'y'], ['a' => 1, 'b' => 2]],
    ],
    'safe conditional rules in a fluent chain' => [
        [
            'slug' => FluentRule::field()->requiredIf(fn (): bool => true)->rule(Rule::unless(false, ['alpha_dash', 'max:6']))->rule(Rule::when(true, [Rule::in(['draft', 'live-post'])])),
            'name' => FluentRule::string()->bail()->required()->rule(Rule::when(true, 'min:3|max:5', 'max:1')),
            'count' => FluentRule::integer()->nullable()->rule(Rule::when(false, ['max:3'], [['min', 9]])),
            'note' => FluentRule::string()->rule(Rule::unless(true, 'max:2')),
        ],
        [[], ['slug' => 'draft', 'name' => 'ab', 'count' => 5, 'note' => 'abc'], ['slug' => 'a b', 'name' => 'abcdef', 'count' => null, 'note' => null], ['slug' => 'live-post', 'name' => 'abcd', 'count' => 12, 'note' => ''], ['slug' => null, 'name' => null, 'count' => 'x', 'note' => 5]],
    ],
    'closure rule' => [
        ['c' => ['required', function (string $attribute, mixed $value, callable $fail): void {
            if ($value === 'bad') {
                $fail('nope');
            }
        }]],
        [['c' => 'bad'], ['c' => 'ok'], []],
    ],
    'messages and attributes' => [
        ['email' => 'required|email', 'count' => 'integer'],
        [[], ['email' => 'x', 'count' => 'y']],
        ['email.required' => 'need it', 'count.*' => 'number'],
        ['email' => 'e-mail'],
    ],
    'rules that read other fields' => [
        ['pw' => 'required|confirmed|min:3', 'again' => 'same:pw', 'a' => 'required_with:b', 'b' => 'string', 'c' => 'prohibited_unless:b,x'],
        [['pw' => 'abc', 'pw_confirmation' => 'abc', 'again' => 'abc'], ['pw' => 'abc', 'pw_confirmation' => 'abd', 'b' => 'y', 'c' => 1], ['pw' => 'abc', 'pw_confirmation' => 'abc', 'b' => 'x', 'a' => 1, 'c' => 1]],
    ],
    'array without child rules' => [
        ['tags' => 'array', 'meta' => 'array'],
        [['tags' => ['a', 'b'], 'meta' => ['k' => 1]], ['tags' => 'x']],
    ],
]);

/*
 * A fluent rule that Laravel gets as an object validates itself, and that can
 * differ from RuleSet. The rule converts a chain only when its factory and
 * every method are in its parity lists, so each entry runs through both
 * engines here, on every factory that has the method.
 */
it('proves every fluent factory and method the rule accepts', function (): void {
    App::setLocale('en');

    $constants = (new ReflectionClass(ValidatorToRuleSetRector::class))->getConstants();
    /** @var list<string> $factories */
    $factories = $constants['PARITY_FLUENT_FACTORIES'];
    /** @var list<string> $methods */
    $methods = $constants['PARITY_FLUENT_METHODS'];
    /** @var array<string, list<string>> $exceptions */
    $exceptions = $constants['PARITY_FLUENT_EXCEPTIONS'];

    $arguments = [
        'requiredif' => [['other', 'a'], [true], [fn (): bool => true]],
        'requiredunless' => [['other', 'a'], [false]],
        'requiredwith' => [['other']],
        'requiredwithall' => [['other']],
        'requiredwithout' => [['other']],
        'requiredwithoutall' => [['other']],
        'prohibitedif' => [['other', 'a'], [true]],
        'prohibitedunless' => [['other', 'a']],
        'same' => [['other']],
        'different' => [['other']],
        'in' => [[['abc', '5', 5]]],
        'notin' => [[['abc', '5', 5]]],
        'rule' => [[['max', 2]], ['min:2'], [Rule::in(['abc', 5])], [function (string $attribute, mixed $value, callable $fail): void {
            if ($value === 'abc') {
                $fail('Not this value.');
            }
        }]],
        'label' => [['Field']],
        'min' => [[2]],
        'max' => [[2]],
        'between' => [[2, 4], ['2024-01-01', '2024-12-31']],
        'exactly' => [[3]],
        'regex' => [['/^a/']],
        'notregex' => [['/^a/']],
        'startswith' => [['a']],
        'endswith' => [['c']],
        'dateformat' => [['Y-m-d']],
        'digits' => [[1]],
        'digitsbetween' => [[1, 2]],
        'decimal' => [[1]],
        'multipleof' => [[5]],
        'format' => [['Y-m-d']],
        'after' => [['2024-05-15'], ['other']],
        'afterorequal' => [['2024-05-01']],
        'before' => [['2024-05-15'], ['other']],
        'beforeorequal' => [['2024-05-01']],
    ];

    $payloads = [
        [], ['field' => null], ['field' => ''], ['field' => 'abc'], ['field' => 5], ['field' => '5'], ['field' => 0], ['field' => true],
        ['field' => '1.5'], ['field' => -3], ['field' => 'ABC'], ['field' => ['a', 'b']], ['field' => ['k' => 1]], ['field' => []],
        ['field' => 'a@b.co', 'other' => 'x'], ['field' => 'yes', 'other' => 'a'], ['other' => 'a'],
        ['field' => '2024-05-01', 'other' => '2024-06-01'], ['field' => 'abc', 'field_confirmation' => 'abc'],
        ['field' => 'https://example.com'], ['field' => '127.0.0.1'], ['field' => '9b2d5f8e-1c3a-4e6f-8a7b-0d1e2f3a4b5c'],
    ];

    $outcome = static fn (callable $validate): string => (string) json_encode(validationOutcome($validate));
    $differences = [];
    $unproven = [];
    $provenOnAnyFactory = [];

    foreach ($factories as $factory) {
        $proven = [];
        $make = static fn (): object => $factory === 'email' ? FluentRule::email(defaults: false) : FluentRule::{$factory}();
        $chains = ["{$factory}()" => $make];

        foreach ($methods as $method) {
            if (! method_exists($make(), $method) || in_array($method, $exceptions[$factory] ?? [], true)) {
                continue;
            }

            foreach ($arguments[$method] ?? [[]] as $index => $methodArguments) {
                $chain = static fn (): object => $make()->{$method}(...$methodArguments);

                try {
                    $chain();
                } catch (TypeError) {
                    // These arguments are for the method of another factory.
                    continue;
                }

                $proven[$method] = true;
                $provenOnAnyFactory[$method] = true;
                $chains["{$factory}()->{$method}() #{$index}"] = $chain;
            }

            if (! isset($proven[$method])) {
                $unproven[] = "{$factory}()->{$method}()";
            }
        }

        // The guard accepts any combination of the methods, so each chain also runs behind a companion.
        $companions = [
            'required' => static fn (object $rule): object => $rule->required(),
            'nullable' => static fn (object $rule): object => $rule->nullable(),
            'sometimes' => static fn (object $rule): object => $rule->sometimes(),
            'bail' => static fn (object $rule): object => $rule->bail(),
        ];

        if (! in_array('rule', $exceptions[$factory] ?? [], true)) {
            $companions['rule'] = static fn (object $rule): object => $rule->rule(static function (string $attribute, mixed $value, callable $fail): void {
                if ($value === 'abc' || $value === 5) {
                    $fail('Not this value.');
                }
            });
        }

        foreach ($chains as $name => $chain) {
            foreach ($companions as $companion => $add) {
                $chains["{$name} + {$companion}"] = static fn (): object => $add($chain());
            }
        }

        foreach ($chains as $name => $chain) {
            foreach ($payloads as $payload) {
                $native = $outcome(fn (): array => Validator::make($payload, ['field' => $chain()])->validate());
                $ruleSet = $outcome(fn (): array => RuleSet::from(['field' => $chain()])->validate($payload));

                if ($native !== $ruleSet) {
                    $differences[] = $name . ' ' . json_encode($payload) . ' validator: ' . $native . ' RuleSet: ' . $ruleSet;

                    break;
                }
            }
        }
    }

    expect($differences)->toBe([])
        ->and($unproven)->toBe([])
        ->and(array_values(array_diff($methods, array_keys($provenOnAnyFactory))))->toBe([]);
});

it('keeps a leading zero valid when the converters meet digits without integer', function (string $source, object $converted, bool $passes): void {
    foreach (['0123', '1234', '12a4', '123'] as $value) {
        $before = Validator::make(['code' => $value], ['code' => $source])->passes();

        expect(Validator::make(['code' => $value], ['code' => $converted])->passes())->toBe($before)
            ->and(RuleSet::from(['code' => $converted])->check(['code' => $value])->passes())->toBe($before);
    }

    expect(Validator::make(['code' => '0123'], ['code' => $source])->passes())->toBe($passes);
})->with([
    'numeric digits' => ['numeric|digits:4', fn (): object => FluentRule::numeric()->rule('digits:4'), true],
    'numeric digits between' => ['numeric|digits_between:2,4', fn (): object => FluentRule::numeric()->rule('digits_between:2,4'), true],
    'string digits' => ['string|digits:4', fn (): object => FluentRule::string()->rule('digits:4'), true],
    'integer digits' => ['integer|digits:4', fn (): object => FluentRule::integer()->digits(4), false],
]);
