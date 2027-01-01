<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\FluentValidationRector\Tests\Concerns\Support\NormalizesRulesDocblockHarness;

final class NormalizesRulesDocblockTest extends TestCase
{
    private NormalizesRulesDocblockHarness $harness;

    private const string STANDARD = 'array<string, \\' . ValidationRule::class . '|string|array<mixed>>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->harness = new NormalizesRulesDocblockHarness();
    }

    public function testAcceptsExactStandardBody(): void
    {
        $this->assertTrue(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(self::STANDARD)
        );
    }

    public function testAcceptsStandardBodyWithTrailingProse(): void
    {
        $this->assertTrue(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                self::STANDARD . ' List of rules keyed by field'
            )
        );
    }

    public function testAcceptsStandardBodyWithPunctuatedProse(): void
    {
        $this->assertTrue(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                self::STANDARD . " Indexed, space-separated, comma'd"
            )
        );
    }

    public function testRejectsUnionSuffix(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                self::STANDARD . ('|\\' . Collection::class)
            )
        );
    }

    public function testRejectsIntersectionSuffix(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                self::STANDARD . '&\\Countable'
            )
        );
    }

    public function testRejectsTrailingGenericBracket(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                self::STANDARD . '<int>'
            )
        );
    }

    public function testRejectsTrailingAtTag(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                self::STANDARD . ' @see Rules'
            )
        );
    }

    public function testRejectsUnrelatedAnnotation(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse(
                'array<string, \\' . ValidationRule::class . '>'
            )
        );
    }

    public function testRejectsPlainArray(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse('array')
        );
    }

    public function testTolerantOfLeadingOrTrailingWhitespaceOnEntireBody(): void
    {
        $this->assertTrue(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse('  ' . self::STANDARD . '  ')
        );
    }

    public function testRejectsEmptyString(): void
    {
        $this->assertFalse(
            $this->harness->annotationBodyMatchesStandardUnionExactlyOrProse('')
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideValueTypesThatCannotHoldARuleObject(): iterable
    {
        yield 'string list' => ['array<string, list<string>>'];
        yield 'plain string' => ['array<string, string>'];
        yield 'string or string list' => ['array<string, string|list<string>>'];
        yield 'nested mixed array' => ['array<string, array<mixed>>'];
        yield 'single generic argument' => ['array<string>'];
        yield 'shorthand array' => ['string[]'];
        yield 'array shape value' => ['array<string, array{0: string}>'];
        yield 'non-empty string-keyed array' => ['non-empty-array<string, string>'];
        yield 'nullable string' => ['array<string, ?string>'];
        yield 'string literal' => ["array<string, 'required'>"];
        yield 'trailing prose' => ['array<string, list<string>> Rules keyed by field'];
        yield 'wrapped continuation' => ["array<string,\n     *     list<string>>"];
    }

    #[DataProvider('provideValueTypesThatCannotHoldARuleObject')]
    public function testValueTypeCannotHoldRuleObject(string $annotation): void
    {
        $this->assertTrue($this->harness->annotationValueTypeCannotHoldRuleObject($annotation));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideValueTypesThatCanHoldARuleObject(): iterable
    {
        yield 'mixed value' => ['array<string, mixed>'];
        yield 'standard union' => ['array<string, ValidationRule|string|array<mixed>>'];
        yield 'object in union' => ['array<string, string|\\Stringable>'];
        yield 'callable value' => ['array<string, callable>'];
        yield 'class constant value' => ['array<string, Status::Active>'];
        yield 'bare array' => ['array'];
        yield 'array shape outer' => ['array{title: string}'];
        yield 'list outer' => ['list<string>'];
        yield 'int keys' => ['array<int, string>'];
        yield 'non-prose suffix' => ['array<string, string> <garbage>'];
        yield 'union suffix after space' => ['array<string, string> |\\Stringable'];
        yield 'not an array' => ['string'];
        yield 'collection' => ['Collection<string, string>'];
        yield 'unparseable' => ['array<string,'];
        yield 'empty' => [''];
    }

    #[DataProvider('provideValueTypesThatCanHoldARuleObject')]
    public function testValueTypeCanHoldRuleObject(string $annotation): void
    {
        $this->assertFalse($this->harness->annotationValueTypeCannotHoldRuleObject($annotation));
    }
}
