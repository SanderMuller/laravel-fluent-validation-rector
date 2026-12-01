<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use Closure;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use Rector\BetterPhpDocParser\PhpDocInfo\PhpDocInfoFactory;
use Rector\NodeTypeResolver\Node\AttributeKey;

/**
 * Replaces a node's docblock text and keeps Rector's parsed view of it in
 * sync.
 *
 * `setDocComment()` does not update the `PhpDocInfo` Rector caches on the
 * node and, by object id, in `PhpDocInfoFactory`. When another rule parsed
 * the docblock first, the unused-import post rector reads the old text and
 * removes the import queued for a name only the new docblock uses. A later
 * rule that edits the old `PhpDocInfo` would also print the old text back.
 *
 * Both caches are dropped, so the next lookup through either path parses
 * the new text. The factory exposes no way to drop one entry, so this edits
 * its private cache; `RectorInternalContractsTest` pins the property name.
 *
 * @internal
 */
trait ReplacesDocComment
{
    abstract protected function phpDocInfoFactory(): PhpDocInfoFactory;

    private function replaceDocComment(Node $node, string $text): void
    {
        $node->setDocComment(new Doc($text));
        $node->setAttribute(AttributeKey::PHP_DOC_INFO, null);

        $factory = $this->phpDocInfoFactory();
        $objectId = spl_object_id($node);

        // Bound to the factory's scope so the entry is removed in place,
        // without copying the whole cache.
        Closure::bind(function () use ($objectId): void {
            unset($this->phpDocInfosByObjectId[$objectId]);
        }, $factory, PhpDocInfoFactory::class)();

        $factory->createFromNode($node);
    }
}
