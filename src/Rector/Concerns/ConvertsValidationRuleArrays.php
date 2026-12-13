<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use BackedEnum;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Email;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Rules\Unique;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Eval_;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;

/**
 * Array-form validation rule conversion: turns `['required', 'string', 'max:255']`
 * (and shapes with `Rule::` objects, `Password::min()` chains, email rule objects,
 * conditional tuples, etc.) into FluentRule method chains.
 *
 * Composes `ConvertsValidationRuleStrings` so that users of this trait also have
 * the full string-form surface (rule-string tokens, modifier dispatch, factory
 * construction, `$needsFluentRuleImport` state). Array-specific helpers live here;
 * string-specific helpers stay on the composed trait. The split keeps each file
 * focused on a single conversion concern while preserving a single place where
 * the import-tracking state lives.
 *
 * Entry point: `convertArrayToFluentRule(Array_ $rulesArray): ?Expr`.
 *
 * @internal
 *
 * @phpstan-require-extends AbstractRector
 */
trait ConvertsValidationRuleArrays
{
    use ConvertsValidationRuleStrings;

    /**
     * Constructor-form rule-object classes whose `new X(...)` shape in
     * `#[Validate([...])]` attributes maps onto an existing passthrough
     * chain method (`Rule::unique(...)` → `->unique(...)`). Mapped only
     * when `inAttributeContext` is true; see `convertNewRuleObjectPassthrough`.
     *
     * @var array<string, string>
     */
    private const array NEW_RULE_OBJECT_PASSTHROUGH = [
        Unique::class => 'unique',
        Exists::class => 'exists',
    ];

    /** @var list<string> */
    private const array RULE_PASSTHROUGH_METHODS = [
        'in',
        'notIn',
        'unique',
        'exists',
        'enum',
        'contains',
        'doesntContain',
    ];

    /**
     * `Rule::` presence-conditional builders that map onto a dedicated fluent
     * method. Keys are the lowercased facade method name (PHP method calls are
     * case-insensitive, so `Rule::REQUIREDIF(...)` must match too); values are
     * the fluent method to emit. Only the unambiguous closure / bool-literal
     * condition form is converted — see `convertPresenceConditional()`.
     *
     * @var array<string, string>
     */
    private const array RULE_FACADE_PRESENCE_CONDITIONALS = [
        'requiredif' => 'requiredIf',
        'requiredunless' => 'requiredUnless',
        'excludeif' => 'excludeIf',
        'excludeunless' => 'excludeUnless',
        'prohibitedif' => 'prohibitedIf',
        'prohibitedunless' => 'prohibitedUnless',
    ];

    /**
     * `Rule::forEach` builds `NestedRules`, which has no fluent or `->rule()`
     * representation. Encountering it bails the whole array conversion so the
     * original native rules survive untouched. Stored lowercased for
     * case-insensitive matching (PHP method calls are case-insensitive).
     *
     * @var list<string>
     */
    private const array RULE_FACADE_COMPOSITE_BUILDERS = [
        'foreach',
    ];

    /**
     * `Rule::when` / `Rule::unless` build `ConditionalRules`. Wrapped in
     * `->rule()` they validate the same as the native array, except when a
     * branch holds an implicit or flow rule: then a fluent field that is
     * absent or null skips the branch that the native array still runs.
     *
     * @var list<string>
     */
    private const array RULE_FACADE_CONDITIONAL_BUILDERS = [
        'when',
        'unless',
    ];

    /**
     * Rule names (normalized: lowercase, no `_` or `-`, before any `:`) that
     * make a `Rule::when` / `Rule::unless` branch unsafe to wrap: implicit
     * rules run on an absent or empty field, flow rules change whether the
     * others run, and `array` / `list` decide which nested keys a direct
     * validator's `validated()` keeps.
     *
     * @var list<string>
     */
    private const array CONDITIONAL_BRANCH_UNSAFE_RULE_PREFIXES = [
        'required',
        'present',
        'accepted',
        'declined',
        'missing',
        'prohibited',
        'exclude',
        'filled',
        'sometimes',
        'nullable',
        'bail',
        'array',
        'list',
    ];

    /** @var list<string> */
    private const array RULE_FACTORY_METHODS = [
        'string',
        'numeric',
        'date',
        'email',
        'file',
        'imageFile',
    ];

    /** @var array<string, string> */
    private const array RULE_FACTORY_TYPE_MAP = [
        'string' => 'string',
        'numeric' => 'numeric',
        'date' => 'date',
        'email' => 'email',
        'file' => 'file',
        'imageFile' => 'image',
    ];

    /** @var list<string> */
    private const array PASSWORD_CHAIN_METHODS = [
        'letters',
        'mixedCase',
        'numbers',
        'symbols',
        'uncompromised',
        'max',
    ];

    /** @var list<string> */
    private const array EMAIL_CHAIN_METHODS = [
        'rfcCompliant',
        'strict',
        'validateMxRecord',
        'preventSpoofing',
        'withNativeValidation',
    ];

    /**
     * Rules whose fluent signature is `string $field, ...$values`. Spread is
     * preservable only at position >= 2 — the `$field` parameter must be
     * statically present so the converted call can never arity-fail at
     * rules() construction when the runtime spread yields an empty list.
     *
     * @var list<string>
     */
    private const array FIELD_VALUES_VARIADIC_RULES = [
        'requiredIf', 'requiredUnless',
        'excludeIf', 'excludeUnless',
        'prohibitedIf', 'prohibitedUnless',
        'presentIf', 'presentUnless',
        'missingIf', 'missingUnless',
    ];

    /**
     * Rules whose fluent signature is `string ...$fields`. Spread is
     * preservable at any position >= 1 — entire parameter list is variadic.
     *
     * @var list<string>
     */
    private const array PURE_FIELDS_VARIADIC_RULES = [
        'requiredWith', 'requiredWithAll', 'requiredWithout', 'requiredWithoutAll',
        'presentWith', 'presentWithAll',
        'missingWith', 'missingWithAll',
        'prohibits',
    ];

    /**
     * Conditional rules whose fluent method emits `name:` . <single string arg>
     * with nothing appended — so feeding a dynamic Concat tail as ONE argument
     * reproduces the native `'name:' . <tail>` rule string exactly.
     *
     * Two safe shapes:
     *  - pure variadic (`string ...$fields` → `name:` . implode(',', $fields));
     *    a single arg implodes to itself, no trailing separator.
     *  - single field (`string $field` → `name:` . $field, optional message
     *    arg untouched).
     *
     * DELIBERATELY EXCLUDES the `*If`/`*Unless` family (`requiredIf`,
     * `excludeUnless`, `presentIf`, `missingUnless`, …). Those build
     * `name:` . $field . ',' . serializeValues($values) — the `,` is appended
     * unconditionally, so a single whole-tail argument (empty `$values`) emits a
     * spurious trailing comma (`required_if:status,active,`) that Laravel parses
     * as an extra empty match value, diverging from the native string. Those
     * rules fall through to the `->rule(<concat>)` escape hatch, which is always
     * exact.
     *
     * @var list<string>
     */
    private const array CONCAT_SAFE_CONDITIONAL_RULES = [
        // pure variadic (`name:` . implode(',', $fields)) — every entry of
        // PURE_FIELDS_VARIADIC_RULES qualifies; reused so the two stay in sync.
        ...self::PURE_FIELDS_VARIADIC_RULES,
        // single field — `name:` . $field (no values appended)
        'requiredIfAccepted', 'requiredIfDeclined',
        'prohibitedIfAccepted', 'prohibitedIfDeclined',
        'excludeWith', 'excludeWithout',
    ];

    /**
     * Per-type whitelists of methods safe to pass through from Rule:: factory chains.
     *
     * @var array<string, list<string>>
     */
    private const array FACTORY_CHAIN_WHITELISTS = [
        'string' => ['alpha', 'alphaDash', 'alphaNumeric', 'ascii', 'between', 'doesntEndWith', 'doesntStartWith', 'endsWith', 'exactly', 'lowercase', 'max', 'min', 'startsWith', 'uppercase'],
        'numeric' => ['between', 'decimal', 'different', 'digits', 'digitsBetween', 'greaterThan', 'greaterThanOrEqualTo', 'lessThan', 'lessThanOrEqualTo', 'max', 'maxDigits', 'min', 'minDigits', 'multipleOf', 'same', 'exactly'],
        'date' => ['format', 'beforeToday', 'afterToday', 'todayOrBefore', 'todayOrAfter', 'before', 'after', 'beforeOrEqual', 'afterOrEqual', 'between', 'betweenOrEqual', 'dateEquals', 'same', 'different'],
        'email' => ['rfcCompliant', 'strict', 'validateMxRecord', 'preventSpoofing', 'withNativeValidation', 'max', 'confirmed', 'same', 'different'],
        'file' => ['min', 'max', 'between', 'exactly', 'extensions', 'mimes', 'mimetypes'],
        'image' => ['min', 'max', 'between', 'exactly', 'extensions', 'mimes', 'mimetypes', 'allowSvg', 'width', 'height', 'minWidth', 'maxWidth', 'minHeight', 'maxHeight', 'ratio'],
    ];

    /**
     * Set by `convertArrayToFluentRule` for the duration of one array
     * conversion. Gates the constructor-form rule-object recognition
     * (`new Password(...)`, `new Rule\Unique(...)`, `new Rule\Exists(...)`):
     * those shapes are only used inside `#[Validate([...])]` attributes
     * because const-expr forbids the static-factory form in attribute args.
     * Detecting them globally would risk silently rewriting intentionally
     * constructor-form code in regular `rules()` arrays — scope leak raised
     * when this conversion was originally parked. The parent rector knows
     * its own context (attribute vs method), so passing it in as state is
     * cheaper and more reliable than walking `AttributeKey::PARENT_NODE`
     * (which Rector 2.x no longer populates by default).
     */
    private bool $inAttributeContext = false;

    /**
     * Set by `convertArrayToFluentRule` for one array conversion: the field's
     * rules array when `Rule::when` / `Rule::unless` may convert, else null.
     * Only a literal key without `*` allows it, because fluent-validation
     * keeps unvalidated keys in `validated()` when a wildcard rule holds
     * `ConditionalRules`. A field with `bail` or an `exclude*` rule never
     * allows it (see `hasOrderSensitiveRule()`).
     */
    private ?Array_ $conditionalRulesField = null;

    /**
     * 1.19.0 sibling-token promotion (array-form): if the resolved type
     * has any promoting modifier siblings (`['string', 'ipv4']` →
     * `ipv4` factory), return the new type + the promoter's index.
     * Returns null when no promotion applies.
     *
     * @return array{type: string, index: int|string}|null
     */
    private function tryPromoteToSiblingFactory(string $type, Array_ $rulesArray): ?array
    {
        if (! isset(self::TYPE_PROMOTING_MODIFIERS[$type])) {
            return null;
        }

        $promoters = self::TYPE_PROMOTING_MODIFIERS[$type];

        foreach ($rulesArray->items as $index => $arrayItem) {
            if (! $arrayItem instanceof ArrayItem) {
                continue;
            }

            if (! $arrayItem->value instanceof String_) {
                continue;
            }

            $parsed = $this->parseRulePart($arrayItem->value->value);
            $normalized = $this->normalizeRuleName($parsed['name']);

            if (in_array($normalized, $promoters, true) && $parsed['args'] === null) {
                return ['type' => $normalized, 'index' => $index];
            }
        }

        return null;
    }

    /**
     * Pass 1: Pre-scan a rules array for the FIRST item that resolves
     * to a typed factory. Returns the resolved type + the position so
     * Pass 2 can fold the type item into the factory call. Returns
     * null when an item is malformed (non-ArrayItem, spread).
     *
     * Type detection order, first match wins:
     * 1. String token (`'string'`, `'email'`, …) → `TYPE_MAP` lookup.
     * 2. Password new/static call chain.
     * 3. `Rule::` factory chain.
     * 4. Email rule object (`Email::default()`, `new Email()` …).
     *
     * Subsequent items are processed in Pass 2 by `classifyAndChain`.
     *
     * Sibling-token promotion only applies to types resolved via plain
     * string token — `typeKind` carries that source so the promotion
     * pass can refuse to fire on chain-derived types (Password / Rule::
     * factory / Email rule object), which would otherwise lose the
     * extracted chain ops when their source item is superseded.
     *
     * @return array{type: ?string, typeIndex: int|string|null, typeKind: ?string, typeChainOps: list<array{name: string, args: list<Arg>}>, typeFactoryArgs: list<Arg>}|null
     */
    private function detectArrayRuleType(Array_ $rulesArray): ?array
    {
        $type = null;
        $typeIndex = null;
        $typeKind = null;

        /** @var list<array{name: string, args: list<Arg>}> */
        $typeChainOps = [];

        /** @var list<Arg> */
        $typeFactoryArgs = [];

        foreach ($rulesArray->items as $index => $arrayItem) {
            if (! $arrayItem instanceof ArrayItem || $arrayItem->unpack) {
                return null;
            }

            if ($arrayItem->value instanceof String_) {
                $parsed = $this->parseRulePart($arrayItem->value->value);
                $normalized = $this->normalizeRuleName($parsed['name']);

                if (isset(self::TYPE_MAP[$normalized])) {
                    $type = self::TYPE_MAP[$normalized];
                    $typeIndex = $index;
                    $typeKind = 'string_token';
                    $tokenConversion = $this->typeTokenConversion($type, $parsed['args']);

                    if ($tokenConversion === null) {
                        return null;
                    }

                    $typeFactoryArgs = $tokenConversion['factoryArgs'];
                    $typeChainOps = $tokenConversion['chainOps'];

                    break;
                }

                continue;
            }

            $passwordResult = $this->detectPasswordType($arrayItem->value);

            if ($passwordResult !== null) {
                $type = 'password';
                $typeIndex = $index;
                $typeKind = 'chain';
                $typeChainOps = $passwordResult['chainOps'];
                $typeFactoryArgs = $passwordResult['factoryArgs'];
                break;
            }

            $factoryResult = $this->detectRuleFactoryType($arrayItem->value);

            if ($factoryResult !== null) {
                $type = $factoryResult['type'];
                $typeIndex = $index;
                $typeKind = 'chain';
                $typeChainOps = $factoryResult['chainOps'];

                // Rule::email() is `new Email`, without the app defaults.
                if ($type === 'email') {
                    $typeFactoryArgs = $this->withoutAppEmailDefaultsArgs();
                }

                break;
            }

            $emailResult = $this->detectEmailType($arrayItem->value);

            if ($emailResult !== null) {
                $type = 'email';
                $typeIndex = $index;
                $typeKind = 'chain';
                $typeChainOps = $emailResult['chainOps'];

                if (! $emailResult['appliesAppDefaults']) {
                    $typeFactoryArgs = $this->withoutAppEmailDefaultsArgs();
                }

                break;
            }
        }

        return [
            'type' => $type,
            'typeIndex' => $typeIndex,
            'typeKind' => $typeKind,
            'typeChainOps' => $typeChainOps,
            'typeFactoryArgs' => $typeFactoryArgs,
        ];
    }

    private function convertArrayToFluentRule(Array_ $rulesArray, bool $inAttributeContext = false, bool $allowsConditionalRules = false): ?Expr
    {
        $this->inAttributeContext = $inAttributeContext;
        $this->conditionalRulesField = $allowsConditionalRules ? $rulesArray : null;

        $detection = $this->detectArrayRuleType($rulesArray);

        if ($detection === null) {
            return null;
        }

        $type = $detection['type'];

        $typeIndex = $detection['typeIndex'];
        $typeKind = $detection['typeKind'];
        $typeChainOps = $detection['typeChainOps'];
        $typeFactoryArgs = $detection['typeFactoryArgs'];

        // 1.19.0 sibling-token promotion (array-form): if the resolved
        // type has any promoting modifier siblings (`['string', 'ipv4']`
        // → `ipv4` factory), swap before the factory build. Same rationale
        // as the string-form promotion in `convertStringToFluentRule`:
        // converters must emit the final factory form directly because
        // SIMPLIFY isn't in the default set list. Only fires when type
        // came from a string-token match (chain-derived types like
        // `password`/`email` aren't in `TYPE_PROMOTING_MODIFIERS`).
        $supersededTypeIndex = null;

        // Promotion only fires when the type came from a plain string
        // token (`'string'` / `'array'`) — chain-derived types
        // (`Rule::string()->alpha()`, `new Password(...)`, `Email::default()`)
        // carry typeChainOps that get applied at typeIndex in Pass 2;
        // superseding that index would silently drop the chain ops.
        if ($type !== null && $typeKind === 'string_token') {
            $promoted = $this->tryPromoteToSiblingFactory($type, $rulesArray);

            if ($promoted !== null) {
                $supersededTypeIndex = $typeIndex;
                $type = $promoted['type'];
                $typeIndex = $promoted['index'];
            }
        }

        // Build root: FluentRule::type() with optional factory args (e.g., password($n))
        $resolvedType = $type ?? 'field';
        $expr = $this->buildFluentRuleFactory($resolvedType, $typeFactoryArgs);

        // Pass 2: Build chain in array order, inserting type chain ops at their position
        foreach ($rulesArray->items as $index => $arrayItem) {
            if (! $arrayItem instanceof ArrayItem) {
                return null;
            }

            // The original type token (now superseded by a promoter)
            // is dropped from the chain — its semantic role is owned
            // by the promoted factory. Skip without invoking
            // classifyAndChain to avoid the escape-hatch fallback.
            if ($index === $supersededTypeIndex) {
                continue;
            }

            // At the type element's position, apply its chain ops (from Password/Rule factory)
            if ($index === $typeIndex) {
                foreach ($typeChainOps as $op) {
                    $expr = $this->withFluentNewline(new MethodCall($expr, new Identifier($op['name']), $op['args']));
                }

                continue;
            }

            $result = $this->classifyAndChain($expr, $arrayItem->value, $resolvedType);

            if (! $result instanceof Expr) {
                return null;
            }

            $expr = $result;
        }

        return $expr;
    }

    // ─── Element classification ──────────────────────────────────────────

    private function classifyAndChain(Expr $expr, Expr $value, string $type): ?Expr
    {
        if ($value instanceof String_) {
            $parsed = $this->parseRulePart($value->value);
            $normalized = $this->normalizeRuleName($parsed['name']);

            // If modifier isn't valid for this type, use ->rule('name:args') escape hatch
            if (! $this->isModifierValidForType($type, $normalized)) {
                return $this->wrapInRuleCall($expr, $value);
            }

            $methodCall = $this->buildModifierCall($expr, $normalized, $parsed['args'], $type);

            // No typed call for this modifier/argument → escape hatch instead of bail
            return $methodCall ?? $this->wrapInRuleCall($expr, $value);
        }

        if ($value instanceof StaticCall) {
            return $this->classifyStaticCall($expr, $value, $type);
        }

        // MethodCall: could be a chained Rule::unique/exists or Password chain
        if ($value instanceof MethodCall) {
            return $this->classifyMethodCall($expr, $value);
        }

        // Nested array tuple: ['required_if', $field, $value] or ['max', $expr]
        if ($value instanceof Array_) {
            return $this->classifyArrayTuple($expr, $value, $type);
        }

        if ($value instanceof New_) {
            // Attribute context: `new Rule\Unique(...)` / `new Rule\Exists(...)`
            // are the ctor-form equivalents of the `Rule::unique(...)` /
            // `Rule::exists(...)` static calls that `classifyStaticCall`
            // already folds into `->unique(...)` / `->exists(...)`. Same
            // scope-leak concern as Password: only convert when we know
            // the array is inside `#[Validate([...])]`.
            if ($this->inAttributeContext) {
                $converted = $this->convertNewRuleObjectPassthrough($expr, $value, $type);

                if ($converted instanceof MethodCall) {
                    return $converted;
                }
            }

            return $this->wrapInRuleCall($expr, $value);
        }

        if ($value instanceof Closure || $value instanceof ArrowFunction) {
            return $this->wrapInRuleCall($expr, $value);
        }

        // Dynamically-built rule string: `'required_if_accepted:' . $field`.
        // A Concat always evaluates to a string, so it is a valid rule string
        // — lower it to the native fluent method when the rule name is
        // statically determinable, else keep it via the ->rule() escape hatch.
        if ($value instanceof Concat) {
            return $this->classifyConcatRuleString($expr, $value, $type);
        }

        return null;
    }

    /**
     * Lower a dynamically-built rule string (`'required_if_accepted:' . $field`,
     * `'regex:' . $pattern`, `'same:' . self::OTHER`) to a fluent method call
     * when the rule name is a statically-determinable leading literal and the
     * rule takes the post-colon tail as a single verbatim string argument.
     * Falls back to the `->rule(<concat>)` escape hatch otherwise.
     *
     * Why a Concat is always safe to pass as ONE string argument:
     *  - A `.` expression is provably string-typed, so it can never bind to a
     *    conditional method's `Closure|bool` overload — only the field-string
     *    overload is reachable, matching the native `'name:' . <dynamic>`
     *    string-rule semantics exactly (no overload-ambiguity bail needed,
     *    unlike the array-tuple path).
     *  - Comma-separated rules (`requiredIf`, `requiredIfAccepted`, …)
     *    reconstitute `name:` . implode(',', $args); passing the whole tail as
     *    one string yields the identical rule string whether or not the runtime
     *    value contains commas (`implode(',', ['a,b'])` === `'a,b'`).
     */
    private function classifyConcatRuleString(Expr $expr, Concat $concat, string $type): Expr
    {
        $operands = $this->flattenConcat($concat);
        $first = $operands[0];

        // The rule name must live in a leading string literal carrying the
        // `name:` delimiter — otherwise the rule name isn't statically known
        // and the whole expression stays in the ->rule() escape hatch.
        // `parseRulePart` returns a null `args` when there is no colon.
        if ($first instanceof String_) {
            $parsed = $this->parseRulePart($first->value);
            $normalized = $this->normalizeRuleName($parsed['name']);

            if ($parsed['args'] !== null && $parsed['name'] !== '' && $this->isConcatConvertibleRule($type, $normalized)) {
                $argExpr = $this->rebuildConcatArg($parsed['args'], array_slice($operands, 1));

                if ($argExpr instanceof Expr) {
                    return $this->withFluentNewline(new MethodCall($expr, new Identifier($normalized), [new Arg($argExpr)]));
                }
            }
        }

        // Not statically lowerable to a native method — keep the dynamic rule
        // string verbatim via the escape hatch (`->rule('name:' . $field)`),
        // which is exactly equivalent to it being a native array element.
        return $this->wrapInRuleCall($expr, $concat);
    }

    /**
     * Whether a rule whose argument arrives as a dynamic Concat tail can be
     * lowered to a native fluent method. Limited to rules whose fluent method
     * emits `name:` . <single string arg> with nothing appended, so passing the
     * whole tail as one argument reconstitutes `name:<tail>` exactly: the
     * concat-safe conditional subset plus the single-string-argument rules.
     * Numeric / array-valued rules (`min`, `in`, …) and the `,`-appending
     * `*If`/`*Unless` family are excluded — see CONCAT_SAFE_CONDITIONAL_RULES.
     */
    private function isConcatConvertibleRule(string $type, string $normalized): bool
    {
        if (! $this->isModifierValidForType($type, $normalized)) {
            return false;
        }

        return in_array($normalized, self::CONCAT_SAFE_CONDITIONAL_RULES, true)
            || in_array($normalized, self::STRING_ARG_RULES, true)
            || in_array($normalized, self::SINGLE_STRING_ARG_RULES, true);
    }

    /**
     * Flatten a left-associative Concat tree into its operands in source order.
     * Mirrors `GroupWildcardRulesToEachRector::flattenConcat`.
     *
     * @return list<Expr>
     */
    private function flattenConcat(Expr $node): array
    {
        if ($node instanceof Concat) {
            return [...$this->flattenConcat($node->left), ...$this->flattenConcat($node->right)];
        }

        return [$node];
    }

    /**
     * Reassemble the rule's argument expression from the post-colon literal
     * tail (when non-empty) plus the remaining concat operands, folded
     * left→right.
     *
     * String-coercion safety: the original element is a `.` expression, which
     * coerces every operand to string. The rebuilt argument preserves that
     * coercion only when it is itself a `Concat` (has a `.`) or a string
     * literal. A bare single non-literal operand (`'same:' . $field` →
     * `$field`) would hand the fluent method the raw runtime value — losing
     * the coercion and risking a `TypeError` against the method's `string`
     * parameter under `declare(strict_types=1)`. In that one case return null
     * so the caller keeps the exact original concat via the `->rule(<concat>)`
     * escape hatch. (Flagged by codex-review, 2026-06-08.)
     *
     * @param  list<Expr>  $restOperands
     */
    private function rebuildConcatArg(string $tailLiteral, array $restOperands): ?Expr
    {
        $parts = [];

        if ($tailLiteral !== '') {
            $parts[] = new String_($tailLiteral);
        }

        foreach ($restOperands as $operand) {
            $parts[] = $operand;
        }

        if ($parts === []) {
            return null;
        }

        // Single operand that isn't a string literal → not provably string-
        // typed (the `.` coercion is gone). Bail to the escape hatch.
        if (count($parts) === 1 && ! $parts[0] instanceof String_) {
            return null;
        }

        $expr = $parts[0];

        for ($i = 1, $count = count($parts); $i < $count; ++$i) {
            $expr = new Concat($expr, $parts[$i]);
        }

        return $expr;
    }

    private function classifyStaticCall(Expr $expr, StaticCall $staticCall, string $type): ?Expr
    {
        $className = $this->getName($staticCall->class);
        $methodName = $this->getName($staticCall->name);

        if ($methodName === null) {
            return null;
        }

        // Rule:: passthrough methods (in, notIn, unique, exists, enum, contains, doesntContain)
        if ($className === Rule::class
            && in_array($methodName, self::RULE_PASSTHROUGH_METHODS, true)) {
            return $this->convertRulePassthrough($expr, $staticCall, $methodName, $type);
        }

        // Presence conditionals (requiredIf / excludeIf / prohibitedIf): fold
        // the unambiguous closure/bool form into the dedicated fluent method
        // (`->requiredIf(fn)`), which is the intended idiom and exactly
        // equivalent. Ambiguous argument shapes bail — see
        // convertPresenceConditional(). Lowercase the method name because PHP
        // static method calls are case-insensitive.
        $lowerMethod = strtolower($methodName);

        if ($className === Rule::class
            && isset(self::RULE_FACADE_PRESENCE_CONDITIONALS[$lowerMethod])) {
            return $this->convertPresenceConditional(
                $expr,
                $staticCall,
                self::RULE_FACADE_PRESENCE_CONDITIONALS[$lowerMethod],
            );
        }

        if ($className === Rule::class
            && in_array($lowerMethod, self::RULE_FACADE_COMPOSITE_BUILDERS, true)) {
            return null;
        }

        if ($className === Rule::class
            && in_array($lowerMethod, self::RULE_FACADE_CONDITIONAL_BUILDERS, true)
            && (! $this->conditionalRulesField instanceof Array_
                || $this->hasOrderSensitiveRule($this->conditionalRulesField)
                || ! $this->hasSafeConditionalBranches($staticCall))) {
            return null;
        }

        // Any other Rule:: or non-Rule static call → wrap in ->rule()
        return $this->wrapInRuleCall($expr, $staticCall);
    }

    /**
     * Whether a `Rule::when(<condition>, <rules>, <default>)` call is safe to
     * wrap in `->rule()`: positional arguments only, a condition PHPStan proves
     * is not callable (a callable condition runs at a different moment in the
     * fluent form), and both rule branches are literal strings, literal arrays
     * of strings, `['rule', ...]` tuples or `Rule::` passthrough calls, none of
     * them an unsafe rule.
     */
    private function hasSafeConditionalBranches(StaticCall $staticCall): bool
    {
        $count = count($staticCall->args);

        if (! $staticCall->name instanceof Identifier || $count < 2 || $count > 3) {
            return false;
        }

        foreach ($staticCall->args as $index => $arg) {
            if (! $arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                return false;
            }

            if ($index === 0 && ! $this->getType($arg->value)->isCallable()->no()) {
                return false;
            }

            if ($index > 0 && ! $this->isSafeConditionalBranch($arg->value)) {
                return false;
            }
        }

        return true;
    }

    private function isSafeConditionalBranch(Expr $branch): bool
    {
        if ($branch instanceof String_) {
            return $this->isSafeConditionalRuleString($branch->value);
        }

        if (! $branch instanceof Array_) {
            return false;
        }

        foreach ($branch->items as $item) {
            if (! $item instanceof ArrayItem || $item->key instanceof Expr || $item->unpack || ! $this->isSafeConditionalBranchItem($item->value)) {
                return false;
            }
        }

        return true;
    }

    private function isSafeConditionalBranchItem(Expr $value): bool
    {
        if ($value instanceof String_) {
            return $this->isSafeConditionalRuleString($value->value);
        }

        if ($value instanceof Array_) {
            foreach ($value->items as $tupleItem) {
                if (! $tupleItem instanceof ArrayItem || $tupleItem->key instanceof Expr || $tupleItem->unpack) {
                    return false;
                }
            }

            $first = $value->items[0] ?? null;

            return $first instanceof ArrayItem && $first->value instanceof String_
                && $this->isSafeConditionalRuleString($first->value->value);
        }

        return $value instanceof StaticCall
            && $value->class instanceof Name
            && $value->name instanceof Identifier
            && $this->getName($value->class) === Rule::class
            && in_array($value->name->toLowerString(), array_map(strtolower(...), self::RULE_PASSTHROUGH_METHODS), true);
    }

    private function isSafeConditionalRuleString(string $rules): bool
    {
        foreach (explode('|', $rules) as $rule) {
            $name = $this->normalizedRuleName(explode(':', $rule, 2)[0]);

            if ($name === '') {
                return false;
            }

            foreach (self::CONDITIONAL_BRANCH_UNSAFE_RULE_PREFIXES as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Laravel reads `_required`, `required_if` and `RequiredIf` the same way (`Str::studly`). */
    private function normalizedRuleName(string $name): string
    {
        return strtolower(str_replace(['_', '-', ' '], '', trim($name)));
    }

    /**
     * Whether the field has a rule whose position relative to the conditional
     * changes the result: `bail` or an `exclude*` rule. The fluent chain moves
     * the conditional after the string rules. A sibling whose rule name cannot
     * be read statically counts as order-sensitive.
     */
    private function hasOrderSensitiveRule(Array_ $rulesArray): bool
    {
        foreach ($rulesArray->items as $item) {
            if (! $item instanceof ArrayItem) {
                return true;
            }

            $value = $item->value;

            if ($value instanceof Array_) {
                $first = $value->items[0] ?? null;
                $value = $first instanceof ArrayItem ? $first->value : null;
            }

            while ($value instanceof Concat) {
                $value = $value->left;
            }

            if ($value instanceof StaticCall) {
                if (! $value->name instanceof Identifier || str_starts_with($value->name->toLowerString(), 'exclude')) {
                    return true;
                }

                continue;
            }

            if ($value instanceof New_) {
                continue;
            }

            if (! $value instanceof String_) {
                return true;
            }

            foreach (explode('|', $value->value) as $rule) {
                $name = $this->normalizedRuleName(explode(':', $rule, 2)[0]);

                if ($name === 'bail' || str_starts_with($name, 'exclude')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Fold `Rule::requiredIf(<closure|bool>)` (and the other five presence
     * conditionals) into the dedicated fluent method `->requiredIf(<arg>)`.
     *
     * Only the unambiguous closure / bool-literal condition form is converted:
     * it maps exactly onto the fluent method's `Closure|bool` branch
     * (`new RequiredIf($condition)`). Any other argument shape — a variable or
     * other expression whose runtime type we cannot prove — is ambiguous,
     * because the same fluent method reads a *string* argument as a FIELD NAME
     * (`required_if:field,…`). Rather than risk that divergence we bail
     * (`return null`), leaving the original native rules array untouched.
     *
     * (A `nullable` + required-family combination was unsafe to convert on
     * fluent-validation <= 1.26, where the self-validation null short-circuit
     * dropped the requirement; the `^1.27.2` floor fixes that for every form,
     * so no `nullable` guard is needed here.)
     */
    private function convertPresenceConditional(Expr $expr, StaticCall $staticCall, string $fluentMethod): ?Expr
    {
        // The Rule:: presence builders take exactly one condition argument.
        if (count($staticCall->args) !== 1) {
            return null;
        }

        $arg = $staticCall->args[0];

        if (! $arg instanceof Arg || $arg->unpack) {
            return null;
        }

        $condition = $arg->value;

        $isClosure = $condition instanceof Closure || $condition instanceof ArrowFunction;
        $isBoolLiteral = $condition instanceof ConstFetch
            && in_array(strtolower($this->getName($condition->name) ?? ''), ['true', 'false'], true);

        if (! $isClosure && ! $isBoolLiteral) {
            return null;
        }

        return $this->withFluentNewline(new MethodCall($expr, new Identifier($fluentMethod), [new Arg($condition)]));
    }

    /**
     * Convert a nested array tuple like ['required_if', $field, $value] to a fluent method call.
     * Conditional rules with safe args → ->requiredIf($field, $value).
     * Tuples with unsafe args (enums, complex expressions) → bail on entire rule array.
     * Other tuples with safe args → ->rule(['name', $arg1]) escape hatch.
     */
    private function classifyArrayTuple(Expr $expr, Array_ $tuple, string $type): ?Expr
    {
        if ($tuple->items === []) {
            return null;
        }

        $firstItem = $tuple->items[0];

        if (! $firstItem instanceof ArrayItem || ! $firstItem->value instanceof String_) {
            return null; // Bail — can't determine rule name
        }

        $ruleName = $this->normalizeRuleName($firstItem->value->value);
        $spreadResult = $this->classifyTupleSpread($tuple, $ruleName);

        if ($spreadResult === null) {
            return null;
        }

        $hasSpread = $spreadResult['hasSpread'];

        // COMMA_SEPARATED conditional rules (requiredIf/excludeUnless/…) have
        // overloaded fluent signatures (`Closure|bool|string $field`, etc.),
        // so args must pass the strict whitelist to avoid silently switching
        // between the field-comparison and closure/bool branches. A strict
        // fail here falls through to the permissive paths below, where a
        // non-COMMA lowering or the ->rule() escape hatch may still apply.
        if (in_array($ruleName, self::COMMA_SEPARATED_ARGS_RULES, true)
            && $this->isModifierValidForType($type, $ruleName)
            && $this->allTupleArgsSafe($tuple)) {
            $args = [];

            for ($i = 1, $count = count($tuple->items); $i < $count; ++$i) {
                /** @var ArrayItem $item */
                $item = $tuple->items[$i];
                // Skip adaptEnumArg on spread targets: a spread-target
                // ClassConstFetch (e.g. `Class::ARRAY_CONST`) must be an
                // iterable constant, not a BackedEnum case — wrapping it
                // in ->value would break the emitted code.
                $value = $item->unpack ? $item->value : $this->adaptEnumArg($item->value);
                $args[] = new Arg($value, byRef: false, unpack: $item->unpack);
            }

            return $this->withFluentNewline(new MethodCall($expr, new Identifier($ruleName), $args));
        }

        // Defense-in-depth: spread only survives the COMMA_SEPARATED emit
        // arm. If we reach here with $hasSpread, the escape-hatch paths
        // below (->rule() rebuild, single-modifier lowering) cannot safely
        // reconstruct the spread, so bail.
        if ($hasSpread) {
            return null;
        }

        // Other tuples with safe args: ['max', 1.5] on a string → ->rule(['max', 1.5])
        // But if the tuple contains foreign class constants (BackedEnums),
        // ->rule() would fail because it implode()s the params. Bail instead.
        if ($this->tupleHasForeignClassConst($tuple)) {
            return null;
        }

        // Permissive arg check for fluent-method lowering and the ->rule()
        // escape hatch: accepts any scalar-capable Expr (Ternary, MethodCall,
        // FuncCall, PropertyFetch, Match_, etc.) while still rejecting
        // object/callable/array producers and side-effectful mutators.
        if (! $this->allTupleArgsEmittable($tuple)) {
            return null;
        }

        // Try to lower the tuple directly to a fluent method call
        // (['max', 65535] → ->max(65535), ['between', 3, 100] → ->between(3, 100)).
        // Only proceed when the rule is valid for the factory type; otherwise
        // the tuple falls through to the ->rule() escape hatch below.
        //
        // COMMA_SEPARATED rules skip the fluent-lowering path: if we reached
        // here with a COMMA_SEPARATED rule name, the strict whitelist failed
        // earlier. Emitting `->requiredIf($dynamicArg)` via this generic path
        // would bypass the overload-ambiguity guard (`Closure|bool|string
        // $field`), producing different runtime semantics than the source
        // array-tuple. Fall through to `->rule([...])` escape hatch instead.
        if ($this->isModifierValidForType($type, $ruleName)
            && ! in_array($ruleName, self::COMMA_SEPARATED_ARGS_RULES, true)) {
            $argExprs = [];

            for ($i = 1, $count = count($tuple->items); $i < $count; ++$i) {
                /** @var ArrayItem $item */
                $item = $tuple->items[$i];
                $argExprs[] = $item->value;
            }

            $fluentCall = $this->buildModifierCallFromTupleExprArgs($expr, $ruleName, $argExprs, $type);

            if ($fluentCall instanceof MethodCall) {
                return $fluentCall;
            }
        }

        return $this->wrapInRuleCall($expr, $tuple);
    }

    private function tupleHasForeignClassConst(Array_ $tuple): bool
    {
        for ($i = 1, $count = count($tuple->items); $i < $count; ++$i) {
            $item = $tuple->items[$i];

            if (! $item instanceof ArrayItem) {
                continue;
            }

            if ($item->value instanceof ClassConstFetch
                && $item->value->class instanceof Name
                && ! in_array(strtolower($item->value->class->toString()), ['self', 'static', 'parent'], true)
                && $this->getName($item->value->name) !== 'class') {
                return true;
            }
        }

        return false;
    }

    private function classifyMethodCall(Expr $expr, MethodCall $methodCall): Expr
    {
        // Try to convert chained Rule::unique/exists to fluent callback form
        $dbResult = $this->convertChainedDatabaseRule($expr, $methodCall);

        if ($dbResult instanceof Expr) {
            return $dbResult;
        }

        // All other MethodCall chains → wrap in ->rule()
        return $this->wrapInRuleCall($expr, $methodCall);
    }

    // ─── Password chain detection ────────────────────────────────────────

    /**
     * Detect if an expression is an Email rule object and extract chain ops.
     * Matches: `Email::default()`, `new Email()`, `Email::default()->strict()`, `(new Email())->rfcCompliant()`
     *
     * `appliesAppDefaults` is true only for `Email::default()` and its static
     * shortcuts, which read `Email::defaults()`; `new Email()` does not.
     *
     * @return array{chainOps: list<array{name: string, args: list<Arg>}>, appliesAppDefaults: bool}|null
     */
    private function detectEmailType(Expr $expr): ?array
    {
        $chainCalls = [];
        $root = $expr;

        // Unwrap method chain
        while ($root instanceof MethodCall) {
            $methodName = $this->getName($root->name);

            if ($methodName === null || ! in_array($methodName, self::EMAIL_CHAIN_METHODS, true)) {
                return null; // Unknown method in chain → bail
            }

            /** @var list<Arg> $args */
            $args = $root->args;
            array_unshift($chainCalls, ['name' => $methodName, 'args' => $args]);
            $root = $root->var;
        }

        // Root must be Email::default()/::required()/::sometimes() OR new Email(...)
        if ($root instanceof StaticCall) {
            if ($this->getName($root->class) !== Email::class) {
                return null;
            }

            $factoryMethod = $this->getName($root->name);
            $staticFactories = ['default', 'required', 'sometimes'];

            if (! in_array($factoryMethod, $staticFactories, true)) {
                return null;
            }

            $chainOps = match ($factoryMethod) {
                'required' => [['name' => 'required', 'args' => []]],
                'sometimes' => [['name' => 'sometimes', 'args' => []]],
                default => [],
            };

            return ['chainOps' => [...$chainOps, ...$chainCalls], 'appliesAppDefaults' => true];
        }

        if ($root instanceof New_) {
            if (! $root->class instanceof Name) {
                return null;
            }

            if ($this->getName($root->class) !== Email::class) {
                return null;
            }

            return ['chainOps' => $chainCalls, 'appliesAppDefaults' => false];
        }

        return null;
    }

    /**
     * Detect if an expression is a Password chain and extract type + chain ops + factory args.
     *
     * @return array{chainOps: list<array{name: string, args: list<Arg>}>, factoryArgs: list<Arg>}|null
     */
    private function detectPasswordType(Expr $expr): ?array
    {
        // `new Password($n)` inside `#[Validate([...])]`: const-expr forbids
        // `Password::min($n)` in attribute args, so consumers reach for the
        // constructor. Map it back to the same factory shape we produce for
        // the static-factory form. Gated on `inAttributeContext` so
        // `rules()`-array code that uses the constructor form intentionally
        // isn't silently rewritten.
        if ($expr instanceof New_ && $this->inAttributeContext) {
            return $this->detectPasswordNewExpr($expr);
        }

        $unwrapped = $this->unwrapMethodChain($expr);

        if ($unwrapped === null) {
            if (! $expr instanceof StaticCall) {
                return null;
            }

            $unwrapped = ['root' => $expr, 'calls' => []];
        }

        $root = $unwrapped['root'];

        if ($this->getName($root->class) !== Password::class) {
            return null;
        }

        $factoryMethod = $this->getName($root->name);

        if (! in_array($factoryMethod, ['min', 'default', 'required', 'sometimes'], true)) {
            return null;
        }

        // Factory args: Password::min($n) → FluentRule::password($n)
        $factoryArgs = [];

        if ($factoryMethod === 'min' && $root->args !== [] && $root->args[0] instanceof Arg) {
            $factoryArgs = [$root->args[0]];
        }

        // Password::required() / ::sometimes() → chain ops
        $chainOps = match ($factoryMethod) {
            'required' => [['name' => 'required', 'args' => []]],
            'sometimes' => [['name' => 'sometimes', 'args' => []]],
            default => [],
        };

        // Walk chain methods
        foreach ($unwrapped['calls'] as $call) {
            if ($call['name'] === 'rules') {
                return null; // Bail — dynamic rules
            }

            if (! in_array($call['name'], self::PASSWORD_CHAIN_METHODS, true)) {
                return null; // Unknown method → bail
            }

            $chainOps[] = $call;
        }

        return ['chainOps' => $chainOps, 'factoryArgs' => $factoryArgs];
    }

    // ─── Rule:: factory chain detection ──────────────────────────────────

    /**
     * Detect if an expression is a Rule:: factory chain and extract type + chain ops.
     *
     * @return array{type: string, chainOps: list<array{name: string, args: list<Arg>}>}|null
     */
    private function detectRuleFactoryType(Expr $expr): ?array
    {
        $unwrapped = $this->unwrapMethodChain($expr);

        if ($unwrapped === null) {
            if (! $expr instanceof StaticCall) {
                return null;
            }

            $unwrapped = ['root' => $expr, 'calls' => []];
        }

        $root = $unwrapped['root'];

        if ($this->getName($root->class) !== Rule::class) {
            return null;
        }

        $factoryMethod = $this->getName($root->name);

        if ($factoryMethod === null || ! in_array($factoryMethod, self::RULE_FACTORY_METHODS, true)) {
            return null;
        }

        $type = self::RULE_FACTORY_TYPE_MAP[$factoryMethod];
        $chainOps = [];

        // Handle imageFile($allowSvg) → image() + allowSvg()
        if ($factoryMethod === 'imageFile' && ($root->args !== [] && $root->args[0] instanceof Arg && $this->isTrueValue($root->args[0]->value))) {
            $chainOps[] = ['name' => 'allowSvg', 'args' => []];
        }

        // Walk chain methods with per-type whitelist. $type at this point is
        // one of the TYPE_MAP values ('string', 'numeric', 'date', 'email',
        // 'file', 'image'), all of which are keys on FACTORY_CHAIN_WHITELISTS.
        $whitelist = self::FACTORY_CHAIN_WHITELISTS[$type];

        foreach ($unwrapped['calls'] as $call) {
            $result = $this->applyFactoryChainCall($call, $type, $whitelist);

            if ($result === null) {
                return null;
            }

            $type = $result['type'];

            if ($result['op'] !== null) {
                $chainOps[] = $result['op'];
            }
        }

        return ['type' => $type, 'chainOps' => $chainOps];
    }

    /**
     * Classify one call in a Rule:: factory chain. Returns the (possibly
     * updated) type and the chain op to append (or null if the call only
     * mutates type without emitting an op, e.g. `Rule::numeric()->integer()`
     * which upgrades the type but doesn't append a method call).
     *
     * @param  array{name: string, args: list<Arg>}  $call
     * @param  list<string>  $whitelist
     * @return array{type: string, op: array{name: string, args: list<Arg>}|null}|null
     */
    private function applyFactoryChainCall(array $call, string $type, array $whitelist): ?array
    {
        // Rule::numeric()->integer() → FluentRule::integer()
        if ($type === 'numeric' && $call['name'] === 'integer') {
            if ($call['args'] !== []) {
                return null; // integer(true) for strict mode → bail
            }

            return ['type' => 'integer', 'op' => null];
        }

        if (! in_array($call['name'], $whitelist, true)) {
            return null; // Unknown method → bail
        }

        // Adapt extensions() array arg to individual args for variadic
        if ($call['name'] === 'extensions' && $this->hasArrayArg($call['args'])) {
            $adapted = $this->unpackArrayArg($call['args']);

            if ($adapted === null) {
                return null;
            }

            return ['type' => $type, 'op' => ['name' => 'extensions', 'args' => $adapted]];
        }

        return ['type' => $type, 'op' => $call];
    }

    // ─── Chained database rules ─────────────────────────────────────────

    /**
     * Convert Rule::unique('table')->ignore($id) to ->unique('table', null, fn ($rule) => $rule->ignore($id)).
     * Returns null if the expression is not a chained database rule.
     */
    private function convertChainedDatabaseRule(Expr $chain, MethodCall $methodCall): ?Expr
    {
        $unwrapped = $this->unwrapMethodChain($methodCall);

        if ($unwrapped === null) {
            return null;
        }

        $root = $unwrapped['root'];
        $calls = $unwrapped['calls'];

        if ($this->getName($root->class) !== Rule::class) {
            return null;
        }

        $rootMethod = $this->getName($root->name);

        if ($rootMethod !== 'unique' && $rootMethod !== 'exists') {
            return null;
        }

        if ($calls === []) {
            return null; // No chain — handled by passthrough
        }

        // Extract table and column args from the root StaticCall
        $fluentArgs = [];

        // First arg: table (required)
        if ($root->args === [] || ! $root->args[0] instanceof Arg) {
            return null;
        }

        $fluentArgs[] = $root->args[0];

        // Second arg: column (optional — pass null if absent to make room for callback)
        if (isset($root->args[1]) && $root->args[1] instanceof Arg) {
            $fluentArgs[] = $root->args[1];
        } else {
            $fluentArgs[] = new Arg(new ConstFetch(new Name('null')));
        }

        // Build the arrow function body: $rule->method1(...)->method2(...)
        $ruleVar = new Variable('rule');
        $callbackBody = $ruleVar;

        foreach ($calls as $call) {
            $callbackBody = $this->withFluentNewline(new MethodCall(
                $callbackBody,
                new Identifier($call['name']),
                $call['args'],
            ));
        }

        // Build: fn ($rule) => $rule->method1(...)->method2(...)
        $arrowFunction = new ArrowFunction([
            'params' => [new Param($ruleVar)],
            'expr' => $callbackBody,
        ]);

        $fluentArgs[] = new Arg($arrowFunction);

        return $this->withFluentNewline(new MethodCall($chain, new Identifier($rootMethod), $fluentArgs));
    }

    // ─── Helpers ─────────────────────────────────────────────────────────

    /**
     * Unwrap a MethodCall chain into root StaticCall + ordered method calls.
     *
     * @return array{root: StaticCall, calls: list<array{name: string, args: list<Arg>}>}|null
     */
    private function unwrapMethodChain(Expr $expr): ?array
    {
        if (! $expr instanceof MethodCall) {
            return null;
        }

        /** @var list<array{name: string, args: list<Arg>}> */
        $calls = [];
        $current = $expr;

        while ($current instanceof MethodCall) {
            $name = $this->getName($current->name);

            if ($name === null) {
                return null;
            }

            /** @var list<Arg> $args */
            $args = $current->args;
            array_unshift($calls, ['name' => $name, 'args' => $args]);
            $current = $current->var;
        }

        if (! $current instanceof StaticCall) {
            return null;
        }

        return ['root' => $current, 'calls' => $calls];
    }

    /**
     * Types that have HasEmbeddedRules (in, notIn, unique, exists, enum).
     *
     * @var list<string>
     */
    private const array TYPES_WITH_EMBEDDED_RULES = [
        'string', 'email', 'numeric', 'integer', 'date', 'field',
        'url', 'uuid', 'ulid', 'ip', // These map to StringRule which has HasEmbeddedRules
    ];

    private function convertRulePassthrough(Expr $expr, StaticCall $staticCall, string $methodName, string $type): MethodCall
    {
        // Check if this passthrough method exists on the resolved type
        $isEmbeddedRule = in_array($methodName, ['in', 'notIn', 'unique', 'exists', 'enum'], true);
        $isArrayRule = in_array($methodName, ['contains', 'doesntContain'], true);

        if ($isEmbeddedRule && ! in_array($type, self::TYPES_WITH_EMBEDDED_RULES, true)) {
            return $this->wrapInRuleCall($expr, $staticCall);
        }

        if ($isArrayRule && $type !== 'array') {
            return $this->wrapInRuleCall($expr, $staticCall);
        }

        foreach ($staticCall->args as $arg) {
            if (! $arg instanceof Arg) {
                return $this->wrapInRuleCall($expr, $staticCall);
            }

            if ($arg->value instanceof Closure || $arg->value instanceof ArrowFunction) {
                return $this->wrapInRuleCall($expr, $staticCall);
            }
        }

        /** @var list<Arg> $args */
        $args = $staticCall->args;

        return $this->withFluentNewline(new MethodCall($expr, new Identifier($methodName), $args));
    }

    private function wrapInRuleCall(Expr $chain, Expr $ruleExpr): MethodCall
    {
        return $this->withFluentNewline(new MethodCall($chain, new Identifier('rule'), [new Arg($ruleExpr)]));
    }

    /**
     * `new Password($n)` inside `#[Validate([...])]`: extract constructor args
     * as factory args so the array lowers to `FluentRule::password($n)->…`.
     * `Password::class` FQN check scopes this tightly — any other `new X()`
     * hits the escape hatch.
     *
     * @return array{chainOps: list<array{name: string, args: list<Arg>}>, factoryArgs: list<Arg>}|null
     */
    private function detectPasswordNewExpr(New_ $new): ?array
    {
        if (! $new->class instanceof Name) {
            return null;
        }

        if ($this->getName($new->class) !== Password::class) {
            return null;
        }

        foreach ($new->args as $arg) {
            if (! $arg instanceof Arg) {
                return null;
            }

            if ($arg->value instanceof Closure || $arg->value instanceof ArrowFunction) {
                return null;
            }
        }

        /** @var list<Arg> $factoryArgs */
        $factoryArgs = $new->args;

        return ['chainOps' => [], 'factoryArgs' => $factoryArgs];
    }

    /**
     * `new Rule\Unique(...)` / `new Rule\Exists(...)` in attribute context:
     * lower to the same `->unique(...)` / `->exists(...)` chain op that
     * `Rule::unique(...)` / `Rule::exists(...)` already produce via
     * `convertRulePassthrough`. Returns null when the ctor class isn't in
     * the mapped set, when the surrounding type doesn't support embedded
     * rules, or when args carry closures — caller falls back to `->rule()`.
     */
    private function convertNewRuleObjectPassthrough(Expr $chain, New_ $new, string $type): ?MethodCall
    {
        if (! $new->class instanceof Name) {
            return null;
        }

        $className = $this->getName($new->class);
        $methodName = self::NEW_RULE_OBJECT_PASSTHROUGH[$className] ?? null;

        if ($methodName === null) {
            return null;
        }

        if (! in_array($type, self::TYPES_WITH_EMBEDDED_RULES, true)) {
            return null;
        }

        foreach ($new->args as $arg) {
            if (! $arg instanceof Arg) {
                return null;
            }

            if ($arg->value instanceof Closure || $arg->value instanceof ArrowFunction) {
                return null;
            }
        }

        /** @var list<Arg> $args */
        $args = $new->args;

        return $this->withFluentNewline(new MethodCall($chain, new Identifier($methodName), $args));
    }

    /**
     * Walk tuple items once, validating shape and classifying spread
     * against the target rule's fluent signature. Returns null to signal
     * "bail"; otherwise returns whether the tuple carries any spread that
     * the COMMA_SEPARATED emit arm must preserve.
     *
     * Signature categories and spread rules: see FIELD_VALUES_VARIADIC_RULES
     * and PURE_FIELDS_VARIADIC_RULES declarations above.
     *
     * @return array{hasSpread: bool}|null
     */
    private function classifyTupleSpread(Array_ $tuple, string $ruleName): ?array
    {
        $hasSpread = false;
        $firstSpreadIndex = null;

        foreach ($tuple->items as $index => $item) {
            if (! $item instanceof ArrayItem) {
                return null;
            }

            if (! $item->unpack) {
                continue;
            }

            // Rule-name position can never be spread — we need a String_ to
            // identify the rule.
            if ($index === 0) {
                return null;
            }

            $hasSpread = true;
            $firstSpreadIndex ??= $index;
        }

        if (! $hasSpread) {
            return ['hasSpread' => false];
        }

        if (in_array($ruleName, self::FIELD_VALUES_VARIADIC_RULES, true)) {
            // Category A: `string $field, ...$values` — $field must be
            // statically present. All-args spread risks an empty-list
            // PHP TypeError at rules() construction, diverging from the
            // array form's later Laravel ValidationException. Bail.
            return $firstSpreadIndex === 1 ? null : ['hasSpread' => true];
        }

        if (in_array($ruleName, self::PURE_FIELDS_VARIADIC_RULES, true)) {
            // Category B: `string ...$fields` — entire signature variadic.
            return ['hasSpread' => true];
        }

        // Categories C, D, and everything non-variadic: spread unsafe.
        return null;
    }

    /**
     * Check if all tuple arguments (index 1+) are safe for fluent method conversion.
     * Safe types: string literals, variables, and string concatenation (BinaryOp\Concat).
     * Unsafe: class constants (enums), method calls, ternaries, etc.
     */
    private function allTupleArgsSafe(Array_ $tuple): bool
    {
        for ($i = 1, $count = count($tuple->items); $i < $count; ++$i) {
            $item = $tuple->items[$i];

            if (! $item instanceof ArrayItem) {
                return false;
            }

            // Spread items carry runtime-only values — no static safety claim
            // possible. The signature-aware gate in classifyArrayTuple has
            // already confirmed the spread targets a variadic parameter that
            // accepts arbitrary values.
            if ($item->unpack) {
                continue;
            }

            if (! $this->isSafeTupleArg($item->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if all tuple arguments (index 1+) are emittable via the
     * permissive predicate. Used on the fluent-lowering and `->rule([...])`
     * escape-hatch paths, which tolerate any scalar-capable Expr.
     */
    private function allTupleArgsEmittable(Array_ $tuple): bool
    {
        for ($i = 1, $count = count($tuple->items); $i < $count; ++$i) {
            $item = $tuple->items[$i];

            if (! $item instanceof ArrayItem) {
                return false;
            }

            // Spread items carry runtime-only values — the signature-aware
            // spread gate already confirmed they target a variadic param.
            if ($item->unpack) {
                continue;
            }

            if (! $this->isEmittableTupleArg($item->value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Permissive safety check for tuple args that will be emitted as-is
     * into a fluent method call or `->rule([...])` escape hatch. Rejects
     * shapes that can't plausibly evaluate to a scalar/BackedEnum rule
     * param — object/callable/array producers, non-returning expressions,
     * and side-effectful mutators. Concat is recursive so a blacklisted
     * sub-expression at any depth bails.
     *
     * Distinct from `isSafeTupleArg`: the strict whitelist there also
     * gates COMMA_SEPARATED conditional rules (`requiredIf`/`excludeUnless`/…)
     * where the fluent signature is overloaded (`Closure|bool|string $field`)
     * and a dynamic expression could silently switch branches. The
     * permissive path has no such overload ambiguity.
     */
    private function isEmittableTupleArg(Expr $expr): bool
    {
        if ($expr instanceof New_
            || $expr instanceof Clone_
            || $expr instanceof Closure
            || $expr instanceof ArrowFunction
            || $expr instanceof Array_
            || $expr instanceof Yield_
            || $expr instanceof YieldFrom
            || $expr instanceof Throw_
            || $expr instanceof Include_
            || $expr instanceof Eval_
            || $expr instanceof Assign
            || $expr instanceof AssignOp
            || $expr instanceof PreInc
            || $expr instanceof PostInc
            || $expr instanceof PreDec
            || $expr instanceof PostDec) {
            return false;
        }

        if ($expr instanceof Concat) {
            return $this->isEmittableTupleArg($expr->left) && $this->isEmittableTupleArg($expr->right);
        }

        return true;
    }

    private function isSafeTupleArg(Expr $expr): bool
    {
        // String literals: 'value'
        if ($expr instanceof String_) {
            return true;
        }

        // Integer literals: 1. Float_ is rejected here because the fluent
        // COMMA_SEPARATED value union is `string|int|bool|BackedEnum` —
        // `->requiredIf('field', 1.5)` would TypeError at runtime even
        // though the array form would stringify through implode().
        if ($expr instanceof Int_) {
            return true;
        }

        // Boolean constants only. `null` is rejected: the fluent variadic
        // value union doesn't include null, so `->requiredIf('field', null)`
        // would TypeError vs. the array form's implode to an empty-tail rule.
        if ($expr instanceof ConstFetch && $this->isNames($expr, ['true', 'false'])) {
            return true;
        }

        // Variables: $field
        if ($expr instanceof Variable) {
            return true;
        }

        // String concatenation: self::PREFIX . '.*.type'
        if ($expr instanceof Concat) {
            return $this->isSafeTupleArg($expr->left) && $this->isSafeTupleArg($expr->right);
        }

        // Class constants: `self::FIELD` (string constants) and `OtherClass::CASE` (BackedEnum cases)
        // We allow both — adaptEnumArg() wraps foreign-class constants in ->value at conversion time.
        if ($expr instanceof ClassConstFetch) {
            return true;
        }

        // Enum value access written explicitly: `Enum::CASE->value`. PHP-Parser
        // models PropertyFetch::$name as `Identifier|Expr` so dynamic access
        // (`$obj->$var`) can be represented — narrow to Identifier to keep the
        // match static.
        return $expr instanceof PropertyFetch
            && $expr->var instanceof ClassConstFetch
            && $expr->name instanceof Identifier
            && $expr->name->toString() === 'value';
    }

    /**
     * Adapt a tuple argument for use in a fluent conditional method.
     * Foreign class constants are wrapped in `->value` access only if the class is a BackedEnum.
     * Local self/static constants and non-enum class constants are passed as-is.
     *
     * Example: `InteractionType::PAUSE` → `InteractionType::PAUSE->value` (BackedEnum)
     * Example: `LocalizedEnum::CONSTANT` → `LocalizedEnum::CONSTANT` (not BackedEnum)
     * Example: `self::FIELD` → `self::FIELD` (unchanged)
     */
    private function adaptEnumArg(Expr $expr): Expr
    {
        if (! $expr instanceof ClassConstFetch) {
            return $expr;
        }

        if (! $expr->class instanceof Name) {
            return $expr;
        }

        $className = $expr->class->toString();

        // self/static/parent are local references — likely string constants
        if (in_array(strtolower($className), ['self', 'static', 'parent'], true)) {
            return $expr;
        }

        // 'class' constant fetches are always strings (Enum::class), not cases
        if ($this->getName($expr->name) === 'class') {
            return $expr;
        }

        // Foreign class constant — only add ->value if confirmed as BackedEnum
        // If the class is autoloadable, check; if not, assume BackedEnum (safe default)
        if (class_exists($className) && ! is_subclass_of($className, BackedEnum::class)) {
            return $expr;
        }

        return new PropertyFetch($expr, 'value');
    }

    private function isTrueValue(Expr $expr): bool
    {
        return $expr instanceof ConstFetch && $this->isName($expr, 'true');
    }

    private function withFluentNewline(MethodCall $call): MethodCall
    {
        $call->setAttribute(AttributeKey::NEWLINE_ON_FLUENT_CALL, true);

        return $call;
    }

    /**
     * Check if the first arg is an Array_ node.
     *
     * @param  list<Arg>  $args
     */
    private function hasArrayArg(array $args): bool
    {
        return $args !== [] && $args[0] instanceof Arg && $args[0]->value instanceof Array_;
    }

    /**
     * Unpack an Array_ arg into individual string Arg nodes (for variadic params).
     *
     * @param  list<Arg>  $args
     * @return list<Arg>|null
     */
    private function unpackArrayArg(array $args): ?array
    {
        if (! $args[0] instanceof Arg || ! $args[0]->value instanceof Array_) {
            return null;
        }

        $result = [];

        foreach ($args[0]->value->items as $item) {
            if (! $item instanceof ArrayItem || ! $item->value instanceof String_) {
                return null;
            }

            $result[] = new Arg($item->value);
        }

        return $result;
    }
}
