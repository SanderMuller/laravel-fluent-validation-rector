<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector;

use PhpParser\Node;
use PhpParser\Node\Expr\Ternary;
use PHPStan\Type\IntegerType;
use Rector\Rector\AbstractRector;
use SanderMuller\FluentValidationRector\Rector\Concerns\MatchesValidatedInputReads;
use SanderMuller\FluentValidationRector\Rector\Concerns\ShortCircuitsIrrelevantFiles;
use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableInteger\UseValidatedInputNullableIntegerRectorTest;
use Symplify\RuleDocGenerator\Contract\DocumentedRuleInterface;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Rewrites `$safe->filled('k') ? $safe->integer('k') : $fallback` to
 * `$safe->nullableInteger('k', $fallback)` when `$safe` is the package
 * `ValidatedInput`. `nullableInteger()` is that ternary, so the result is the
 * same for every value.
 *
 * Accepted conditions: `filled('k')`, and the inverted `! filled('k')` /
 * `isNotFilled('k')` with the branches swapped. The fallback must be typed
 * `int|null` and be safe to read eagerly: a literal, a constant or a certainly
 * defined variable. The ternary reads it only when the field is blank, the
 * call reads it every time.
 *
 * @see UseValidatedInputNullableIntegerRectorTest
 */
final class UseValidatedInputNullableIntegerRector extends AbstractRector implements DocumentedRuleInterface
{
    use MatchesValidatedInputReads;
    use ShortCircuitsIrrelevantFiles;

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            'Replace a filled() check around an integer() read with ValidatedInput::nullableInteger().',
            [
                new CodeSample(
                    <<<'CODE_SAMPLE'
$safe = $request->safe();

$rank = $safe->filled('rank') ? $safe->integer('rank') : null;
$limit = $safe->filled('limit') ? $safe->integer('limit') : 10;
CODE_SAMPLE,
                    <<<'CODE_SAMPLE'
$safe = $request->safe();

$rank = $safe->nullableInteger('rank');
$limit = $safe->nullableInteger('limit', 10);
CODE_SAMPLE,
                ),
            ],
        );
    }

    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [Ternary::class];
    }

    /**
     * @param  Ternary  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (! $this->currentFileContainsIgnoringCase('filled')) {
            return null;
        }

        return $this->refactorFilledRead($node, 'integer', 'nullableInteger', new IntegerType());
    }
}
