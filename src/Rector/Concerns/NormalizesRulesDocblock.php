<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use PhpParser\Comment\Doc;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\ParserException;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

/**
 * Normalizes a stale narrow `@return` docblock on a mutated `rules()` method.
 *
 * Context: when any body-mutation rector rewrites the array returned by
 * `rules()`, the method's pre-existing `@return` annotation may no longer
 * match the new body's inferred type. A consumer ran 0.4.14 across a production
 * app and found 5 files with annotations like `@return array<string, StringRule>`
 * on methods whose rector-produced body now returned `array<string, ArrayRule>`
 * (because `GroupWildcardRulesToEachRector` folded wildcards into an
 * `array()->children(...)` chain, changing the terminal Rule subclass).
 * PHPStan correctly flagged every one as a type-lie.
 *
 * The fix: on mutation, if the method's existing `@return` docblock references
 * any known FluentRule-family concrete type (e.g. `StringRule`, `ArrayRule`),
 * replace the whole annotation with the standard union the fresh-emit path
 * uses — `array<string, ValidationRule|string|array<mixed>>`. The union is
 * wide enough to cover every shape any rector in this package emits, narrow
 * enough to not trip `rector/type-perfect` or `tomasvotruba/type-coverage`'s
 * "too broad, narrow your type" fixers. See the 0.4.14 changelog for the
 * rationale behind the exact union chosen.
 *
 * An annotation whose values can only be scalars or arrays (for example
 * `array<string, list<string>>`, written for string and array-tuple rules)
 * is stale for the same reason: the converted body now holds rule objects.
 *
 * Other docblocks are left alone — the user may have written
 * `@return array<string, mixed>` or a custom supertype that's still correct
 * post-mutation.
 *
 * @internal
 */
trait NormalizesRulesDocblock
{
    use ReplacesDocComment;
    use ResolvesDocblockClassReference;

    /**
     * Type keywords whose values are scalars or arrays, never objects. A
     * rules-array value typed only with these cannot hold a rule object,
     * so the annotation is false once a rule converts to a FluentRule chain.
     * Lowercase. `callable`, `iterable`, `object` and `mixed` are not here:
     * each one admits an object.
     *
     * @var list<string>
     */
    private const array NON_OBJECT_TYPE_KEYWORDS = [
        'string', 'non-empty-string', 'non-falsy-string', 'truthy-string', 'literal-string',
        'non-empty-literal-string', 'lowercase-string', 'uppercase-string', 'numeric-string',
        'class-string', 'interface-string', 'trait-string', 'enum-string', 'callable-string',
        'int', 'integer', 'positive-int', 'negative-int', 'non-positive-int', 'non-negative-int',
        'non-zero-int', 'float', 'double', 'bool', 'boolean', 'true', 'false', 'null',
        'array-key', 'scalar', 'numeric',
        'array', 'list', 'non-empty-array', 'non-empty-list',
    ];

    /**
     * Short-name FluentRule-family types that signal a stale annotation.
     * These are the concrete classes `FluentRule::...()` factories return.
     * Matched as whole words (word boundaries) so an unrelated `Rule`
     * reference doesn't trigger replacement.
     *
     * @var list<string>
     */
    private const array FLUENT_RULE_TYPE_SHORTNAMES = [
        'FluentRule',
        'StringRule',
        'NumericRule',
        'IntegerRule',
        'ArrayRule',
        'BooleanRule',
        'DateRule',
        'EmailRule',
        'FieldRule',
        'FileRule',
        'ImageRule',
        'UrlRule',
        'UuidRule',
        'UlidRule',
        'IpRule',
        'JsonRule',
        'PasswordRule',
        'MimesRule',
        'ProhibitedRule',
    ];

    protected const string STANDARD_RULES_ANNOTATION_BODY = 'array<string, ValidationRule|string|array<mixed>>';

    /**
     * Legacy FQN-form of the standard rules annotation body, emitted by
     * pre-0.20.2 rector runs. Kept here as a recognized "already-narrowed"
     * shape so re-runs over consumer codebases that still have the FQN
     * form leave it alone (passive idempotency, not active migration).
     * Pint's `fully_qualified_strict_types` cleans up the FQN form on
     * consumer-side over time.
     *
     * Removal slated for 2.0 (tracked since 0.22.0), alongside the
     * magic-constant config deprecation cycle. By 2.0 the FQN form will
     * have had four+ minor cycles to be cleaned up by re-running the rector
     * on consumer codebases (each rewrites to the short-name form); behavior
     * is preserved through 1.x. Not tagged `@deprecated`: this trait is
     * `@internal` so the value is not a consumer-facing API, and the branch
     * is referenced internally below — an internal `@deprecated` self-use
     * only trips phpstan's deprecation rule for no downstream benefit.
     */
    protected const string LEGACY_FQN_STANDARD_RULES_ANNOTATION_BODY = 'array<string, \\Illuminate\\Contracts\\Validation\\ValidationRule|string|array<mixed>>';

    /**
     * FQN of the validation contract that the standard rules annotation body
     * references. Consuming rectors must register this as a use import via
     * `queueValidationRuleUseImport()` whenever the trait emits the standard
     * body — without it, the short-name form in the docblock would be an
     * unresolved type reference for consumers who don't run Pint.
     *
     * String-referenced (not `::class`) so the trait file doesn't load the
     * contract class at static-analysis time.
     */
    protected const string VALIDATION_RULE_CONTRACT_FQN = ValidationRule::class;

    /**
     * Matches a full `@return` tag — including continuation lines that belong
     * to the same tag. A PHPDoc tag's content ends at the next `@<tag>` line,
     * a blank `*`-only separator line, or the docblock terminator. Without
     * accounting for continuations, a multi-line annotation would only be
     * partially rewritten, leaving dangling continuation lines behind. Without
     * the blank-line stop, a trailing blank `*` separator (visual gap before
     * the next tag) would be consumed by the body capture and lost on
     * replacement — surfaced by a consumer dogfood run (2026-04-26): `@return`
     * followed by a blank `*` line followed by another PHPDoc tag (e.g.
     * `@phpstan-*` annotations, `@param`) had its separator eaten by the
     * rewrite.
     *
     * Continuation negative lookahead `(?!\s*@|\s*\/|\s*$)` rejects:
     *   - `* @<tag>` (next PHPDoc tag)
     *   - `* /` (docblock terminator)
     *   - `*` followed by only whitespace / EOL (visual separator)
     *
     * The tag must start a docblock line (after `/**` or a leading `*`).
     * An `@return` mentioned inside prose is not a tag, and rewriting it
     * would leave the real tag stale. `\K` drops that line prefix from the
     * match, so a replacement keeps it.
     *
     * Capture groups:
     * - Group 1: the `@return` token (kept verbatim in the replacement).
     * - Group 2: the annotation body we test for staleness and overwrite.
     */
    protected const string RETURN_TAG_PATTERN = '/(?:^|\n)[ \t]*(?:\/\*\*|\*)[ \t]*\K(@return)\s+((?:(?:(?!\s*\*\/)[^\r\n])*(?:\n[ \t]*\*(?![ \t]*\r?\n|\s*@|\s*\/)(?:(?!\s*\*\/)[^\r\n])*)*))/';

    /**
     * Normalize the rules() method's `@return` annotation when it references a
     * stale FluentRule-family type. No-op when the method has no doc comment,
     * no `@return` tag, or an annotation body that doesn't reference a known
     * FluentRule-family type.
     *
     * Staleness is evaluated only against the `@return` annotation body — not
     * the whole docblock text — so a broad `@return array<string, mixed>`
     * paired with prose elsewhere in the docblock that mentions `StringRule`
     * (e.g. a description sentence or an unrelated tag) is preserved.
     */
    /**
     * Hook implemented by each consuming rector to register the
     * `Illuminate\Contracts\Validation\ValidationRule` use import when
     * the trait emits the (short-name) standard rules annotation body.
     * Without this, consumer files would have unresolved short-name
     * references unless they happened to import the contract already.
     *
     * Each rector implements via either the FileNode pending-imports
     * queue or `ManagesNamespaceImports::ensureUseImportInNamespace`,
     * depending on which infrastructure the rector already uses for
     * import management.
     */
    abstract protected function queueValidationRuleUseImport(): void;

    private function normalizeRulesDocblockIfStale(ClassMethod $method): bool
    {
        $doc = $method->getDocComment();

        if (! $doc instanceof Doc) {
            return false;
        }

        $text = $doc->getText();

        if (preg_match(self::RETURN_TAG_PATTERN, $text, $matches) !== 1) {
            return false;
        }

        if (! $this->annotationReferencesFluentRuleType($matches[2])
            && ! $this->annotationValueTypeCannotHoldRuleObject($matches[2])) {
            return false;
        }

        $useShortName = $this->canReferenceByShortName(self::VALIDATION_RULE_CONTRACT_FQN);

        $replacement = (string) preg_replace(
            self::RETURN_TAG_PATTERN,
            '$1 ' . addcslashes($useShortName ? self::STANDARD_RULES_ANNOTATION_BODY : self::LEGACY_FQN_STANDARD_RULES_ANNOTATION_BODY, '\\$'),
            $text,
            1,
        );

        if ($replacement === $text) {
            return false;
        }

        $this->replaceDocComment($method, $replacement);

        if ($useShortName) {
            $this->queueValidationRuleUseImport();
        }

        return true;
    }

    /**
     * True when the annotation types the rules array with values that are
     * only scalars or arrays, for example `array<string, list<string>>` or
     * `array<string, string|array<mixed>>`. That shape is correct for
     * string and array-tuple rules, but it is false once a rule in the body
     * converts to a FluentRule chain (an object).
     *
     * Accepted outer shapes: `array<V>`, `array<string, V>`,
     * `non-empty-array` of either, and `V[]`. The replacement declares string
     * keys, so int-keyed shapes (`list<V>`, `array<int, V>`) are not
     * accepted. Any other shape, a body that does not parse, or a non-prose
     * suffix returns false, so the annotation stays as it is.
     */
    private function annotationValueTypeCannotHoldRuleObject(string $annotation): bool
    {
        $body = (string) preg_replace('/\s*\n[ \t]*\*\s*/', ' ', $annotation);
        $body = trim((string) preg_replace('/^\s*\*\s*/', '', $body));

        $type = $this->parseAnnotationType($body);

        if ($type instanceof ArrayTypeNode) {
            return $this->typeCannotHoldObject($type->type);
        }

        if (! $type instanceof GenericTypeNode
            || ! $this->genericBaseIs($type, ['array', 'non-empty-array'])) {
            return false;
        }

        if (count($type->genericTypes) === 2) {
            [$keyType, $valueType] = $type->genericTypes;

            return $keyType instanceof IdentifierTypeNode
                && in_array(strtolower($keyType->name), ['string', 'non-empty-string'], true)
                && $this->typeCannotHoldObject($valueType);
        }

        return count($type->genericTypes) === 1 && $this->typeCannotHoldObject($type->genericTypes[0]);
    }

    /**
     * Parses the type at the start of an annotation body. Returns null when
     * the body does not parse, or when the text after the type is not plain
     * prose (the same rule `remainderIsProseOnly()` applies).
     */
    private function parseAnnotationType(string $body): ?TypeNode
    {
        if ($body === '') {
            return null;
        }

        $config = new ParserConfig([]);
        $tokens = new TokenIterator((new Lexer($config))->tokenize($body));

        try {
            $type = (new TypeParser($config, new ConstExprParser($config)))->parse($tokens);
        } catch (ParserException) {
            return null;
        }

        $remainder = substr($body, $tokens->currentTokenOffset());

        if ($remainder !== '' && ! $this->remainderIsProseOnly(' ' . ltrim($remainder))) {
            return null;
        }

        return $type;
    }

    private function typeCannotHoldObject(TypeNode $type): bool
    {
        if ($type instanceof IdentifierTypeNode) {
            return in_array(strtolower($type->name), self::NON_OBJECT_TYPE_KEYWORDS, true);
        }

        if ($type instanceof GenericTypeNode) {
            return $this->genericBaseIs($type, self::NON_OBJECT_TYPE_KEYWORDS);
        }

        if ($type instanceof ArrayTypeNode || $type instanceof ArrayShapeNode) {
            return true;
        }

        // A literal is a scalar or an array. A class constant fetch can be
        // an enum case, which is an object.
        if ($type instanceof ConstTypeNode) {
            return ! $type->constExpr instanceof ConstFetchNode;
        }

        if ($type instanceof NullableTypeNode) {
            return $this->typeCannotHoldObject($type->type);
        }

        if ($type instanceof UnionTypeNode) {
            foreach ($type->types as $member) {
                if (! $this->typeCannotHoldObject($member)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * A generic base can also be a class-like `NameNode` (newer
     * phpdoc-parser); that is never one of the type keywords checked here.
     *
     * @param  list<string>  $keywords  lowercase
     */
    private function genericBaseIs(GenericTypeNode $type, array $keywords): bool
    {
        return $type->type instanceof IdentifierTypeNode
            && in_array(strtolower($type->type->name), $keywords, true);
    }

    private function annotationReferencesFluentRuleType(string $annotation): bool
    {
        foreach (self::FLUENT_RULE_TYPE_SHORTNAMES as $typeName) {
            if (preg_match('/\b' . preg_quote($typeName, '/') . '\b/', $annotation) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Decides whether an extracted `@return` annotation body is the canonical
     * wide-union (optionally followed by pure-prose description) that the
     * `rules()` polish pass is allowed to narrow, or a user-customized type
     * that must be left alone.
     *
     * Accepts:
     *   - body exactly equal to `STANDARD_RULES_ANNOTATION_BODY`
     *   - body starting with `STANDARD_RULES_ANNOTATION_BODY` followed only by
     *     whitespace and plain-text prose (letters, digits, space, basic
     *     punctuation)
     *
     * Rejects any remainder containing type-syntax characters `|`, `&`, `<`,
     * `>`, `(`, `)`, `[`, `]`, `@`, or a `\\`-prefixed FQN token. Guards
     * against silently narrowing user-widened types like
     * `array<string, \Illuminate\Contracts\Validation\ValidationRule|string|array<mixed>>|\Illuminate\Support\Collection`
     * whose leading segment matches the standard body but whose trailing
     * `|\Collection` is a genuine additive union the user authored. See spec
     * `update-rules-return-type-docblock-rector.md` §4 + Codex finding #3.
     *
     * Input should already be whitespace-trimmed and have PHPDoc continuation
     * lines concatenated into a single string — the continuation-handling
     * matching is the caller's responsibility (use `RETURN_TAG_PATTERN`).
     */
    private function annotationBodyMatchesStandardUnionExactlyOrProse(string $body): bool
    {
        $body = trim($body);

        // 0.20.2: recognize BOTH the new short-name form AND the legacy
        // FQN form as "standard" so re-runs over consumer codebases that
        // still have the FQN form leave them alone (passive idempotency).
        // The first form to match wins; remainder check uses the matched
        // form's length.
        //
        // 0.22.0: the LEGACY_FQN_STANDARD_RULES_ANNOTATION_BODY branch is
        // slated for removal in 2.0 (see constant declaration); behavior
        // preserved through 1.x so consumer codebases mid-migration still
        // get passive idempotency.
        foreach ([self::STANDARD_RULES_ANNOTATION_BODY, self::LEGACY_FQN_STANDARD_RULES_ANNOTATION_BODY] as $standard) {
            if ($body === $standard) {
                return true;
            }

            if (! str_starts_with($body, $standard)) {
                continue;
            }

            $remainder = substr($body, strlen($standard));

            if ($remainder === '') {
                return true;
            }

            return $this->remainderIsProseOnly($remainder);
        }

        return false;
    }

    /**
     * Validates the trailing remainder after a standard-body prefix match.
     * Extracted from `annotationBodyMatchesStandardUnionExactlyOrProse` so
     * both standard-body forms (short-name + legacy FQN) can share the
     * remainder-validation logic.
     */
    private function remainderIsProseOnly(string $remainder): bool
    {

        return preg_match('/^\s+[A-Za-z][A-Za-z0-9 ,.\'\-]*$/', $remainder) === 1;
    }
}
