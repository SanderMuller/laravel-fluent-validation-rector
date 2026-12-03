<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\PromoteFieldFactoryPasswordModifiers;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

final class PromoteFieldFactoryPasswordModifiersRectorTest extends AbstractRectorTestCase
{
    #[DataProvider('provideData')]
    public function test(string $filePath): void
    {
        $this->doTestFile($filePath);
    }

    /** @return Iterator<array<string>> */
    public static function provideData(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/Fixture');
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/../PromoteFieldFactory/config/configured_promote_field_factory.php';
    }
}
