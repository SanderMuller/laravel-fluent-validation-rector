<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblockPipeline;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

/**
 * The docblock narrow in a multi-rule run with `removeUnusedImports` on:
 * the import it queues must survive when an earlier rule parsed the
 * docblock first, and a body converted in the same run must not leave a
 * string-typed `@return` behind.
 */
final class UpdateRulesReturnTypeDocblockPipelineRectorTest extends AbstractRectorTestCase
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
        return __DIR__ . '/config/configured_pipeline.php';
    }
}
