<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use Rector\PhpParser\Node\FileNode;
use Rector\StaticTypeMapper\ValueObject\Type\AliasedObjectType;

/**
 * Decides whether a docblock can name a class by its short name, with a
 * queued `use` import, or must write the fully qualified name.
 *
 * Rector adds a queued import without checking for a short-name clash. When
 * the file already imports another class under the same name, or declares
 * one, the file gets two `use` statements for one name and PHP refuses to
 * load it. When the file imports the class under an alias, the short name
 * stays unresolved. Files with several namespaces always get the fully
 * qualified name.
 *
 * @internal
 */
trait ResolvesDocblockClassReference
{
    private function canReferenceByShortName(string $fqcn): bool
    {
        $fileNode = $this->getFile()->getFileNode();

        if (! $fileNode instanceof FileNode) {
            return true;
        }

        // Rector adds a queued import to the first namespace only, so a
        // method in a later namespace could not resolve the short name.
        if (count(array_filter($fileNode->stmts, static fn (Stmt $stmt): bool => $stmt instanceof Namespace_)) > 1) {
            return false;
        }

        $fqcn = ltrim($fqcn, '\\');
        $shortName = $this->lastNameSegment($fqcn);

        foreach ($this->fileImportsByLocalName($fileNode) as $localName => $importedName) {
            $sameClass = strcasecmp($importedName, $fqcn) === 0;
            $sameLocalName = strcasecmp($localName, $shortName) === 0;

            if ($sameClass !== $sameLocalName) {
                return false;
            }
        }

        foreach ($fileNode->getPendingImports()->getUseImports() as $pendingImport) {
            $importedName = $pendingImport instanceof AliasedObjectType
                ? $pendingImport->getFullyQualifiedName()
                : $pendingImport->getClassName();

            if (strcasecmp($pendingImport->getShortName(), $shortName) === 0 && strcasecmp($importedName, $fqcn) !== 0) {
                return false;
            }
        }

        foreach ($this->fileClassLikeNames($fileNode) as $declaredName) {
            if (strcasecmp($this->lastNameSegment($declaredName), $shortName) === 0
                && strcasecmp($declaredName, $fqcn) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Class imports in every namespace of the file, as local name => class.
     *
     * @return iterable<string, string>
     */
    private function fileImportsByLocalName(FileNode $fileNode): iterable
    {
        foreach ($this->fileLevelStmts($fileNode) as $stmt) {
            if ($stmt instanceof Use_ && $stmt->type === Use_::TYPE_NORMAL) {
                foreach ($stmt->uses as $useItem) {
                    yield $this->useLocalName($useItem->alias, $useItem->name->getLast()) => $useItem->name->toString();
                }
            }

            if ($stmt instanceof GroupUse && $stmt->type === Use_::TYPE_UNKNOWN) {
                foreach ($stmt->uses as $useItem) {
                    if ($useItem->type === Use_::TYPE_NORMAL) {
                        yield $this->useLocalName($useItem->alias, $useItem->name->getLast()) => $stmt->prefix->toString() . '\\' . $useItem->name->toString();
                    }
                }
            }
        }
    }

    /**
     * @return iterable<string>
     */
    private function fileClassLikeNames(FileNode $fileNode): iterable
    {
        foreach ($fileNode->stmts as $stmt) {
            $prefix = $stmt instanceof Namespace_ && $stmt->name instanceof Name ? $stmt->name->toString() . '\\' : '';

            foreach ($stmt instanceof Namespace_ ? $stmt->stmts : [$stmt] as $inner) {
                if ($inner instanceof ClassLike && $inner->name instanceof Identifier) {
                    yield $prefix . $inner->name->toString();
                }
            }
        }
    }

    /**
     * @return iterable<Stmt>
     */
    private function fileLevelStmts(FileNode $fileNode): iterable
    {
        foreach ($fileNode->stmts as $stmt) {
            if ($stmt instanceof Namespace_) {
                yield from $stmt->stmts;

                continue;
            }

            yield $stmt;
        }
    }

    private function useLocalName(?Identifier $alias, string $lastSegment): string
    {
        return $alias instanceof Identifier ? $alias->toString() : $lastSegment;
    }

    private function lastNameSegment(string $name): string
    {
        $separator = strrpos($name, '\\');

        return $separator === false ? $name : substr($name, $separator + 1);
    }
}
