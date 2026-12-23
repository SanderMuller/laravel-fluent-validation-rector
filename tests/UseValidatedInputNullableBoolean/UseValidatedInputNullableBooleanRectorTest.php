<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;
use SanderMuller\FluentValidation\ValidatedInput;

final class UseValidatedInputNullableBooleanRectorTest extends AbstractRectorTestCase
{
    #[DataProvider('provideData')]
    public function test(string $filePath): void
    {
        if (! method_exists(ValidatedInput::class, 'nullableBoolean')) {
            $this->markTestSkipped('Needs laravel-fluent-validation 1.58.0.');
        }

        $this->doTestFile($filePath);
    }

    #[DataProvider('provideDataWithoutAccessor')]
    public function test_it_does_nothing_when_the_installed_version_has_no_accessor(string $filePath): void
    {
        if (method_exists(ValidatedInput::class, 'nullableBoolean')) {
            $this->markTestSkipped('The installed laravel-fluent-validation has nullableBoolean().');
        }

        $this->doTestFile($filePath);
    }

    /** @return Iterator<array<string>> */
    public static function provideData(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/Fixture');
    }

    /** @return Iterator<array<string>> */
    public static function provideDataWithoutAccessor(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/FixtureWithoutAccessor');
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/configured_rule.php';
    }
}
