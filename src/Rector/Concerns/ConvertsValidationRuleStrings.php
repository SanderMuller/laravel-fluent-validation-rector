<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use FilesystemIterator;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeVisitor;
use PHPStan\Type\ObjectType;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\PhpParser\Node\FileNode;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidationRector\Internal\ExactNumericLiteral;
use SanderMuller\FluentValidationRector\Internal\UnsafeParentsCache;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Shared infrastructure for validation-to-FluentRule Rector rules.
 *
 * Provides context detection (FormRequest, $request->validate, Validator::make)
 * and modifier building (string → method call conversion).
 *
 * ─── Design notes: unsafe-parent detection (three layers) ────────────────
 *
 * When a child FormRequest calls `parent::rules()` and then manipulates the
 * result (`array_search`, `array_merge`, bracket assignment, `collect()->merge*()`),
 * converting the PARENT's `rules()` to return FluentRule objects breaks the
 * child: the array-manipulation functions expect plain arrays, not rule
 * objects. So we need to detect these relationships and skip the PARENT.
 *
 * The problem is non-local — the signal lives in the CHILD file, but the
 * decision applies to the PARENT file. Worse, Rector can run workers in
 * parallel (`--parallel`), so worker A may reach the parent before worker B
 * has seen the child. Three detection layers close this race:
 *
 * 1. **In-memory cache** (`$unsafeParentClasses`) — populated by
 *    `collectUnsafeParentClassesFromFile()` when we visit any file. Cheapest
 *    path; handles the common case where parent and child live in the same
 *    file or are visited in order by the same worker.
 *
 * 2. **Shared temp file** (`sys_get_temp_dir()/rector-fluent-unsafe-parents-{hash}.txt`,
 *    hash is xxh128 of `getcwd()`) — cross-worker communication via `flock()`.
 *    When layer 1 misses, each worker reads this file before deciding whether
 *    a parent is unsafe; when a worker detects a new unsafe child, it appends
 *    the parent FQCN here. Scoped per-project via the cwd hash to avoid
 *    collisions between concurrent Rector runs in different repos.
 *
 * 3. **Project-wide filesystem scan** (`scanProjectForUnsafeParents()`) —
 *    final fallback. When a worker is about to convert a non-final class and
 *    both earlier layers missed, it does a one-time `RecursiveDirectoryIterator`
 *    walk of the project root (excluding `vendor/`, `node_modules/`, hidden
 *    dirs), parsing each PHP file's `extends` + manipulation patterns and
 *    populating the unsafe set. Cached per worker via `$filesystemScanDone`
 *    so the cost amortizes across the remaining files in that worker's queue.
 *    This layer closes the race when the child lives in a non-adjacent
 *    directory subtree that the worker hasn't visited yet.
 *
 * Layer 3 is the expensive one (reads every PHP file in the project). But it
 * only runs once per worker, only when layers 1 and 2 miss, and only when the
 * current file is actually a conversion candidate. In practice the scan
 * completes in sub-second time for typical Laravel apps.
 *
 * @internal
 */
trait ConvertsValidationRuleStrings
{
    use LogsSkipReasons;

    use NonRulesMethodNames;

    use NormalizesRulesDocblock;

    /**
     * In-memory cache of parent class FQCNs that are unsafe to convert (subclass
     * calls parent::rules() with array manipulation). Populated from both file-level
     * AST scanning and the shared temp file (for cross-process parallel support).
     *
     * @var array<string, true>
     */
    private static array $unsafeParentClasses = [];

    /**
     * Captured offender details for unsafe parent classes — keyed by parent
     * FQCN, value is the (descendant FQCN, method name, matched op) the
     * detector flagged. Populated alongside `$unsafeParentClasses` from the
     * file-level AST scan; not persisted across processes (cross-process
     * unsafety propagates via the boolean set in the temp file, the
     * detail map is best-effort populated when the scan happens
     * in-process).
     *
     * @var array<string, array{descendant: string, method: string, op: string}>
     */
    private static array $unsafeParentDetails = [];

    /**
     * Method lookups by factory name, then method name.
     *
     * @var array<string, array<string, bool>>
     */
    private static array $ruleClassMethods = [];

    /** @var array<string, string> */
    private const array TYPE_MAP = [
        'email' => 'email',
        'string' => 'string',
        'numeric' => 'numeric',
        'integer' => 'integer',
        'boolean' => 'boolean',
        'bool' => 'boolean',
        'int' => 'integer',
        'array' => 'array',
        'date' => 'date',
        'file' => 'file',
        'image' => 'image',
        'url' => 'url',
        'uuid' => 'uuid',
        'ulid' => 'ulid',
        'ip' => 'ip',
        'password' => 'password',
        // 1.19.0 additions — direct factory shortcuts. When these
        // appear as the standalone token (`'ipv4'` rather than
        // `'string|ipv4'`), map straight to the factory; sibling-
        // token merging in `convertStringToFluentRule` handles the
        // `'string|ipv4'` → `FluentRule::ipv4()` promotion.
        'ipv4' => 'ipv4',
        'ipv6' => 'ipv6',
        'macAddress' => 'macAddress',
        'json' => 'json',
        'timezone' => 'timezone',
        'hexColor' => 'hexColor',
        'activeUrl' => 'activeUrl',
        'list' => 'list',
        'declined' => 'declined',
    ];

    /**
     * Tokens that promote a parent type to a more specific factory when
     * paired in the same rule string. `'string|ipv4'` becomes
     * `FluentRule::ipv4()` instead of `FluentRule::string()->ipv4()`,
     * so the converters emit the final factory form directly without
     * relying on `SimplifyFluentRuleRector` (which isn't part of the
     * default `ALL` set).
     *
     * Keyed by the parent type name; the value list enumerates the
     * promoting modifier names. Tokens listed here must also exist
     * in `TYPE_MAP` so the standalone case (token without parent
     * type) still produces the right factory.
     *
     * @var array<string, list<string>>
     */
    private const array TYPE_PROMOTING_MODIFIERS = [
        'string' => ['ipv4', 'ipv6', 'macAddress', 'json', 'timezone', 'hexColor', 'activeUrl'],
        'array' => ['list'],
    ];

    /** @var list<string> */
    private const array SIMPLE_MODIFIERS = [
        'required',
        'nullable',
        'sometimes',
        'filled',
        'present',
        'missing',
        'prohibited',
        'accepted',
        'declined',
        'confirmed',
        'bail',
        'distinct',
        'lowercase',
        'uppercase',
        'json',
        'timezone',
        'exclude',
        'alpha',
        'alphaDash',
        'alphaNumeric',
        'ascii',
        'activeUrl',
        'ipv4',
        'ipv6',
        'macAddress',
        'hexColor',
        'currentPassword',
        'list',
    ];

    /** @var list<string> */
    private const array NUMERIC_ARG_RULES = [
        'min',
        'max',
        'exactly',
        'digits',
        'multipleOf',
    ];

    /**
     * Rules whose `NumericRule` method takes `int|float`.
     *
     * @var list<string>
     */
    private const array FLOAT_ARG_NUMERIC_RULES = [
        'min',
        'max',
        'between',
        'multipleOf',
    ];

    /** @var list<string> */
    private const array TWO_NUMERIC_ARG_RULES = [
        'between',
        'digitsBetween',
    ];

    /** @var list<string> */
    private const array STRING_ARG_RULES = [
        'same',
        'different',
        'after',
        'before',
        'afterOrEqual',
        'beforeOrEqual',
        'greaterThan',
        'lessThan',
        'greaterThanOrEqualTo',
        'lessThanOrEqualTo',
        'inArray',
        'dateEquals',
    ];

    /**
     * Methods that exist on FieldRule (the untyped fallback).
     * When type resolves to 'field', only these modifiers are safe to chain.
     * Methods not in this list (e.g., min, max, accepted, alpha) require a typed builder.
     *
     * @var list<string>
     */
    private const array FIELD_SAFE_MODIFIERS = [
        'required',
        'nullable',
        'sometimes',
        'filled',
        'present',
        'missing',
        'prohibited',
        'confirmed',
        'bail',
        'exclude',
        'same',
        'different',
    ];

    /** @var list<string> */
    private const array COMMA_SEPARATED_ARGS_RULES = [
        'requiredIf',
        'requiredUnless',
        'requiredWith',
        'requiredWithAll',
        'requiredWithout',
        'requiredWithoutAll',
        'requiredIfAccepted',
        'requiredIfDeclined',
        'excludeIf',
        'excludeUnless',
        'excludeWith',
        'excludeWithout',
        'prohibitedIf',
        'prohibitedUnless',
        'prohibitedIfAccepted',
        'prohibitedIfDeclined',
        'prohibits',
        'missingIf',
        'missingUnless',
        'missingWith',
        'missingWithAll',
        'presentIf',
        'presentUnless',
        'presentWith',
        'presentWithAll',
    ];

    /**
     * Process any class with a rules() method — FormRequest, Livewire component,
     * or any subclass through intermediate base classes.
     *
     * Instead of checking the parent class name (which misses intermediate classes
     * like BaseFormRequest → PostAjaxRequest → FormRequest), we detect any class
     * that has a rules() method with array return type.
     */
    private function refactorFormRequest(ClassLike $classLike): ?ClassLike
    {
        if (! $classLike instanceof Class_) {
            return null;
        }

        // Pre-scan ALL classes in the current file for parent::rules() manipulation.
        // This ensures we detect unsafe parents even when the child appears after the
        // parent in the same file. Cross-file cases are handled by the static set
        // persisting across file processing.
        $this->collectUnsafeParentClassesFromFile();

        // Abstract classes are designed to be extended. Subclasses may use
        // collect(parent::rules())->mergeRecursive(...) which breaks when the
        // parent returns FluentRule objects instead of plain arrays.
        //
        // Gate on a LITERAL `rules()` method, not the broader
        // `hasRulesMethod()` (which also returns true on
        // `#[FluentRules]`-attributed siblings). Without this narrowing,
        // an abstract class with only an attributed helper (e.g.
        // `#[FluentRules] rulesWithoutPrefix()`) and no `rules()` method
        // would fire this guard and emit a misleading "Add #[FluentRules]
        // to the rules() method" log even though no rules() method exists
        // to attribute.
        //
        // Method-scoped opt-in. An attribute on a sibling method does not
        // lift this guard — the audit assertion is per-method. If any-method
        // attribution lifted the guard, an unrelated `#[FluentRules]` on
        // (e.g.) `rulesWithoutPrefix()` would silently unlock conversion of
        // the abstract `rules()` body, reopening the
        // `array_merge(parent::rules(), [...])` hazard. The attribute on
        // `rules()` itself is the user's audit assertion.
        if ($classLike->isAbstract() && $this->hasLiteralRulesMethod($classLike) && ! $this->rulesMethodCarriesFluentRulesAttribute($classLike)) {
            $this->logSkip($classLike, 'abstract class with rules() (subclasses may manipulate parent::rules() as plain arrays). Add #[FluentRules] to the rules() method itself to assert audit-safety and opt in.');

            return null;
        }

        // Skip classes whose subclasses manipulate parent::rules() with array
        // functions (array_search, array_merge, in_array, bracket assignment).
        //
        // Pre-emit gate suppresses the skip when it would be noise:
        // **No rules-bearing surface.** Filament Page subclasses, Livewire
        // wrapper components, and similar UI-scaffolding classes qualify
        // via Livewire ancestry but rarely declare validation rules. Pre-
        // 0.20.2 the unsafe-parent skip fired on every such class with an
        // array-manipulating descendant somewhere up the chain, generating
        // irreducible noise. If the class has nothing the rector would
        // convert anyway (no rules() / no #[FluentRules] / no auto-detect-
        // qualified rules-shaped method), suppress the skip — it's noise,
        // not actionable diagnostic. Surfaced via a consumer 0.20.1 dogfood:
        // several Filament-Page descendants of a shared admin-page base, none
        // with rules-bearing methods, all generating noise skips.
        //
        // NOTE: A `#[FluentRules]` audit-assertion bypass at this site was
        // considered (a consumer finding) but conflicts with the pinned
        // design in `skip_attributed_method_when_subclass_manipulates.php.inc`
        // where parent-safety explicitly wins over the per-method attribute.
        // The semantic distinction (audit-safety on the method body itself
        // vs. a "no descendant breaks" assertion) needs further peer
        // discussion before reversing. Deferred from 0.20.2.
        $className = $this->getName($classLike);

        if ($className !== null
            && $this->isUnsafeParentClass($className)
            && $this->hasRulesBearingSurface($classLike)) {
            $this->logSkip($classLike, $this->describeUnsafeParentSkip($className));

            return null;
        }

        $hasChanged = false;

        // Auto-detect of rules-shaped methods is only safe when a
        // strong class-wide signal qualifies the class (FormRequest /
        // fluent trait / Livewire). For attribute-only classes —
        // qualifying solely because one method carries `#[FluentRules]`
        // — restrict processing to literal `rules()` and the attributed
        // method itself, otherwise sibling helpers with a stray rule
        // token would be rewritten as rules. Codex 2026-04-26 catch.
        $allowsAutoDetect = $this->qualifiesForRulesProcessingClassWide($classLike);

        foreach ($classLike->getMethods() as $classMethod) {
            // Denylist always wins. A `#[FluentRules]` attribute on
            // `casts()`, `messages()`, etc. is a mistake — Layer-2
            // (`warnDenylistedAttributedMethods` above) emits the
            // warning; the conversion path must skip the body
            // regardless of the attribute.
            if ($this->isNonRulesMethodName($this->getName($classMethod))) {
                continue;
            }

            if (! $this->isName($classMethod, 'rules')
                && ! $this->hasFluentRulesAttribute($classMethod)
                && (! $allowsAutoDetect || ! $this->isRulesShapedMethod($classMethod))) {
                continue;
            }

            $methodChanged = false;

            $this->traverseNodesWithCallable($classMethod, function (Node $node) use (&$methodChanged): ?Return_ {
                if (! $node instanceof Return_ || ! $node->expr instanceof Array_) {
                    return null;
                }

                if ($this->processValidationRules($node->expr)) {
                    $methodChanged = true;

                    return $node;
                }

                return null;
            });

            if ($methodChanged) {
                $hasChanged = true;

                // Body mutation may have invalidated a narrow `@return` annotation
                // written against the pre-conversion rule shape. Normalize now,
                // before Pint touches the file — see NormalizesRulesDocblock for
                // the rationale and a consumer's 0.4.14 finding.
                $this->normalizeRulesDocblockIfStale($classMethod);
            }
        }

        return $hasChanged ? $classLike : null;
    }

    /** @var string|null Track which file was last pre-scanned to avoid redundant work */
    private static ?string $lastScannedFile = null;

    /**
     * Returns true when the class declares a method literally named
     * `rules` (case-insensitive per PHP method-name semantics).
     * Narrower than `hasRulesMethod()`, which also returns true for any
     * method carrying `#[FluentRules]` — that broader signal is the
     * right one for "is this class a rules-bearing candidate at all?",
     * but the abstract-with-rules safety guard cares specifically about
     * a literal `rules()` body whose subclasses might array-manipulate
     * `parent::rules()`.
     */
    private function hasLiteralRulesMethod(Class_ $class): bool
    {
        foreach ($class->getMethods() as $method) {
            if ($this->isName($method, 'rules')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a method is marked with the #[FluentRules] attribute.
     *
     * Opt-in detection for methods that hold validation rules under a name
     * other than `rules()` — e.g. `rulesWithoutPrefix()` on custom
     * FluentValidator subclasses used for JSON-import validation.
     */
    private function hasRulesMethod(Class_ $class): bool
    {
        foreach ($class->getMethods() as $method) {
            if ($this->isName($method, 'rules')) {
                return true;
            }

            if ($this->hasFluentRulesAttribute($method)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Strict per-method check: does the method literally named `rules`
     * carry `#[FluentRules]`? Returns false if no `rules()` method exists
     * or if it exists without the attribute. Used by the abstract-with-
     * rules guard to recognize the method-scoped audit-safe opt-in.
     *
     * Do NOT generalize to "any method on the class has the attribute" —
     * the audit assertion is per-method, and a sibling-method attribute
     * must not lift the guard for the unattributed `rules()`.
     */
    private function rulesMethodCarriesFluentRulesAttribute(Class_ $class): bool
    {
        foreach ($class->getMethods() as $method) {
            if (! $this->isName($method, 'rules')) {
                continue;
            }

            return $this->hasFluentRulesAttribute($method);
        }

        return false;
    }

    /**
     * Class-wide check: does the class have ANY method the rector might
     * convert? Mirrors the per-method gate at the top of the converter
     * walk (literal `rules()` / `#[FluentRules]`-attributed / rules-shaped
     * under class-wide auto-detect).
     *
     * Returns false for UI-scaffolding classes (Filament Page subclasses,
     * Livewire wrapper components, etc.) that qualify via ancestry but
     * declare no validation rules — emitting the unsafe-parent skip on
     * such a class generates pure noise: there's nothing the rector would
     * convert anyway. Surfaced via a consumer 0.20.1 dogfood
     * (a shared admin-page base + several Filament-Page descendants).
     */
    private function hasRulesBearingSurface(Class_ $class): bool
    {
        if ($this->hasLiteralRulesMethod($class)) {
            return true;
        }

        $allowsAutoDetect = $this->qualifiesForRulesProcessingClassWide($class);

        foreach ($class->getMethods() as $method) {
            if ($this->isNonRulesMethodName($this->getName($method))) {
                continue;
            }

            if ($this->hasFluentRulesAttribute($method)) {
                return true;
            }

            if ($allowsAutoDetect && $this->isRulesShapedMethod($method)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pre-scan all classes in the current file for parent::rules() manipulation.
     * Results are stored in the static $unsafeParentClasses set which persists
     * across files within a single Rector run.
     */
    private function collectUnsafeParentClassesFromFile(): void
    {
        $filePath = $this->getFile()->getFilePath();

        if (self::$lastScannedFile === $filePath) {
            return;
        }

        self::$lastScannedFile = $filePath;

        foreach ($this->collectExtendingClassesFromFile() as $classNode) {
            $this->collectUnsafeParentClass($classNode);
        }
    }

    /**
     * @return list<Class_>
     */
    private function collectExtendingClassesFromFile(): array
    {
        $classNodes = [];

        foreach ($this->getFile()->getNewStmts() as $stmt) {
            $innerStmts = $stmt instanceof Namespace_ || $stmt instanceof FileNode
                ? $stmt->stmts
                : [$stmt];

            foreach ($innerStmts as $innerStmt) {
                array_push($classNodes, ...$this->extractExtendingClasses($innerStmt));
            }
        }

        return $classNodes;
    }

    /**
     * @return list<Class_>
     */
    private function extractExtendingClasses(Node $node): array
    {
        if ($node instanceof Namespace_) {
            $classes = [];
            foreach ($node->stmts as $namespacedStmt) {
                if ($namespacedStmt instanceof Class_ && $namespacedStmt->extends instanceof Name) {
                    $classes[] = $namespacedStmt;
                }
            }

            return $classes;
        }

        if ($node instanceof Class_ && $node->extends instanceof Name) {
            return [$node];
        }

        return [];
    }

    /**
     * Detect if a single class calls parent::<rules-bearing-method>() and
     * manipulates the result with array functions or bracket assignment.
     *
     * Originally watched only `parent::rules()`. After the converter
     * widened to auto-detect rules-shaped methods (Codex 2026-04-26
     * catch), the same array-manipulation hazard applies to any method
     * the converter would touch — `editorRules()`, `rulesWithoutPrefix()`,
     * etc. So now we scan every method on the child whose body the
     * converter would walk (literal `rules`, `#[FluentRules]`-attributed,
     * or rules-shaped) and watch for any `parent::<sameOrRules>()` call
     * combined with in-method array manipulation.
     */
    private function collectUnsafeParentClass(Class_ $class): void
    {
        $hasUnsafeManipulation = false;

        // Scan EVERY method on the child (was: only the child's `rules()`
        // body) — after the converter widened to auto-detect rules-shaped
        // methods, the array-manipulation hazard applies anywhere the
        // child wraps a `parent::<anyMethod>()` call. Restricting to a
        // single method name would let a child's `editorRules()` →
        // `array_merge(parent::editorRules(), …)` slip through and
        // corrupt the parent's still-rewritten body.
        $matchedMethod = null;
        $matchedOp = null;

        foreach ($class->getMethods() as $method) {
            $matchedOpInMethod = null;

            $this->traverseNodesWithCallable($method, function (Node $node) use (
                &$matchedOpInMethod,
                $method,
            ): ?int {
                // Closure / arrow-function / nested-function / class-like
                // boundaries are different scopes — their `parent::*()`
                // calls and array ops belong to validator callbacks /
                // anonymous classes, not the outer method's control flow.
                // Without this skip, `parent::rules()->modify(self::FOO,
                // function (ArrayRule $r): ArrayRule { … })` shapes
                // false-positive: the outer parent::*() coexists with
                // the closure-body's array ops, but they're unrelated.
                // a consumer 0.20.0 dogfood (2026-04-28) caught this on
                // `UpdatePostRequest::rules()`.
                if ($node instanceof Closure
                    || $node instanceof ArrowFunction
                    || $node instanceof Function_
                    || $node instanceof ClassLike) {
                    return NodeVisitor::DONT_TRAVERSE_CHILDREN;
                }

                if ($matchedOpInMethod !== null) {
                    return null;
                }

                // 0.21.0 #38 data-flow tightening: replaces the pre-0.21.0
                // "any parent::*() call coexisting with any array op in
                // the same method body" heuristic. Now requires the array
                // op to operate on a `parent::*()` return value — either
                // directly (`array_merge(parent::rules(), …)`) or via a
                // depth-1 alias (`$x = parent::*(); array_op($x, …)`).
                // The aliased-via-variable shape was flagged at fixture
                // pin time as a real-world hazard pattern that (a)
                // direct-only would miss; depth-1 trace catches it
                // without paying the full chase-chain (b) complexity.
                // Reopen-on-consumer-signal pattern reserves deeper
                // alias trace for future shapes if any consumer files
                // a depth-2+ aliased false negative.
                $opLabel = $this->matchArrayManipulationOp($node);

                if ($opLabel === null || ! $this->opOperatesOnParentCall($node, $method)) {
                    return null;
                }

                $matchedOpInMethod = $opLabel;

                return null;
            });

            if ($matchedOpInMethod !== null) {
                $hasUnsafeManipulation = true;
                $matchedMethod = $this->getName($method);
                $matchedOp = $matchedOpInMethod;
                break;
            }
        }

        if (! $hasUnsafeManipulation) {
            return;
        }

        /** @var Name $extends */
        $extends = $class->extends;
        $parentName = $extends instanceof FullyQualified
            ? $extends->toString()
            : $this->getName($extends);

        if ($parentName !== null) {
            self::$unsafeParentClasses[$parentName] = true;
            $this->persistUnsafeParent($parentName);

            $descendantName = $this->getName($class);
            if ($descendantName !== null && $matchedMethod !== null && $matchedOp !== null) {
                self::$unsafeParentDetails[$parentName] = [
                    'descendant' => $descendantName,
                    'method' => $matchedMethod,
                    'op' => $matchedOp,
                ];
            }
        }
    }

    /**
     * Array manipulation functions that indicate a subclass treats parent::rules()
     * return values as plain arrays (not FluentRule objects).
     */
    private const string ARRAY_MANIPULATION_PATTERN = '/\barray_(?:search|merge|merge_recursive|replace|splice|push|pop|shift|unshift|diff|intersect|filter|map|keys|values|combine|flip|reverse|slice|unique|walk)\s*\(|\bin_array\s*\(|\bcollect\s*\(|\bunset\s*\(/';

    /**
     * If the node is an array-manipulation operation that signals a
     * subclass treats `parent::rules()` return values as plain arrays,
     * return a human-readable label naming the matched op (used in the
     * unsafe-parent skip-log to identify which class of operation
     * triggered the heuristic). Otherwise null.
     *
     * Covers four shapes:
     *  - Free functions (`array_merge`, `in_array`, `collect`, etc.)
     *  - `Illuminate\Support\Arr` static helpers (`Arr::except`, `Arr::only`, etc.)
     *  - `unset($rules[...])` language construct
     *  - `$rules['key'] = $value` array-dim assignment
     */
    /**
     * 0.21.0 #38 — data-flow trace, "direct only" depth (OQ #1 = (a)).
     *
     * Returns true when the array op's argument list contains a literal
     * `parent::*()` static call. The pre-0.21.0 heuristic flagged any
     * `parent::*()` call coexisting with any array op in the same method
     * body, regardless of whether the array op operated on the parent's
     * return value — generating false positives on real-world Filament/
     * Livewire codebases where unrelated `parent::canAccess()` +
     * `array_map($users)` shapes coexist (a consumer 0.20.1 dogfood on
     * a shared admin-page base).
     *
     * Direct-only depth is empirically justified: a consumer's
     * `parent::rules()` usages are all spread (`[...parent::rules(), …]`)
     * or method-chain (`parent::rules()->modify(…)`), neither of which
     * is an array op as classified by `matchArrayManipulationOp`. Multiple
     * consumer codebases have zero `parent::rules()` references at all. Aliased
     * shapes (`$base = parent::rules(); array_merge($base, …)`) don't
     * exist in any audited consumer codebase. Reopen-on-consumer-signal
     * pattern reserves full alias trace (b)/(c) for future need.
     *
     * Non-targets (already-correct behavior, pinned for design clarity):
     *  - **Spread inside `Array_`** (`[...parent::rules(), 'extra' => …]`):
     *    `Spread` AST node isn't an array op. Argument-unpacking, not
     *    mutation. No false positive.
     *  - **Method chain on `parent::*()`** (`parent::rules()->modify(…)`):
     *    `MethodCall` on `StaticCall` isn't an array op. Combined with
     *    the closure-scope skip stopping traversal into the closure arg
     *    of `->modify(…)`, the chain itself contributes zero false-
     *    positive surface.
     *  - **`unset($var[…])` and `$var[…] = $val`**: even if `$var` were
     *    `parent::rules()` it would be invalid PHP (can't apply unset
     *    or array-dim-write to a function-call result). These shapes
     *    can never satisfy the direct-only check, so they're effectively
     *    dropped from the heuristic in 0.21.0 — was loose-coexistence
     *    triggers in 0.20.x; now correctly inert.
     */
    private function opOperatesOnParentCall(Node $op, ClassMethod $method): bool
    {
        $candidates = match (true) {
            $op instanceof FuncCall, $op instanceof StaticCall => $this->collectArgValues($op->args),
            $op instanceof Unset_ => $this->collectArrayDimReceivers($op->vars),
            $op instanceof Assign && $op->var instanceof ArrayDimFetch => [$op->var->var],
            $op instanceof Plus => [$op->left, $op->right],
            default => [],
        };

        foreach ($candidates as $expr) {
            if ($this->traceToParentCall($expr, $method)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  iterable<mixed>  $args
     * @return list<Node>
     */
    private function collectArgValues(iterable $args): array
    {
        $values = [];

        foreach ($args as $arg) {
            if ($arg instanceof Arg) {
                $values[] = $arg->value;
            }
        }

        return $values;
    }

    /**
     * @param  iterable<mixed>  $vars
     * @return list<Node>
     */
    private function collectArrayDimReceivers(iterable $vars): array
    {
        $receivers = [];

        foreach ($vars as $var) {
            if ($var instanceof ArrayDimFetch) {
                $receivers[] = $var->var;
            }
        }

        return $receivers;
    }

    /**
     * Returns true when $expr is (a) a `parent::*()` static call directly
     * or (b) a `Variable($x)` whose nearest assignment in `$method` binds
     * it to a `parent::*()` call.
     *
     * Depth-1 alias trace per OQ #1 (escalated from "direct only" once
     * `skip_parent_rules_manipulation.php.inc` confirmed real-world
     * aliased-then-mutated patterns exist in fixture-pinned hazards).
     * Reopen for depth-2+ on consumer signal.
     */
    private function traceToParentCall(Node $expr, ClassMethod $method): bool
    {
        if ($this->isParentStaticCall($expr)) {
            return true;
        }

        if ($expr instanceof Variable) {
            $varName = $this->getName($expr);

            if ($varName === null) {
                return false;
            }

            return $this->methodAssignsVarFromParentCall($method, $varName);
        }

        // Walk through ArrayDimFetch — `array_push($rules['title'], …)`
        // operates on a parent-derived array via a sub-key access. The
        // receiver `$rules` is the actual parent-traced binding; the
        // dim is just the key.
        if ($expr instanceof ArrayDimFetch) {
            return $this->traceToParentCall($expr->var, $method);
        }

        return false;
    }

    /**
     * Walks `$method` for an `Assign(var=Variable($varName), expr=StaticCall(parent, *))`
     * shape. Skips into closure / arrow-function / nested-function /
     * class-like boundaries (their assigns are different scopes).
     */
    private function methodAssignsVarFromParentCall(ClassMethod $method, string $varName): bool
    {
        $found = false;

        $this->traverseNodesWithCallable($method, function (Node $node) use ($varName, &$found): ?int {
            if ($node instanceof Closure
                || $node instanceof ArrowFunction
                || $node instanceof Function_
                || $node instanceof ClassLike) {
                return NodeVisitor::DONT_TRAVERSE_CHILDREN;
            }

            if ($found) {
                return null;
            }

            if ($node instanceof Assign
                && $node->var instanceof Variable
                && $this->getName($node->var) === $varName
                && $this->isParentStaticCall($node->expr)) {
                $found = true;
            }

            return null;
        });

        return $found;
    }

    /**
     * Returns true when $expr is a `parent::*()` static call shape.
     * Used by `traceToParentCall` to identify direct-trace cases
     * where the array op's input is the parent's return value.
     */
    private function isParentStaticCall(Node $expr): bool
    {
        return $expr instanceof StaticCall
            && $expr->class instanceof Name
            && $this->isName($expr->class, 'parent');
    }

    private function matchArrayManipulationOp(Node $node): ?string
    {
        if ($node instanceof FuncCall
            && $node->name instanceof Name
            && in_array($funcName = $this->getName($node->name), [
                'array_search', 'array_merge', 'array_merge_recursive',
                'array_replace', 'array_splice', 'array_push', 'array_pop',
                'array_shift', 'array_unshift', 'array_diff', 'array_intersect',
                'array_filter', 'array_map', 'array_keys', 'array_values',
                'array_combine', 'array_flip', 'array_reverse', 'array_slice',
                'array_unique', 'array_walk', 'in_array', 'collect',
            ], true)) {
            return $funcName . '()';
        }

        // 0.20.0 consumer catch: Laravel's `Arr::except()` / `Arr::only()` and
        // similar `Illuminate\Support\Arr` helpers are the same hazard class
        // as `array_*` free functions but use static-call shape.
        if ($node instanceof StaticCall
            && $node->class instanceof Name
            && in_array($this->getName($node->class), ['Arr', 'Illuminate\\Support\\Arr'], true)
            && $node->name instanceof Identifier
            && in_array($node->name->name, ['except', 'only', 'add', 'forget', 'set', 'pull'], true)) {
            return 'Arr::' . $node->name->name . '()';
        }

        // `unset($rules['x'])` is a language construct — PhpParser models
        // it as `Stmt\Unset_`, not `FuncCall`. Codex 2026-04-26 catch: the
        // legacy 'unset' string in the FuncCall list above was dead code,
        // so a child doing `parent::editorRules()` + `unset(...)` slipped
        // past the parent-safety guard.
        if ($node instanceof Unset_) {
            return 'unset()';
        }

        if ($node instanceof Assign && $node->var instanceof ArrayDimFetch) {
            return 'array-dim assignment';
        }

        // `parent::rules() + ['extra' => …]` array-union. `+` on arrays keeps
        // the left operand's keys — the same "treat parent::rules() as a plain
        // array" hazard as array_merge: a fluentized parent yields a mixed
        // FluentRule/string array (or a RuleSet-plus-array type error). The
        // label is only recorded once `opOperatesOnParentCall()` confirms an
        // operand traces to a `parent::*()` call, so plain numeric `$a + $b`
        // never reaches the unsafe set.
        if ($node instanceof Plus) {
            return 'array-union (+)';
        }

        return null;
    }

    /** Whether the filesystem scan has been performed in this process */
    private static bool $filesystemScanDone = false;

    /**
     * FQCNs this process has already appended to the shared temp file.
     * Bounds the append-only file to one line per unsafe parent per process.
     *
     * @var array<string, true>
     */
    private static array $persistedUnsafeParents = [];

    /** Memoized shared temp-file path (getcwd + hash computed once per process). */
    private static ?string $unsafeParentsCachePathMemo = null;

    /**
     * (mtime, size) of the shared temp file at the last successful read.
     * `loadUnsafeParentsFromDisk` is hit on nearly every class on every
     * cache miss; gating the re-parse on this snapshot turns the steady
     * state (file unchanged since our last read) into a single stat call
     * instead of a full read + explode of an ever-growing append log.
     *
     * @var array{mtime: int, size: int}
     */
    private static array $unsafeParentsDiskState = ['mtime' => -1, 'size' => -1];

    /**
     * Build the unsafe-parent skip-log message. When the in-process detail
     * map has captured a specific descendant + method + op, names them so
     * the consumer can jump straight to the offender. When the cross-
     * process boolean set knows the parent is unsafe but no in-process
     * detail was captured (e.g. another worker scanned the descendant in
     * a different file we never visited), falls back to a hedged generic
     * message acknowledging the heuristic uncertainty.
     *
     * The hedge matters: the detector flags a parent unsafe when ANY
     * descendant method has BOTH a `parent::*()` call AND an array op,
     * even if the array op doesn't operate on the parent's return value.
     * A consumer's 2026-04-27 dogfood caught this on a Filament base class
     * with `parent::canAccess()` + unrelated `array_map()` in the same
     * method. Naming the offender lets the consumer verify; hedging
     * avoids overclaiming when the detail map is empty.
     */
    private function describeUnsafeParentSkip(string $parentClassName): string
    {
        $details = self::$unsafeParentDetails[$parentClassName] ?? null;

        if ($details !== null) {
            return sprintf(
                "unsafe parent: descendant `%s::%s()` calls `parent::*()` and uses `%s` in the same method body — converting the parent could change the merged shape if the array op operates on the parent's return value (heuristic doesn't trace data flow; verify before treating as actionable)",
                $details['descendant'],
                $details['method'],
                $details['op'],
            );
        }

        return 'unsafe parent: a descendant calls `parent::*()` + uses an array op (`array_*()` / `Arr::*()` / `unset()` / array-dim assignment) in the same method body — heuristic detected coexistence but does not trace data flow; descendant pinpoint unavailable in this scan tier; possible false positive, verify before acting.';
    }

    /**
     * Check if a class FQCN is marked as unsafe to convert, checking:
     * 1. In-memory cache (same-file + same-process detections)
     * 2. Shared temp file (cross-process parallel worker detections)
     * 3. Filesystem scan (final fallback for race conditions, runs once per process)
     */
    private function isUnsafeParentClass(string $className): bool
    {
        // Fast path: check in-memory cache first
        if (isset(self::$unsafeParentClasses[$className])) {
            return true;
        }

        // Check shared temp file (written by other parallel workers)
        $this->loadUnsafeParentsFromDisk();

        if (isset(self::$unsafeParentClasses[$className])) {
            return true;
        }

        // Final fallback: scan ALL project PHP files once per process to find
        // subclasses that manipulate parent::rules(). This handles the race
        // condition where the parent is processed before any worker has seen
        // the child. Runs once and populates the full unsafe set.
        if (! self::$filesystemScanDone) {
            self::$filesystemScanDone = true;
            $this->scanProjectForUnsafeParents();
        }

        return isset(self::$unsafeParentClasses[$className]);
    }

    /**
     * Scan all PHP files in the project for classes that call parent::rules() with
     * array manipulation, and mark their parent classes as unsafe. Runs once per
     * process as a fallback for parallel workers that might miss cross-file patterns.
     */
    private function scanProjectForUnsafeParents(): void
    {
        $projectRoot = $this->findProjectRoot();

        if ($projectRoot === null) {
            return;
        }

        try {
            $directoryIterator = new RecursiveDirectoryIterator($projectRoot, FilesystemIterator::SKIP_DOTS);

            // Skip vendor, node_modules, and hidden directories entirely (don't descend)
            $filtered = new RecursiveCallbackFilterIterator(
                $directoryIterator,
                static function (SplFileInfo $file, string $key, RecursiveDirectoryIterator $iterator): bool {
                    if ($file->isDir()) {
                        $name = $file->getFilename();

                        return $name !== 'vendor' && $name !== 'node_modules' && ! str_starts_with($name, '.');
                    }

                    return $file->getExtension() === 'php';
                },
            );

            $iterator = new RecursiveIteratorIterator($filtered, RecursiveIteratorIterator::LEAVES_ONLY);
        } catch (UnexpectedValueException) {
            return;
        }

        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {

            $content = @file_get_contents($file->getPathname());
            if ($content === false) {
                continue;
            }

            // Match `parent::<anyMethod>(` — the converter now widens
            // beyond `rules()`, so the parent-safety filesystem scan
            // also has to consider any `parent::*()` call. The
            // array-manipulation gate below keeps the false-skip rate
            // low: a child with a parent-call AND array manipulation in
            // the same file is the corruption-risk shape.
            if (preg_match('/\bparent::\w+\s*\(/', $content) !== 1) {
                continue;
            }

            // Check for array manipulation, bracket assignment, or a `+`
            // array-union directly on a parent call (`parent::rules() + [...]`
            // or `[...] + parent::rules()`). The union operator isn't in
            // ARRAY_MANIPULATION_PATTERN but is the same plain-array hazard;
            // this coarse cross-file regex mirrors the precise AST match in
            // matchArrayManipulationOp()/opOperatesOnParentCall(). Aliased
            // unions (`$x = parent::rules(); $x + [...]`) are left to the AST
            // path's depth-1 trace — reopen on consumer signal.
            if (preg_match(self::ARRAY_MANIPULATION_PATTERN, $content) !== 1
                && preg_match('/\$\w+\s*\[.*\]\s*=/', $content) !== 1
                && preg_match('/\bparent::\w+\s*\([^;{}]*\)\s*\+|\+\s*parent::\w+\s*\(/', $content) !== 1) {
                continue;
            }

            // Extract every parent FQCN from the extends clauses + use
            // imports/namespace. Multi-class files mean a single
            // `class X extends Y` match would miss later children's
            // unsafe parents — mark all candidates.
            foreach ($this->resolveParentFqcnsFromSource($content) as $parentFqcn) {
                self::$unsafeParentClasses[$parentFqcn] = true;
                $this->persistUnsafeParent($parentFqcn);
            }
        }
    }

    /**
     * Find the project root directory (containing composer.json).
     */
    private function findProjectRoot(): ?string
    {
        $dir = dirname($this->getFile()->getFilePath());

        while ($dir !== dirname($dir)) {
            if (file_exists($dir . '/composer.json')) {
                return $dir;
            }

            $dir = dirname($dir);
        }

        return null;
    }

    /**
     * Persist an unsafe parent FQCN to the shared temp file so other
     * parallel Rector workers can see it.
     */
    private function persistUnsafeParent(string $parentFqcn): void
    {
        // Append each FQCN at most once per process. Detection re-runs per
        // converter per traversal pass, so without this guard the same FQCN is
        // appended repeatedly — bloating the append-only file and forcing a
        // re-read on every spurious append (defeating the mtime gate below).
        if (isset(self::$persistedUnsafeParents[$parentFqcn])) {
            return;
        }

        $path = self::unsafeParentsCachePath();
        $fp = fopen($path, 'a');

        if ($fp === false) {
            return;
        }

        $line = $parentFqcn . "\n";
        flock($fp, LOCK_EX);
        $written = fwrite($fp, $line);
        flock($fp, LOCK_UN);
        fclose($fp);

        // Mark as persisted only after the full line reached the file. A
        // transient failure (EMFILE, short write, disk full) leaves the FQCN
        // unmarked so a later detection retries — preserving the original
        // every-call-attempt resilience that the cross-worker safety path
        // relies on, while still deduping the common success case.
        if ($written === strlen($line)) {
            self::$persistedUnsafeParents[$parentFqcn] = true;
        }
    }

    /**
     * Load unsafe parent FQCNs from the shared temp file into memory.
     * Re-reads on every call to pick up entries written by other workers.
     */
    private function loadUnsafeParentsFromDisk(): void
    {
        $path = self::$unsafeParentsCachePathMemo ??= self::unsafeParentsCachePath();

        // Drop PHP's stat cache for this path so a concurrent worker's append
        // (parallel mode) is visible — preserves the cross-worker race-close
        // the full re-read previously provided.
        clearstatcache(true, $path);

        $stat = @stat($path);

        if ($stat === false) {
            // File doesn't exist yet — nothing persisted by any worker.
            self::$unsafeParentsDiskState = ['mtime' => -1, 'size' => -1];

            return;
        }

        // Unchanged since our last read → the in-memory set is already current.
        // This is the hot steady state: one stat call, no read/parse.
        if ($stat['mtime'] === self::$unsafeParentsDiskState['mtime']
            && $stat['size'] === self::$unsafeParentsDiskState['size']) {
            return;
        }

        $content = file_get_contents($path);

        if ($content === false || $content === '') {
            return;
        }

        foreach (explode("\n", trim($content)) as $fqcn) {
            if ($fqcn !== '') {
                self::$unsafeParentClasses[$fqcn] = true;
            }
        }

        self::$unsafeParentsDiskState = ['mtime' => $stat['mtime'], 'size' => $stat['size']];
    }

    /**
     * Path to the shared temp file for cross-process unsafe parent tracking.
     * Scoped to the current working directory to avoid collisions, and
     * cleared per run by `RunSummary` (see `UnsafeParentsCache`).
     */
    private static function unsafeParentsCachePath(): string
    {
        return UnsafeParentsCache::path();
    }

    /**
     * Resolve EVERY parent FQCN from raw PHP source. Multi-class files
     * are common in test fixtures and small Laravel apps, so we walk
     * every `class X extends Y` match instead of returning only the
     * first (Codex 2026-04-26 catch — the file-level fallback would
     * silently miss the unsafe parent of a later class). Each parent
     * is resolved against the file's `use` imports + namespace exactly
     * the way the AST resolver would; over-marking (returning all
     * parents in the file even when only one child has the manipulation
     * shape) is acceptable here — the regex pre-filter already proved
     * the file has both a `parent::*()` call AND an array-manipulation
     * primitive, so any parent in the same file is plausibly the one.
     *
     * @return list<string>
     */
    private function resolveParentFqcnsFromSource(string $content): array
    {
        if (preg_match_all('/class\s+\w+\s+extends\s+([\w\\\\]+)/', $content, $extendsMatches) === false) {
            return [];
        }

        $namespace = preg_match('/namespace\s+([\w\\\\]+)\s*;/', $content, $nsMatch) === 1
            ? $nsMatch[1]
            : null;

        $resolved = [];

        foreach ($extendsMatches[1] as $parentRef) {
            // Already fully qualified
            if (str_contains($parentRef, '\\')) {
                $resolved[] = ltrim($parentRef, '\\');

                continue;
            }

            // Aliased use import:
            // `use App\Http\Requests\FooRequest as BaseRequest;`
            // resolves `extends BaseRequest` to `App\Http\Requests\FooRequest`.
            // Codex 2026-04-26 catch — pre-existing gap exposed by the
            // widening: missed aliases let an unsafe parent slip past
            // the cross-file scan.
            if (preg_match('/use\s+([\w\\\\]+)\s+as\s+' . preg_quote($parentRef, '/') . '\s*;/', $content, $aliasMatch) === 1) {
                $resolved[] = $aliasMatch[1];

                continue;
            }

            // Direct use import: `use App\Http\Requests\FooRequest;`
            if (preg_match('/use\s+([\w\\\\]+\\\\' . preg_quote($parentRef, '/') . ')\s*;/', $content, $useMatch) === 1) {
                $resolved[] = $useMatch[1];

                continue;
            }

            // Same namespace
            if ($namespace !== null) {
                $resolved[] = $namespace . '\\' . $parentRef;

                continue;
            }

            // Global namespace
            $resolved[] = $parentRef;
        }

        return array_values(array_unique($resolved));
    }

    /**
     * Cheap call-name match for the per-node dispatch hot path.
     *
     * Equivalent to `$this->isName($node->name, $name)` for a method/static
     * call name (PHP method names are case-insensitive, matching
     * NodeNameResolver::isStringName's strcasecmp), but avoids the
     * resolver indirection on every MethodCall/StaticCall node visited.
     * A non-Identifier name (dynamic `->$method()`) never matches, which
     * is exactly what isName() returns there too.
     */
    private function callNameMatches(MethodCall|StaticCall $node, string $name): bool
    {
        return $node->name instanceof Identifier
            && strcasecmp($node->name->name, $name) === 0;
    }

    /**
     * Process $request->validate([...]) calls.
     */
    private function refactorValidateCall(MethodCall $methodCall): ?MethodCall
    {
        if (! $this->isObjectType($methodCall->var, new ObjectType(Request::class))) {
            return null;
        }

        if ($methodCall->args === [] || ! $methodCall->args[0] instanceof Arg) {
            return null;
        }

        $rulesArgument = $methodCall->args[0]->value;

        if (! $rulesArgument instanceof Array_) {
            return null;
        }

        return $this->processValidationRules($rulesArgument) ? $methodCall : null;
    }

    /**
     * Process Validator::make($data, [...]) or $factory->make($data, [...]) calls.
     */
    private function refactorValidatorMake(StaticCall|MethodCall $node): StaticCall|MethodCall|null
    {
        if ($node instanceof StaticCall
            && ! $this->isObjectType($node->class, new ObjectType(Validator::class))) {
            return null;
        }

        if ($node instanceof MethodCall
            && ! $this->isObjectType($node->var, new ObjectType(Factory::class))) {
            return null;
        }

        if (count($node->args) < 2 || ! $node->args[1] instanceof Arg) {
            return null;
        }

        $rulesArgument = $node->args[1]->value;

        if (! $rulesArgument instanceof Array_) {
            return null;
        }

        return $this->processValidationRules($rulesArgument) ? $node : null;
    }

    /**
     * Parse a rule string part into name and args.
     *
     * @return array{name: string, args: ?string}
     */
    private function parseRulePart(string $part): array
    {
        $colonPos = strpos($part, ':');

        if ($colonPos === false) {
            return ['name' => $part, 'args' => null];
        }

        return [
            'name' => substr($part, 0, $colonPos),
            'args' => substr($part, $colonPos + 1),
        ];
    }

    /**
     * Set by buildFluentRuleFactory() whenever the rector emits a
     * `FluentRule::…()` factory call. Consuming rectors read this after
     * refactor() finishes and insert the matching `use SanderMuller\
     * FluentValidation\FluentRule;` import when needed. Reset per-file by
     * the caller before dispatching into this trait's logic.
     */
    private bool $needsFluentRuleImport = false;

    /**
     * Build a FluentRule::type() static call as the chain root.
     *
     * Emits the short `FluentRule` name and marks the enclosing file as
     * needing a `use SanderMuller\FluentValidation\FluentRule;` import so
     * the short reference resolves at runtime. The import itself is added
     * by the consuming rector via ManagesNamespaceImports.
     *
     * @param  list<Arg>  $args
     *
     * @phpstan-impure
     */
    private function buildFluentRuleFactory(string $type, array $args = []): StaticCall
    {
        $this->needsFluentRuleImport = true;

        return new StaticCall(
            new Name('FluentRule'),
            new Identifier($type),
            $args,
        );
    }

    /**
     * `FluentRule::email()` applies the app's `Email::defaults()`. The plain
     * `email` rule, `Rule::email()` and `new Email()` do not, so their
     * conversion passes `defaults: false` to keep the same validation.
     *
     * @return list<Arg>
     */
    private function withoutAppEmailDefaultsArgs(): array
    {
        return [new Arg(new ConstFetch(new Name('false')), name: new Identifier('defaults'))];
    }

    /**
     * The factory arguments and chain calls for a type token, for example
     * `email:rfc,dns`. Explicit email modes take precedence over the app
     * defaults, so only a bare `email` needs `defaults: false`. Null when the
     * token has arguments without a fluent equivalent (any type other than
     * email, or an unknown email mode); the caller then keeps the rule as is.
     *
     * @return array{factoryArgs: list<Arg>, chainOps: list<array{name: string, args: list<Arg>}>}|null
     */
    private function typeTokenConversion(string $type, ?string $tokenArgs): ?array
    {
        if ($tokenArgs === null) {
            return ['factoryArgs' => $type === 'email' ? $this->withoutAppEmailDefaultsArgs() : [], 'chainOps' => []];
        }

        if ($type !== 'email') {
            return null;
        }

        $chainOps = [];

        foreach (explode(',', $tokenArgs) as $mode) {
            $op = match ($mode) {
                'rfc' => ['name' => 'rfcCompliant', 'args' => []],
                'strict' => ['name' => 'strict', 'args' => []],
                'dns' => ['name' => 'validateMxRecord', 'args' => []],
                'spoof' => ['name' => 'preventSpoofing', 'args' => []],
                'filter' => ['name' => 'withNativeValidation', 'args' => []],
                'filter_unicode' => ['name' => 'withNativeValidation', 'args' => [new Arg(new ConstFetch(new Name('true')), name: new Identifier('allowUnicode'))]],
                default => null,
            };

            if ($op === null) {
                return null;
            }

            $chainOps[] = $op;
        }

        return ['factoryArgs' => [], 'chainOps' => $chainOps];
    }

    /**
     * False when the first type token among the rule parts has arguments
     * that `typeTokenConversion()` cannot convert, so the converter keeps the
     * rule as it is.
     *
     * @param  list<string>  $ruleParts
     */
    private function typeTokenIsConvertible(array $ruleParts): bool
    {
        foreach ($ruleParts as $rulePart) {
            $parsed = $this->parseRulePart($rulePart);
            $type = self::TYPE_MAP[$this->normalizeRuleName($parsed['name'])] ?? null;

            if ($type !== null) {
                return $this->typeTokenConversion($type, $parsed['args']) !== null;
            }
        }

        return true;
    }

    private function buildTypeTokenRoot(string $type, ?string $tokenArgs): ?Expr
    {
        $conversion = $this->typeTokenConversion($type, $tokenArgs);

        if ($conversion === null) {
            return null;
        }

        $expr = $this->buildFluentRuleFactory($type, $conversion['factoryArgs']);

        foreach ($conversion['chainOps'] as $op) {
            $expr = $this->withFluentNewline(new MethodCall($expr, new Identifier($op['name']), $op['args']));
        }

        return $expr;
    }

    /**
     * Rule names that take a single verbatim string argument.
     *
     * @var list<string>
     */
    private const array SINGLE_STRING_ARG_RULES = [
        'regex',
        'notRegex',
        'startsWith',
        'endsWith',
        'doesntStartWith',
        'doesntEndWith',
        'format',
    ];

    private function buildModifierCall(Expr $expr, string $name, ?string $args, string $type): ?MethodCall
    {
        if (in_array($name, self::SIMPLE_MODIFIERS, true)) {
            return $this->withFluentNewline(new MethodCall($expr, new Identifier($name)));
        }

        if ($args === null) {
            return null;
        }

        if (in_array($name, self::NUMERIC_ARG_RULES, true)) {
            $numericArg = $this->parseNumericArg($args, $name, $type);

            if (! $numericArg instanceof Expr) {
                return null;
            }

            return $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [
                new Arg($numericArg),
            ]));
        }

        if (in_array($name, self::TWO_NUMERIC_ARG_RULES, true)) {
            return $this->buildTwoNumericArgCall($expr, $name, $args, $type);
        }

        if (
            in_array($name, self::STRING_ARG_RULES, true)
            || in_array($name, self::SINGLE_STRING_ARG_RULES, true)
        ) {
            return $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [
                new Arg(new String_($args)),
            ]));
        }

        if ($name === 'in' || $name === 'notIn') {
            return $this->buildArrayArgCall($expr, $name, $args);
        }

        if ($name === 'exists' || $name === 'unique') {
            return $this->buildTableColumnCall($expr, $name, $args);
        }

        if (in_array($name, self::COMMA_SEPARATED_ARGS_RULES, true)) {
            return $this->withFluentNewline(new MethodCall($expr, new Identifier($name), array_map(
                static fn (string $v): Arg => new Arg(new String_($v)),
                explode(',', $args),
            )));
        }

        return null;
    }

    private function buildTwoNumericArgCall(Expr $expr, string $name, string $args, string $type): ?MethodCall
    {
        $argParts = explode(',', $args, 2);

        if (count($argParts) !== 2) {
            return null;
        }

        $min = $this->parseNumericArg($argParts[0], $name, $type);
        $max = $this->parseNumericArg($argParts[1], $name, $type);

        if (! $min instanceof Expr || ! $max instanceof Expr) {
            return null;
        }

        return $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [
            new Arg($min),
            new Arg($max),
        ]));
    }

    /**
     * Tuple-form analogue of buildModifierCall().
     *
     * Lowers array-form rule tuples like ['max', 65535] and ['between', 3, 100]
     * directly to fluent method calls (->max(65535), ->between(3, 100)) using
     * the tuple's Expr arguments. Returns null when the tuple's rule name or
     * arity doesn't match a known fluent method, or a numeric argument isn't
     * accepted for the type — caller is expected to fall back to the
     * ->rule(['name', ...]) escape hatch.
     *
     * @param  list<Expr>  $argExprs  tuple arguments in source order, without the rule name
     */
    private function buildModifierCallFromTupleExprArgs(Expr $expr, string $name, array $argExprs, string $type): ?MethodCall
    {
        if (in_array($name, self::NUMERIC_ARG_RULES, true) || in_array($name, self::TWO_NUMERIC_ARG_RULES, true)) {
            $argExprs = $this->numericTupleArgs($argExprs, $name, $type);

            if ($argExprs === null) {
                return null;
            }
        }

        $argCount = count($argExprs);

        if (in_array($name, self::SIMPLE_MODIFIERS, true)) {
            return $argCount === 0
                ? $this->withFluentNewline(new MethodCall($expr, new Identifier($name)))
                : null;
        }

        if (in_array($name, self::NUMERIC_ARG_RULES, true)) {
            return $argCount === 1
                ? $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [new Arg($argExprs[0])]))
                : null;
        }

        if (in_array($name, self::TWO_NUMERIC_ARG_RULES, true)) {
            return $argCount === 2
                ? $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [
                    new Arg($argExprs[0]),
                    new Arg($argExprs[1]),
                ]))
                : null;
        }

        if (in_array($name, self::STRING_ARG_RULES, true)) {
            return $argCount === 1
                ? $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [new Arg($argExprs[0])]))
                : null;
        }

        if (in_array($name, ['startsWith', 'endsWith', 'doesntStartWith', 'doesntEndWith', 'regex', 'notRegex', 'format'], true)) {
            return $argCount === 1
                ? $this->withFluentNewline(new MethodCall($expr, new Identifier($name), [new Arg($argExprs[0])]))
                : null;
        }

        return null;
    }

    /**
     * Convert a pipe-delimited rule string (`'required|string|max:255'`) to a
     * FluentRule chain expression. Returns null for empty input.
     *
     * Shared between ValidationStringToFluentRuleRector (which converts
     * `'name' => 'required|string|max:255'` entries) and the
     * ConvertLivewireRuleAttributeRector (which converts the rule-string arg
     * of `#[Rule('required|string|max:255')]` attributes).
     */
    private function convertStringToFluentRule(string $ruleString, ?string $propertyTypeHint = null): ?Expr
    {
        $parts = explode('|', $ruleString);

        if ($parts === ['']) {
            return null;
        }

        $type = null;
        $typeArgs = null;
        $modifiers = [];

        foreach ($parts as $part) {
            $parsed = $this->parseRulePart($part);
            $normalized = $this->normalizeRuleName($parsed['name']);

            if ($type === null && isset(self::TYPE_MAP[$normalized])) {
                $type = self::TYPE_MAP[$normalized];
                $typeArgs = $parsed['args'];

                continue;
            }

            $modifiers[] = ['name' => $normalized, 'args' => $parsed['args'], 'raw' => $part];
        }

        // Property-type inference: when the rule string has no type token
        // (e.g. `#[Validate('max:2000')]`) but the consumer passed a type
        // hint from the PHP property declaration (`public string $x = '';`),
        // use the inferred type as the factory base. This lets `max:2000`
        // resolve to a real method call on StringRule rather than falling
        // through to the ->rule('max:2000') escape hatch.
        $type ??= self::TYPE_MAP[$propertyTypeHint ?? ''] ?? null;

        // 1.19.0 sibling-token promotion: `'string|ipv4'` → `ipv4` factory
        // (not `string()->ipv4()`). Run before resolveType + buildFactory
        // so the converter emits the final form directly. SimplifyFluentRule
        // would also do this, but it's not in the default `ALL` set, so the
        // converters can't depend on it for correctness.
        if ($type !== null && isset(self::TYPE_PROMOTING_MODIFIERS[$type])) {
            $promoters = self::TYPE_PROMOTING_MODIFIERS[$type];

            foreach ($modifiers as $i => $modifier) {
                if (in_array($modifier['name'], $promoters, true) && $modifier['args'] === null) {
                    $type = $modifier['name'];
                    unset($modifiers[$i]);
                    $modifiers = array_values($modifiers);
                    break;
                }
            }
        }

        $resolvedType = $type ?? 'field';
        $expr = $this->buildTypeTokenRoot($resolvedType, $typeArgs);

        if (! $expr instanceof Expr) {
            return null;
        }

        foreach ($modifiers as $modifier) {
            if (! $this->isModifierValidForType($resolvedType, $modifier['name'])) {
                $expr = $this->wrapInRuleEscapeHatch($expr, $modifier['raw']);

                continue;
            }

            $methodCall = $this->buildModifierCall($expr, $modifier['name'], $modifier['args'], $resolvedType);

            if (! $methodCall instanceof MethodCall) {
                $expr = $this->wrapInRuleEscapeHatch($expr, $modifier['raw']);

                continue;
            }

            $expr = $methodCall;
        }

        return $expr;
    }

    private function wrapInRuleEscapeHatch(Expr $expr, string $ruleString): MethodCall
    {
        return $this->withFluentNewline(new MethodCall($expr, new Identifier('rule'), [
            new Arg(new String_($ruleString)),
        ]));
    }

    /**
     * Build ->in(['val1', 'val2']) or ->notIn(['val1', 'val2'])
     */
    private function buildArrayArgCall(Expr $expr, string $method, string $args): MethodCall
    {
        $values = array_map(
            static fn (string $v): ArrayItem => new ArrayItem(new String_($v)),
            explode(',', $args),
        );

        return $this->withFluentNewline(new MethodCall($expr, new Identifier($method), [
            new Arg(new Array_($values)),
        ]));
    }

    /**
     * Build ->exists('table', 'column') or ->unique('table', 'column')
     * Bail (return null) on 3+ args (extra where clauses, ignore ID, etc.)
     */
    private function buildTableColumnCall(Expr $expr, string $method, string $args): ?MethodCall
    {
        $argParts = explode(',', $args);

        if (count($argParts) > 2) {
            return null;
        }

        $callArgs = [new Arg(new String_($argParts[0]))];

        if (isset($argParts[1]) && $argParts[1] !== '') {
            $callArgs[] = new Arg(new String_($argParts[1]));
        }

        return $this->withFluentNewline(new MethodCall($expr, new Identifier($method), $callArgs));
    }

    /**
     * Returns an `Int_`/`Float_` literal the typed method accepts, or null to
     * keep the `->rule(...)` escape hatch: a string argument to a typed `int`
     * parameter throws a TypeError under `strict_types`.
     */
    private function parseNumericArg(string $value, string $rule, string $type): Int_|Float_|null
    {
        $literal = ExactNumericLiteral::fromToken($value);

        if ($literal instanceof Int_) {
            return $literal;
        }

        return $literal instanceof Float_ && $this->acceptsFloatArg($rule, $type) ? $literal : null;
    }

    /**
     * Tuple-form counterpart of parseNumericArg(): a string or float literal
     * (negated or not) is checked the same way. Any other expression is passed
     * through: an int is always accepted, and a non-literal's runtime type is
     * unknown here. Null when any argument is rejected.
     *
     * @param  list<Expr>  $args
     * @return list<Expr>|null
     */
    private function numericTupleArgs(array $args, string $rule, string $type): ?array
    {
        $result = [];

        foreach ($args as $arg) {
            if ($arg instanceof String_) {
                $arg = $this->parseNumericArg($arg->value, $rule, $type);
            } elseif ($this->isFloatLiteral($arg) && ! $this->acceptsFloatArg($rule, $type)) {
                $arg = null;
            }

            if (! $arg instanceof Expr) {
                return null;
            }

            $result[] = $arg;
        }

        return $result;
    }

    private function isFloatLiteral(Expr $expr): bool
    {
        return $expr instanceof Float_
            || ($expr instanceof UnaryMinus && $expr->expr instanceof Float_);
    }

    private function acceptsFloatArg(string $rule, string $type): bool
    {
        return in_array($type, ['numeric', 'integer'], true)
            && in_array($rule, self::FLOAT_ARG_NUMERIC_RULES, true);
    }

    private function normalizeRuleName(string $name): string
    {
        return match ($name) {
            'not_in' => 'notIn',
            'not_regex' => 'notRegex',
            'starts_with' => 'startsWith',
            'ends_with' => 'endsWith',
            'doesnt_start_with' => 'doesntStartWith',
            'doesnt_end_with' => 'doesntEndWith',
            'digits_between' => 'digitsBetween',
            'min_digits' => 'minDigits',
            'max_digits' => 'maxDigits',
            'multiple_of' => 'multipleOf',
            'greater_than' => 'greaterThan',
            'less_than' => 'lessThan',
            'greater_than_or_equal_to' => 'greaterThanOrEqualTo',
            'less_than_or_equal_to' => 'lessThanOrEqualTo',
            'alpha_dash' => 'alphaDash',
            'alpha_num' => 'alphaNumeric',
            'in_array' => 'inArray',
            'required_if' => 'requiredIf',
            'required_unless' => 'requiredUnless',
            'required_with' => 'requiredWith',
            'required_with_all' => 'requiredWithAll',
            'required_without' => 'requiredWithout',
            'required_without_all' => 'requiredWithoutAll',
            'exclude_if' => 'excludeIf',
            'exclude_unless' => 'excludeUnless',
            'exclude_with' => 'excludeWith',
            'exclude_without' => 'excludeWithout',
            'prohibited_if' => 'prohibitedIf',
            'prohibited_unless' => 'prohibitedUnless',
            'date_equals' => 'dateEquals',
            'date_format' => 'format',
            'after_or_equal' => 'afterOrEqual',
            'before_or_equal' => 'beforeOrEqual',
            'mac_address' => 'macAddress',
            'hex_color' => 'hexColor',
            'current_password' => 'currentPassword',
            'active_url' => 'activeUrl',
            'present_if' => 'presentIf',
            'present_unless' => 'presentUnless',
            'present_with' => 'presentWith',
            'present_with_all' => 'presentWithAll',
            'missing_if' => 'missingIf',
            'missing_unless' => 'missingUnless',
            'missing_with' => 'missingWith',
            'missing_with_all' => 'missingWithAll',
            'required_if_accepted' => 'requiredIfAccepted',
            'required_if_declined' => 'requiredIfDeclined',
            'prohibited_if_accepted' => 'prohibitedIfAccepted',
            'prohibited_if_declined' => 'prohibitedIfDeclined',
            default => $name,
        };
    }

    /**
     * Check if a modifier name is valid for the given FluentRule type.
     * When type is 'field' (untyped fallback), only a subset of modifiers
     * are available. Type-specific methods like min(), max(), accepted(),
     * alpha() etc. require a typed builder.
     */
    private function isModifierValidForType(string $type, string $modifierName): bool
    {
        // Only the numeric rule has `digits()` and `digitsBetween()`, and both add
        // `integer`, which refuses a leading zero that `numeric|digits:4` accepts.
        if ($type !== 'integer' && in_array($modifierName, ['digits', 'digitsBetween'], true)) {
            return false;
        }

        if ($type !== 'field') {
            return $this->ruleClassHasMethod($type, $modifierName);
        }

        // For field type, only presence modifiers and embedded rules are safe
        return in_array($modifierName, self::FIELD_SAFE_MODIFIERS, true)
            || in_array($modifierName, self::COMMA_SEPARATED_ARGS_RULES, true);
    }

    /**
     * Whether the rule class that `FluentRule::$type()` returns has the method.
     * `'boolean|max:3'` must not become `FluentRule::boolean()->max(3)`:
     * `BooleanRule` has no `max()`. The check reads the installed
     * laravel-fluent-validation, so it follows the version in the app.
     */
    private function ruleClassHasMethod(string $type, string $method): bool
    {
        return self::$ruleClassMethods[$type][$method] ??= $this->reflectRuleClassHasMethod($type, $method);
    }

    private function reflectRuleClassHasMethod(string $type, string $method): bool
    {
        // A factory that cannot be read gives no answer; keep the conversion.
        if (! method_exists(FluentRule::class, $type)) {
            return true;
        }

        $returnType = (new ReflectionMethod(FluentRule::class, $type))->getReturnType();

        if (! $returnType instanceof ReflectionNamedType || ! class_exists($returnType->getName())) {
            return true;
        }

        return (new ReflectionClass($returnType->getName()))->hasMethod($method);
    }

    private function withFluentNewline(MethodCall $call): MethodCall
    {
        $call->setAttribute(AttributeKey::NEWLINE_ON_FLUENT_CALL, true);

        return $call;
    }

    /**
     * Implemented by each rule to process the specific value format (String_ vs Array_).
     */
    abstract private function processValidationRules(Array_ $array): bool;
}
