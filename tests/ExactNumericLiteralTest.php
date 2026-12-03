<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests;

use Iterator;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SanderMuller\FluentValidationRector\Internal\ExactNumericLiteral;

final class ExactNumericLiteralTest extends TestCase
{
    /**
     * @param  class-string|null  $expectedClass
     */
    #[DataProvider('provideTokens')]
    public function test_token_becomes_the_expected_literal(string $token, ?string $expectedClass, int|float|string|null $expectedValue): void
    {
        $literal = ExactNumericLiteral::fromToken($token);

        if ($expectedClass === null) {
            $this->assertNull($literal);

            return;
        }

        $this->assertInstanceOf($expectedClass, $literal);
        $this->assertSame($expectedValue, $literal->value);
    }

    /** @return Iterator<string, array{string, class-string|null, int|float|string|null}> */
    public static function provideTokens(): Iterator
    {
        yield 'integer' => ['255', Int_::class, 255];
        yield 'negative integer' => ['-3', Int_::class, -3];
        yield 'decimal' => ['0.01', Float_::class, 0.01];
        yield 'negative decimal' => ['-1.5', Float_::class, -1.5];
        yield 'leading zeros' => ['007', null, null];
        yield 'trailing zeros' => ['1.50', null, null];
        yield 'leading dot' => ['.5', null, null];
        yield 'file size shorthand' => ['2mb', String_::class, '2mb'];
        yield 'scientific notation' => ['1e3', String_::class, '1e3'];
        yield 'empty' => ['', String_::class, ''];
        yield 'integer overflow' => ['99999999999999999999', null, null];
        yield 'decimal that rounds when printed' => ['12345678901234.5', null, null];
        yield 'decimal that prints in scientific notation' => ['0.00000000000000000000001', null, null];
    }
}
