<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;

/**
 * Decides whether a `validator(...)` call resolves to Laravel's global
 * `validator()` helper.
 *
 * PHPStan's parser resolves every name it can before Rector sees the node:
 * a call in a file without a namespace, a qualified `Support\validator(...)`
 * and a `use function` import all arrive as FullyQualified names, so the
 * name itself says which function PHP calls.
 *
 * Only an unqualified call in a namespaced file stays unresolved, because PHP
 * decides at runtime: the namespaced function first, then the global
 * fallback. PHPStan's ReflectionProvider applies that fallback, so the call
 * converts only when the function it finds is the global `validator`. A
 * namespaced `validator()` that reflection can load (a userland shadow) keeps
 * the call as it is, and so does a call without a scope or a call that
 * reflection cannot resolve. A shadow that reflection cannot load is not
 * detected.
 *
 * @internal
 *
 * @phpstan-require-extends AbstractRector
 */
trait ResolvesGlobalValidatorHelper
{
    abstract protected function reflectionProvider(): ReflectionProvider;

    private function resolvesToGlobalValidatorHelper(FuncCall $node): bool
    {
        $name = $node->name;

        if (! $name instanceof Name || strcasecmp($name->getLast(), 'validator') !== 0) {
            return false;
        }

        if ($name->isFullyQualified()) {
            return strcasecmp($name->toString(), 'validator') === 0;
        }

        $scope = $node->getAttribute(AttributeKey::SCOPE);

        if (! $scope instanceof Scope || ! $this->reflectionProvider()->hasFunction($name, $scope)) {
            return false;
        }

        return strcasecmp($this->reflectionProvider()->getFunction($name, $scope)->getName(), 'validator') === 0;
    }
}
