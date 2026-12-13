<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use Illuminate\Validation\ConditionalRules;
use Illuminate\Validation\NestedRules;
use Illuminate\Validation\Rule;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use Rector\Rector\AbstractRector;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentRule;

/**
 * Decides whether `RuleSet` and Laravel's validator give the same validated
 * data and the same errors for a rules array, for `ValidatorToRuleSetRector`.
 *
 * String and array rules validate the same in both, apart from a wildcard
 * key. A fluent rule that Laravel gets as an object validates itself, and
 * that differs from `RuleSet` in places: an `exclude` rule does not exclude,
 * `accepted()` passes on an absent field. So a fluent chain converts only
 * when every factory and method in it is in the lists below, and
 * `tests/Parity/ValidatorToRuleSetEngineTest.php` runs each entry through
 * both engines.
 *
 * @internal
 *
 * @phpstan-require-extends AbstractRector
 */
trait ProvesRuleSetEngineParity
{
    use ChecksConditionalRuleBranches;

    /** Methods that `RuleSet` calls on a rule object of any class, and that Laravel does not. */
    private const array RULE_SET_HOOKS = ['compiledRules', 'getChildRules', 'getLabel', 'getCustomMessages'];

    /**
     * Classes whose rules `RuleSet` can validate differently from Laravel's
     * validator. A fluent rule is one unless it is a proven literal chain.
     */
    private const array DIVERGENT_RULE_CLASSES = [FluentRuleContract::class, NestedRules::class, ConditionalRules::class];

    /** `FluentRule::` factories, lowercased, that validate the same as an object and in `RuleSet`. */
    private const array PARITY_FLUENT_FACTORIES = [
        'string', 'integer', 'numeric', 'boolean', 'email', 'date', 'datetime', 'array', 'field', 'url', 'uuid', 'ulid', 'ip',
    ];

    /** Methods of a fluent rule, lowercased, that validate the same as an object and in `RuleSet`. */
    private const array PARITY_FLUENT_METHODS = [
        'required', 'nullable', 'sometimes', 'bail', 'filled', 'present', 'prohibited', 'confirmed',
        'requiredif', 'requiredunless', 'requiredwith', 'requiredwithall', 'requiredwithout', 'requiredwithoutall',
        'prohibitedif', 'prohibitedunless', 'same', 'different', 'in', 'notin', 'rule', 'label',
        'min', 'max', 'between', 'exactly', 'regex', 'notregex', 'startswith', 'endswith',
        'alpha', 'alphadash', 'alphanumeric', 'ascii', 'lowercase', 'uppercase', 'json', 'url', 'uuid', 'ulid',
        'ip', 'ipv4', 'ipv6', 'hexcolor', 'macaddress', 'timezone', 'dateformat',
        'digits', 'digitsbetween', 'decimal', 'multipleof', 'positive', 'negative', 'nonnegative', 'nonpositive', 'strict',
        'format', 'after', 'afterorequal', 'before', 'beforeorequal', 'aftertoday', 'beforetoday',
        'future', 'past', 'todayorafter', 'todayorbefore', 'noworfuture', 'noworpast', 'list',
    ];

    /** Factory to the listed methods that differ on it: a closure rule on an array reports its error first. */
    private const array PARITY_FLUENT_EXCEPTIONS = ['array' => ['rule']];

    /**
     * Whether `RuleSet` and Laravel's validator give the same result for
     * these rules with these messages and attributes.
     */
    private function validatesLikeLaravel(Array_ $rules, ?Expr $messages, ?Expr $attributes): bool
    {
        $keys = [];
        $fluentKeys = [];

        foreach ($rules->items as $item) {
            if (! $item instanceof ArrayItem || $item->unpack || ! $item->key instanceof Expr) {
                return false;
            }

            $constantKeys = $this->getType($item->key)->getConstantStrings();

            if (count($constantKeys) !== 1 || str_contains($constantKeys[0]->getValue(), '*')) {
                return false;
            }

            $keys[] = $constantKeys[0]->getValue();

            if (! $this->isFluentRuleChain($item->value)) {
                if (! $this->isReadableRuleValue($item->value)) {
                    return false;
                }

                continue;
            }

            if (! $this->isProvenFluentRuleChain($item->value)) {
                return false;
            }

            $fluentKeys[] = $constantKeys[0]->getValue();
        }

        return $fluentKeys === [] || $this->fluentRulesValidateLikeLaravel($rules, $keys, $fluentKeys, $messages, $attributes);
    }

    /**
     * What differs only for a fluent rule that Laravel gets as an object:
     * it keeps every key of an array that has a rule for one of its keys, it
     * prefers its own label to the attributes, and it reads the messages in
     * another order.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $fluentKeys
     */
    private function fluentRulesValidateLikeLaravel(Array_ $rules, array $keys, array $fluentKeys, ?Expr $messages, ?Expr $attributes): bool
    {
        if ($attributes instanceof Expr) {
            return false;
        }

        foreach ($fluentKeys as $fluentKey) {
            foreach ($keys as $key) {
                if (str_starts_with($key, $fluentKey . '.')) {
                    return false;
                }
            }
        }

        // `RuleSet` shows a label in the messages of other fields too.
        if (count($keys) > 1 && $this->callsLabel($rules)) {
            return false;
        }

        if (! $messages instanceof Expr) {
            return true;
        }

        $hasInlineMessage = (new NodeFinder())->findFirst(
            $rules,
            fn (Node $node): bool => $node instanceof MethodCall && $this->passesInlineMessage($node),
        ) instanceof Node;

        return ! $hasInlineMessage && $this->hasOneKindOfMessageKey($messages);
    }

    private function callsLabel(Array_ $rules): bool
    {
        return (new NodeFinder())->findFirst(
            $rules,
            static fn (Node $node): bool => $node instanceof MethodCall && $node->name instanceof Identifier && $node->name->toLowerString() === 'label',
        ) instanceof Node;
    }

    /**
     * A second validation run can see other data than the first: Laravel
     * removes an excluded field from the data of the validator.
     */
    private function mayExcludeFields(Array_ $rules): bool
    {
        $namesExclude = (new NodeFinder())->findFirst(
            $rules,
            static fn (Node $node): bool => ($node instanceof String_ && stripos($node->value, 'exclude') !== false)
                || ($node instanceof Identifier && stripos($node->toString(), 'exclude') !== false),
        ) instanceof Node;

        if ($namesExclude) {
            return true;
        }

        foreach ($rules->items as $item) {
            $values = $item->value instanceof Array_ ? array_column($item->value->items, 'value') : [$item->value];

            foreach ($values as $value) {
                if ($value instanceof Expr && $this->mayHoldExcludeRule($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** A rule that is not written out: a string of unknown value, or an object of an exclude class. */
    private function mayHoldExcludeRule(Expr $value): bool
    {
        if ($value instanceof Scalar || $value instanceof Array_ || $value instanceof Closure || $value instanceof ArrowFunction) {
            return false;
        }

        $type = $this->getType($value);

        foreach ($type->getObjectClassReflections() as $class) {
            if (stripos($class->getName(), 'exclude') !== false) {
                return true;
            }
        }

        if ($type->isString()->no()) {
            return false;
        }

        $strings = $type->getConstantStrings();

        foreach ($strings as $string) {
            if (stripos($string->getValue(), 'exclude') !== false) {
                return true;
            }
        }

        return $strings === [];
    }

    /** Whether the call gives a `message` argument, by name or by position. */
    private function passesInlineMessage(MethodCall $call): bool
    {
        $positional = 0;

        foreach ($call->args as $arg) {
            if (! $arg instanceof Arg || $arg->unpack) {
                return true;
            }

            if ($arg->name instanceof Identifier) {
                if ($arg->name->toLowerString() === 'message') {
                    return true;
                }

                continue;
            }

            ++$positional;
        }

        if (! $call->name instanceof Identifier) {
            return true;
        }

        foreach ($this->getType($call->var)->getObjectClassReflections() as $class) {
            if (! $class->hasNativeMethod($call->name->toString())) {
                continue;
            }

            foreach ($class->getNativeMethod($call->name->toString())->getVariants() as $variant) {
                foreach ($variant->getParameters() as $position => $parameter) {
                    if ($parameter->getName() === 'message' && $positional > $position) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * A `field.rule` message beside a `field.*` message wins in `RuleSet`
     * and loses in the object. So the keys are all plain, or all `field.*`
     * for fields that do not contain each other.
     */
    private function hasOneKindOfMessageKey(Expr $messages): bool
    {
        if (! $messages instanceof Array_) {
            return false;
        }

        $fields = [];
        $plain = 0;

        foreach ($messages->items as $item) {
            if (! $item instanceof ArrayItem || $item->unpack || ! $item->key instanceof Expr) {
                return false;
            }

            $constantKeys = $this->getType($item->key)->getConstantStrings();

            if (count($constantKeys) !== 1) {
                return false;
            }

            $key = $constantKeys[0]->getValue();

            if (! str_contains($key, '*')) {
                ++$plain;

                continue;
            }

            // Only `field.*`: two wildcard keys that match one rule have another winner in each engine.
            if (! str_ends_with($key, '.*') || str_contains(substr($key, 0, -2), '*')) {
                return false;
            }

            $fields[] = substr($key, 0, -1);
        }

        foreach ($fields as $field) {
            foreach ($fields as $other) {
                if ($field !== $other && str_starts_with($other, $field)) {
                    return false;
                }
            }
        }

        return $plain === 0 || $fields === [];
    }

    /**
     * A rule value is readable when the rule can see what it holds: a
     * literal, a list of readable values, or an expression whose type is a
     * scalar or an object that is not a divergent rule. A variable that holds
     * an array or a fluent rule is not, and neither is a fluent chain in a
     * list: a chain is checked only as the whole value of a key.
     */
    private function isReadableRuleValue(Expr $expr): bool
    {
        if ($expr instanceof Scalar || $expr instanceof Closure || $expr instanceof ArrowFunction) {
            return true;
        }

        // A constant holds a scalar or an array. An enum case is an object.
        if ($expr instanceof ConstFetch || $expr instanceof ClassConstFetch) {
            return $this->getType($expr)->isObject()->no() || $this->hasNonDivergentType($expr);
        }

        if ($expr instanceof Concat) {
            return $this->isReadableRuleValue($expr->left) && $this->isReadableRuleValue($expr->right);
        }

        if ($expr instanceof Array_) {
            foreach ($expr->items as $item) {
                if (! $item instanceof ArrayItem || $item->unpack || ! $this->isReadableRuleValue($item->value)) {
                    return false;
                }
            }

            return true;
        }

        return ! $this->isFluentRuleChain($expr) && $this->hasNonDivergentType($expr);
    }

    private function isFluentRuleChain(Expr $expr): bool
    {
        while ($expr instanceof MethodCall) {
            $expr = $expr->var;
        }

        return $expr instanceof StaticCall
            && $expr->class instanceof Name
            && strcasecmp($expr->class->toString(), FluentRule::class) === 0;
    }

    /**
     * Every factory and method of the chain is in the parity lists. A value
     * that the chain gets through `->rule(...)` is a rule value too. A value
     * of an unknown type is accepted there: the chain already fixes the type
     * of the field, so only a value that is certainly a divergent rule is
     * refused. `Rule::when()` and `Rule::unless()` need safe branches: an
     * implicit rule in a branch does not run for an absent field when the
     * chain validates itself.
     */
    private function isProvenFluentRuleChain(Expr $chain): bool
    {
        $methods = [];

        while ($chain instanceof MethodCall) {
            if (! $chain->name instanceof Identifier || ! in_array($chain->name->toLowerString(), self::PARITY_FLUENT_METHODS, true)) {
                return false;
            }

            if ($chain->name->toLowerString() === 'rule' && ! $this->hasProvenRuleArguments($chain)) {
                return false;
            }

            $methods[] = $chain->name->toLowerString();
            $chain = $chain->var;
        }

        if (! $chain instanceof StaticCall || ! $chain->name instanceof Identifier) {
            return false;
        }

        $factory = $chain->name->toLowerString();

        if (! $this->hasProvenFactoryArguments($factory, $chain->args)) {
            return false;
        }

        return in_array($factory, self::PARITY_FLUENT_FACTORIES, true)
            && array_intersect($methods, self::PARITY_FLUENT_EXCEPTIONS[$factory] ?? []) === [];
    }

    /**
     * The parity test builds each factory without arguments, and `email()`
     * with `defaults: false`.
     *
     * @param  array<Node>  $args
     */
    private function hasProvenFactoryArguments(string $factory, array $args): bool
    {
        if ($factory !== 'email') {
            return $args === [];
        }

        $defaults = $args[0] ?? null;

        return count($args) === 1
            && $defaults instanceof Arg
            && $defaults->name instanceof Identifier
            && $defaults->name->toString() === 'defaults'
            && $defaults->value instanceof ConstFetch
            && $defaults->value->name->toLowerString() === 'false';
    }

    private function hasProvenRuleArguments(MethodCall $ruleCall): bool
    {
        foreach ($ruleCall->args as $arg) {
            if (! $arg instanceof Arg || $arg->unpack) {
                return false;
            }

            $rule = $arg->value;

            if ($rule instanceof StaticCall && $this->isConditionalRuleBuilder($rule)) {
                if (! $this->hasSafeConditionalBranches($rule)) {
                    return false;
                }

                continue;
            }

            // A string or tuple rule: an implicit or flow rule does not act in a chain that validates itself.
            if ($rule instanceof String_ || $rule instanceof Array_) {
                if (! $this->isSafeConditionalBranchItem($rule)) {
                    return false;
                }

                continue;
            }

            if ($this->isDivergentRule($rule) || ! $this->hasSafeRuleStrings($this->getType($rule))) {
                return false;
            }
        }

        return true;
    }

    /**
     * A string that is not a literal is safe only when PHPStan knows every
     * value it can have, also as one member of a union. An array that is not
     * a literal is never safe, and neither is a value of unknown type: it
     * can hold a string.
     */
    private function hasSafeRuleStrings(Type $type): bool
    {
        if ($type instanceof MixedType) {
            return false;
        }

        if ($type instanceof UnionType) {
            foreach ($type->getTypes() as $member) {
                if (! $this->hasSafeRuleStrings($member)) {
                    return false;
                }
            }

            return true;
        }

        if (! $type->isArray()->no()) {
            return false;
        }

        if ($type->isString()->no()) {
            return true;
        }

        $strings = $type->getConstantStrings();

        foreach ($strings as $string) {
            if (! $this->isSafeConditionalRuleString($string->getValue())) {
                return false;
            }
        }

        return $strings !== [];
    }

    private function isConditionalRuleBuilder(StaticCall $staticCall): bool
    {
        return $staticCall->class instanceof Name
            && $staticCall->name instanceof Identifier
            && strcasecmp($staticCall->class->toString(), Rule::class) === 0
            && in_array($staticCall->name->toLowerString(), ['when', 'unless'], true);
    }

    private function hasNonDivergentType(Expr $expr): bool
    {
        $type = $this->getType($expr);

        if ($type->isScalar()->yes() || $type->isNull()->yes()) {
            return true;
        }

        $classes = $type->getObjectClassReflections();

        if (! $type->isObject()->yes() || $classes === []) {
            return false;
        }

        // A class that is none of the divergent rules. An interface can hide one,
        // and `RuleSet` reads rules, child rules, a label and messages from any
        // object that has the method for it.
        // In a native rule list, `RuleSet` validates conditional rules like Laravel does.
        foreach ($classes as $class) {
            if ($class->isInterface() || $class->is(FluentRuleContract::class) || $class->is(NestedRules::class) || $this->hasRuleSetHook($class)) {
                return false;
            }
        }

        return true;
    }

    private function hasRuleSetHook(ClassReflection $class): bool
    {
        foreach (self::RULE_SET_HOOKS as $hook) {
            if ($class->hasMethod($hook)) {
                return true;
            }
        }

        return false;
    }

    private function isDivergentRule(Expr $expr): bool
    {
        $type = $this->getType($expr);

        foreach (self::DIVERGENT_RULE_CLASSES as $class) {
            if ((new ObjectType($class))->isSuperTypeOf($type)->yes()) {
                return true;
            }
        }

        foreach ($type->getObjectClassReflections() as $class) {
            if ($this->hasRuleSetHook($class)) {
                return true;
            }
        }

        return false;
    }
}
