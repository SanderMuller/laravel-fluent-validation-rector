<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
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

        if ($needsEach ? $factory === 'array' : in_array($factory, ['array', 'field'], true)) {
            return $this->foldKeepsExistingChain($childValue, $directKey, $needsEach, $partitioned['subFixed'] !== []) ? $childValue : null;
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
     * @param  array{eachItems: list<ArrayItem>, childrenItems: list<ArrayItem>, eachScalar: ?Expr}  $collected
     */
    private function parentFoldKeepsExistingChain(?Expr $parentValue, string $parentKey, array $collected): bool
    {
        return ! $parentValue instanceof Expr || $this->foldKeepsExistingChain(
            $parentValue,
            $parentKey,
            $collected['eachItems'] !== [] || $collected['eachScalar'] instanceof Expr,
            $collected['childrenItems'] !== [],
        );
    }

    /**
     * `each()` and `children()` replace the rules of an earlier call, so a
     * chain that already has the one the fold adds would lose those rules.
     */
    private function foldKeepsExistingChain(Expr $chain, string $key, bool $addsEach, bool $addsChildren): bool
    {
        $current = $chain;

        while ($current instanceof MethodCall && $this->fluentFactoryName($current) === null) {
            $method = $current->name instanceof Identifier ? strtolower($current->name->toString()) : null;

            if (($method === 'each' && $addsEach) || ($method === 'children' && $addsChildren)) {
                $this->logGroupSkip(sprintf(
                    "'%s' already calls %s() — folding its wildcard keys would replace those rules",
                    $key,
                    $method,
                ));

                return false;
            }

            $current = $current->var;
        }

        return true;
    }
}
