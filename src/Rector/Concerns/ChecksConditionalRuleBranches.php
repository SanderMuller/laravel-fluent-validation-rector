<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use Illuminate\Validation\Rule;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use Rector\Rector\AbstractRector;

/**
 * Decides whether a `Rule::when()` or `Rule::unless()` call validates the
 * same inside a fluent chain as in a native rule array. It does not when a
 * branch holds an implicit or flow rule: a fluent rule that validates itself
 * skips that branch for an absent or null field.
 *
 * @internal
 *
 * @phpstan-require-extends AbstractRector
 */
trait ChecksConditionalRuleBranches
{
    /**
     * Rule names (normalized: lowercase, no `_` or `-`, before any `:`) that
     * make a `Rule::when` / `Rule::unless` branch unsafe to wrap: implicit
     * rules run on an absent or empty field, flow rules change whether the
     * others run, and `array` / `list` decide which nested keys a direct
     * validator's `validated()` keeps.
     *
     * @var list<string>
     */
    private const array CONDITIONAL_BRANCH_UNSAFE_RULE_PREFIXES = [
        'required',
        'present',
        'accepted',
        'declined',
        'missing',
        'prohibited',
        'exclude',
        'filled',
        'sometimes',
        'nullable',
        'bail',
        'array',
        'list',
    ];

    /** `Rule::` builders, lowercased, that a safe branch may hold. */
    private const array CONDITIONAL_BRANCH_RULE_BUILDERS = ['in', 'notin', 'unique', 'exists', 'enum', 'contains', 'doesntcontain'];

    /**
     * Whether a `Rule::when(<condition>, <rules>, <default>)` call is safe to
     * wrap in `->rule()`: positional arguments only, a condition PHPStan proves
     * is not callable (a callable condition runs at a different moment in the
     * fluent form), and both rule branches are literal strings, literal arrays
     * of strings, `['rule', ...]` tuples or `Rule::` passthrough calls, none of
     * them an unsafe rule.
     */
    private function hasSafeConditionalBranches(StaticCall $staticCall): bool
    {
        $count = count($staticCall->args);

        if (! $staticCall->name instanceof Identifier || $count < 2 || $count > 3) {
            return false;
        }

        foreach ($staticCall->args as $index => $arg) {
            if (! $arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return false;
            }

            if ($index === 0 && ! $this->getType($arg->value)->isCallable()->no()) {
                return false;
            }

            if ($index > 0 && ! $this->isSafeConditionalBranch($arg->value)) {
                return false;
            }
        }

        return true;
    }

    private function isSafeConditionalBranch(Expr $branch): bool
    {
        if ($branch instanceof String_) {
            return $this->isSafeConditionalRuleString($branch->value);
        }

        if (! $branch instanceof Array_) {
            return false;
        }

        foreach ($branch->items as $item) {
            if (! $item instanceof ArrayItem || $item->key instanceof Expr || $item->unpack || ! $this->isSafeConditionalBranchItem($item->value)) {
                return false;
            }
        }

        return true;
    }

    private function isSafeConditionalBranchItem(Expr $value): bool
    {
        if ($value instanceof String_) {
            return $this->isSafeConditionalRuleString($value->value);
        }

        if ($value instanceof Array_) {
            foreach ($value->items as $tupleItem) {
                if (! $tupleItem instanceof ArrayItem || $tupleItem->key instanceof Expr || $tupleItem->unpack) {
                    return false;
                }
            }

            $first = $value->items[0] ?? null;

            return $first instanceof ArrayItem && $first->value instanceof String_
                && $this->isSafeConditionalRuleString($first->value->value);
        }

        return $value instanceof StaticCall
            && $value->class instanceof Name
            && $value->name instanceof Identifier
            && $this->getName($value->class) === Rule::class
            && in_array($value->name->toLowerString(), self::CONDITIONAL_BRANCH_RULE_BUILDERS, true);
    }

    private function isSafeConditionalRuleString(string $rules): bool
    {
        foreach (explode('|', $rules) as $rule) {
            $name = $this->normalizedRuleName(explode(':', $rule, 2)[0]);

            if ($name === '') {
                return false;
            }

            foreach (self::CONDITIONAL_BRANCH_UNSAFE_RULE_PREFIXES as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Laravel reads `_required`, `required_if` and `RequiredIf` the same way (`Str::studly`). */
    private function normalizedRuleName(string $name): string
    {
        return strtolower(str_replace(['_', '-', ' '], '', trim($name)));
    }
}
