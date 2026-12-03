<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use Rector\Rector\AbstractRector;

/**
 * Builds the value of a nested child in a wildcard fold, such as `'rows'` in
 * `'meta.rows.*.name'`. Part of `GroupWildcardRulesToEachRector`, and relies on
 * its helpers.
 *
 * @internal
 *
 * @phpstan-require-extends AbstractRector
 */
trait FoldsNestedWildcardChildren
{
    /** Factories whose rule has `each()`: `list()` also returns an `ArrayRule`. */
    private const array EACH_FACTORIES = ['array', 'list'];

    private const array CHILDREN_FACTORIES = ['array', 'list', 'field'];

    /** Calls that set, or can set, the rules a later `each()` or `children()` replaces; lowercased. */
    private const array NESTED_RULE_SETTERS = ['each', 'addeachrule', 'mergeeachrules', 'children', 'addchildrule', 'mergechildrules', 'when', 'unless'];

    /**
     * Build a single nested child value that has sub-children (wildcard and/or fixed).
     *
     * @param  list<string>  $keys
     * @param  array<string, array{index: int, value: Expr}>  $entries
     * @param  list<int>  $consumed
     */
    private function buildNestedChildValue(array $keys, array $entries, string $directKey, array &$consumed, int $depth): ?Expr
    {
        $partitioned = $this->partitionSubChildren($keys, $directKey);
        $wildcardParentValue = $partitioned['subWildcardParent'] === null ? null : $entries[$partitioned['subWildcardParent']]['value'];
        $scalarEach = $partitioned['subWildcard'] === [] && $partitioned['subFixed'] === [] ? $wildcardParentValue : null;

        $childValue = $this->nestedChildSeed($entries, $directKey, $partitioned, $partitioned['subWildcard'] !== [] || $scalarEach instanceof Expr);

        if (! $childValue instanceof Expr || ! $this->nestedWildcardParentFolds($partitioned['subWildcardParent'], $wildcardParentValue, $scalarEach)) {
            return null;
        }

        if (isset($entries[$directKey])) {
            $consumed[] = $entries[$directKey]['index'];
        }

        if ($partitioned['subWildcardParent'] !== null) {
            $consumed[] = $entries[$partitioned['subWildcardParent']]['index'];
        }

        $eachItems = $this->buildNestedItems($partitioned['subWildcard'], $entries, $directKey . '.*', $consumed, $depth + 1);
        $childrenItems = $this->buildNestedItems($partitioned['subFixed'], $entries, $directKey, $consumed, $depth + 1);

        if ($eachItems === null || $childrenItems === null) {
            return null;
        }

        return $this->appendChainToParent($childValue, $eachItems, $childrenItems, $scalarEach, $directKey);
    }

    /**
     * The value the nested chain is appended to: the child's own rule, or a
     * synthesized `array()` (when it gets `each()`) or `field()` seed. Null when
     * the child's factory has no `each()` / `children()`.
     *
     * @param  array<string, array{index: int, value: Expr}>  $entries
     * @param  array{subWildcard: array<string, string>, subFixed: array<string, string>, subWildcardParent: ?string}  $partitioned
     */
    private function nestedChildSeed(array $entries, string $directKey, array $partitioned, bool $needsEach): ?Expr
    {
        if (! isset($entries[$directKey])) {
            return $this->buildFluentRuleFactoryCall(
                $needsEach ? 'array' : 'field',
                $this->schemaReceiverForKeys($this->partitionChildKeys($partitioned), $entries),
            );
        }

        $childValue = $this->normalizeArrayRuleParent($entries[$directKey]['value']);
        $factory = $this->chainRootFactoryName($childValue);

        if (in_array($factory, $needsEach ? self::EACH_FACTORIES : self::CHILDREN_FACTORIES, true)) {
            return $this->foldKeepsExistingChain($childValue, $directKey) ? $childValue : null;
        }

        $this->logGroupSkip(sprintf(
            "child '%s' is %s(), which has no %s() — cannot fold its nested keys",
            $directKey,
            $factory ?? 'unknown',
            $needsEach ? 'each' : 'children',
        ));

        return null;
    }

    /**
     * A nested `x.*` rule becomes `->each(<rule>)` when it is the only nested
     * key, and is absorbed when it repeats only presence modifiers. Any other
     * rule on it would be lost in the fold.
     */
    private function nestedWildcardParentFolds(?string $wildcardParentKey, ?Expr $wildcardParentValue, ?Expr $scalarEach): bool
    {
        if (! $wildcardParentValue instanceof Expr || $scalarEach instanceof Expr || $this->isRedundantWildcardParent($wildcardParentValue)) {
            return true;
        }

        $this->logGroupSkip(sprintf(
            "wildcard parent '%s' has type-specific rules that would be lost in grouping",
            $wildcardParentKey,
        ));

        return false;
    }

    /**
     * Fold one wildcard group, or leave the rules array and the import and
     * log state as they were when the group, or a nested child of it, bails.
     *
     * @param  array{parent: string, wildcardKeys: array<string, string>, fixedKeys: array<string, string>, wildcardParentKey: ?string}  $group
     * @param  array<string, array{index: int, value: Expr}>  $entries
     * @param  array<string, array{prefix: Expr, suffixKey: string}>  $concatEntries
     * @return array{parentIndex: ?int, parentValue: Expr, insertion: ?array{position: int, item: ArrayItem}, consumed: list<int>}|null
     */
    private function foldGroup(array $group, array $entries, array $concatEntries): ?array
    {
        $needsFluentRuleImport = $this->needsFluentRuleImport;
        $this->pendingUnboundedEachLogs = [];

        $result = $this->processGroup($group, $entries, $concatEntries);

        if ($result === null) {
            $this->needsFluentRuleImport = $needsFluentRuleImport;
            $this->pendingUnboundedEachLogs = [];

            return null;
        }

        $this->flushUnboundedEachLogs();

        return $result;
    }

    /**
     * `each()` and `children()` replace the rules an earlier call set, and
     * the two overlap on `*` keys, so the fold skips a chain that already sets
     * either. A `when()` or `unless()` callback can set them too.
     */
    private function foldKeepsExistingChain(?Expr $chain, string $key): bool
    {
        $current = $chain;

        while ($current instanceof MethodCall && $this->fluentFactoryName($current) === null) {
            $method = $current->name instanceof Identifier ? $current->name->toString() : '';

            if (in_array(strtolower($method), self::NESTED_RULE_SETTERS, true)) {
                $this->logGroupSkip(sprintf(
                    "'%s' already calls %s(), which can set nested rules — folding its wildcard keys could replace them",
                    $key,
                    $method,
                ));

                return false;
            }

            $current = $current->var;
        }

        return true;
    }

    /**
     * A wildcard rule adds nothing over its folded children only when its
     * factory adds no type: a bare `array()` or a `field()`. A typed root such
     * as `string()` or keyed `array([...])` is a rule the fold would lose.
     */
    private function isUntypedWildcardRoot(Expr $root): bool
    {
        $factory = $this->fluentRuleStaticFactoryName($root);

        return $factory === 'field' || ($factory === 'array' && $root instanceof StaticCall && $root->getArgs() === []);
    }
}
