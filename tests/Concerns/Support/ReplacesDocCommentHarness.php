<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\Concerns\Support;

use PhpParser\Node;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use SanderMuller\FluentValidationRector\Rector\Concerns\ReplacesDocComment;

final readonly class ReplacesDocCommentHarness
{
    use ReplacesDocComment;

    public function __construct(
        private PhpDocInfoFactory $phpDocInfoFactory,
    ) {}

    protected function phpDocInfoFactory(): PhpDocInfoFactory
    {
        return $this->phpDocInfoFactory;
    }

    public function replace(Node $node, string $text): void
    {
        $this->replaceDocComment($node, $text);
    }
}
