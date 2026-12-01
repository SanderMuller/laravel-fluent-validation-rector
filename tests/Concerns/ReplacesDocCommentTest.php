<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\Concerns;

use PhpParser\Comment\Doc;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\Testing\PHPUnit\AbstractLazyTestCase;
use SanderMuller\FluentValidationRector\Tests\Concerns\Support\ReplacesDocCommentHarness;

final class ReplacesDocCommentTest extends AbstractLazyTestCase
{
    public function testBothLookupPathsSeeTheNewDocblockAfterAnEarlierParse(): void
    {
        $factory = $this->make(PhpDocInfoFactory::class);
        $method = new ClassMethod(new Identifier('rules'));
        $method->setDocComment(new Doc("/**\n * @return array<string, mixed>\n */"));

        $factory->createFromNodeOrEmpty($method);

        (new ReplacesDocCommentHarness($factory))->replace($method, "/**\n * @return array<string, FluentRuleContract>\n */");

        $this->assertSame('array<string, FluentRuleContract>', (string) $factory->createFromNode($method)?->getReturnTagValue()?->type);
        $this->assertSame('array<string, FluentRuleContract>', (string) $factory->createFromNodeOrEmpty($method)->getReturnTagValue()?->type);
    }
}
