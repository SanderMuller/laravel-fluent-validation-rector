<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use Rector\Rector\AbstractRector;

/**
 * Whether a FluentRule array chain limits how many items it accepts.
 * Expects the using class to also use `ResolvesFluentFactoryRoot` and
 * `LogsSkipReasons`, and to hold the class being refactored in `$currentClass`.
 *
 * @internal
 *
 * @phpstan-require-extends AbstractRector
 */
trait DetectsArrayUpperBound
{
    /**
     * The flat wildcard rules had no upper bound either, but only the each()
     * form is reported by the PHPStan rule `noUnboundedArrayEach`, so name the
     * key and the fix in the log rather than leave it to the next analysis.
     */
    private function logUnboundedEach(Expr $receiver, string $key): void
    {
        if (! $this->currentClass instanceof Class_ || $this->chainMayHaveUpperBound($receiver)) {
            return;
        }

        $this->logSkip(
            $this->currentClass,
            sprintf("folded '%s.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to '%s'", $key, $key),
            location: $receiver,
        );
    }

    /**
     * Mirrors what the PHPStan rule accepts as a bound. Anything it cannot
     * read statically (a non-literal `rule()` argument or keys argument)
     * counts as a bound, so the log only names chains that are certainly open.
     */
    private function chainMayHaveUpperBound(Expr $chain): bool
    {
        $current = $chain;

        while ($current instanceof MethodCall) {
            if ($this->fluentFactoryName($current) !== null) {
                break;
            }

            $method = $current->name instanceof Identifier ? strtolower($current->name->toString()) : null;

            if (in_array($method, ['max', 'between', 'exactly'], true)) {
                return true;
            }

            if ($method === 'rule' && $this->ruleArgMayBound($current)) {
                return true;
            }

            $current = $current->var;
        }

        $factory = $this->fluentFactoryName($current);

        if (! in_array($factory, ['array', 'list'], true)) {
            return true;
        }

        return $factory === 'array' && $current instanceof CallLike && $this->factoryHasKeysArg($current);
    }

    private function ruleArgMayBound(MethodCall $ruleCall): bool
    {
        $arg = $ruleCall->args[0] ?? null;

        if (! $arg instanceof Arg) {
            return true;
        }

        $value = $arg->value;

        if ($value instanceof Array_) {
            $first = $value->items[0] ?? null;
            $value = $first instanceof ArrayItem ? $first->value : null;
        }

        if (! $value instanceof String_) {
            // A rule object or a closure is never a size rule; a variable or a constant may be.
            return ! (! $value instanceof Expr || $value instanceof New_ || $value instanceof StaticCall || $value instanceof Closure || $value instanceof ArrowFunction);
        }

        $name = strtolower(explode(':', $value->value, 2)[0]);

        return in_array($name, ['max', 'size', 'between'], true);
    }

    private function factoryHasKeysArg(CallLike $factory): bool
    {
        foreach ($factory->getArgs() as $position => $arg) {
            $isKeys = $arg->name instanceof Identifier ? $arg->name->toString() === 'keys' : $position === 0;

            if ($isKeys) {
                return ! $arg->value instanceof ConstFetch || ! $this->isName($arg->value, 'null');
            }
        }

        return false;
    }
}
