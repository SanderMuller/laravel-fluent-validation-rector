<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\String_;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use Rector\Contract\Rector\ConfigurableRectorInterface;
use Rector\NodeTypeResolver\Node\AttributeKey;
use Rector\Rector\AbstractRector;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\AcceptedRule;
use SanderMuller\FluentValidation\Rules\ArrayRule;
use SanderMuller\FluentValidation\Rules\BooleanRule;
use SanderMuller\FluentValidation\Rules\DateRule;
use SanderMuller\FluentValidation\Rules\EmailRule;
use SanderMuller\FluentValidation\Rules\FieldRule;
use SanderMuller\FluentValidation\Rules\FileRule;
use SanderMuller\FluentValidation\Rules\ImageRule;
use SanderMuller\FluentValidation\Rules\NumericRule;
use SanderMuller\FluentValidation\Rules\PasswordRule;
use SanderMuller\FluentValidation\Rules\StringRule;
use SanderMuller\FluentValidationRector\Internal\RunSummary;
use SanderMuller\FluentValidationRector\Rector\Concerns\AllowlistedRuleFactories;
use SanderMuller\FluentValidationRector\Rector\Concerns\LogsSkipReasons;
use SanderMuller\FluentValidationRector\Rector\Concerns\ParsesRulePayloads;
use SanderMuller\FluentValidationRector\Rector\Concerns\ResolvesFluentFactoryRoot;
use SanderMuller\FluentValidationRector\Rector\Concerns\ShortCircuitsIrrelevantFiles;
use SanderMuller\FluentValidationRector\Rector\Concerns\WalksConditionableProxies;
use SanderMuller\FluentValidationRector\Tests\SimplifyRuleWrappers\SimplifyRuleWrappersRectorTest;
use Symplify\RuleDocGenerator\Contract\DocumentedRuleInterface;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;
use WeakMap;

/**
 * Rewrites escape-hatch `->rule(...)` calls into native fluent methods on
 * typed FluentRule subclasses. v1 scope: in, notIn, min, max, between,
 * regex, size→exactly. Receiver-type inference walks the chain back to a
 * `FluentRule::{factory}()` static call; intermediate Conditionable hops
 * (when/unless/whenInput) bail because the proxy receiver may not expose
 * the target method.
 *
 * @see SimplifyRuleWrappersRectorTest
 */
final class SimplifyRuleWrappersRector extends AbstractRector implements ConfigurableRectorInterface, DocumentedRuleInterface
{
    use AllowlistedRuleFactories;
    use LogsSkipReasons;
    use ParsesRulePayloads;
    use ResolvesFluentFactoryRoot;
    use ShortCircuitsIrrelevantFiles;
    use WalksConditionableProxies;

    /**
     * Re-declared on the using class so static analyzers can resolve
     * `SimplifyRuleWrappersRector::TREAT_AS_FLUENT_COMPATIBLE` from
     * consumer `rector.php` files. PHP 8.2 permits reading a trait
     * constant via the using class at runtime, but intelephense /
     * PHPStan flag the expression as "Undefined class constant".
     * Values must match `AllowlistedRuleFactories`'s constants.
     */
    public const string TREAT_AS_FLUENT_COMPATIBLE = 'treat_as_fluent_compatible';

    public const string ALLOW_CHAIN_TAIL_ON_ALLOWLISTED = 'allow_chain_tail_on_allowlisted';

    /**
     * @param  array<mixed>  $configuration
     */
    public function configure(array $configuration): void
    {
        /** @var array<string, mixed> $typed */
        $typed = $configuration;
        $this->configureAllowlistedRuleFactoriesFrom($typed);
    }

    /**
     * Hard-coded baseline mirroring laravel-fluent-validation v1.17.1's
     * `FluentRule::{factory}()` surface. The reflection overlay in
     * `bootResolutionTables()` extends this with any factories added in
     * later versions; the baseline ensures the rector still works if
     * reflection is unavailable for some reason.
     *
     * @var array<string, class-string>
     */
    private const array FACTORY_BASELINE = [
        'string' => StringRule::class,
        'url' => StringRule::class,
        'uuid' => StringRule::class,
        'ulid' => StringRule::class,
        'ip' => StringRule::class,
        'numeric' => NumericRule::class,
        'integer' => NumericRule::class,
        'array' => ArrayRule::class,
        'file' => FileRule::class,
        'image' => ImageRule::class,
        'date' => DateRule::class,
        'dateTime' => DateRule::class,
        'boolean' => BooleanRule::class,
        'password' => PasswordRule::class,
        'email' => EmailRule::class,
        'field' => FieldRule::class,
        'accepted' => AcceptedRule::class,
    ];

    /**
     * Methods the rector may rewrite to. Bounds the reflection allowlist.
     * Public so `PromoteFieldFactoryRector` can reason about which typed
     * builders are compatible with a given rule-method without duplicating
     * the table.
     *
     * @internal
     */
    public const array V1_REWRITE_TARGETS = [
        'in', 'notIn', 'min', 'max', 'between', 'regex', 'exactly',
        // 1.19.0 additions:
        'enum',
        'positive', 'negative', 'nonNegative', 'nonPositive',
        // COMMA_SEPARATED conditional rules (0.10.1 additions) — array-form
        // rewrite only. Scoped to variadic-compatible fluent signatures:
        // Category A (field + ...values) and Category B (...fields). Rules
        // with overloaded `Closure|bool|string $field` signatures are safe
        // here because the strict-arg whitelist in
        // `buildCommaSeparatedArgsFromArrayItems` rejects shapes that could
        // evaluate to closure/bool/object at runtime.
        'requiredIf', 'requiredUnless', 'excludeIf', 'excludeUnless',
        'prohibitedIf', 'prohibitedUnless',
        'presentIf', 'presentUnless', 'missingIf', 'missingUnless',
        'requiredWith', 'requiredWithAll', 'requiredWithout', 'requiredWithoutAll',
        'presentWith', 'presentWithAll',
        'missingWith', 'missingWithAll',
        'prohibits',
        // ArrayRule-only: requires the receiver to resolve to ArrayRule, gated
        // naturally by the per-class method-availability allowlist.
        'requiredArrayKeys',
        // Zero-arg tokens lowered from `->rule('accepted')` etc. Available on
        // every typed receiver via HasFieldModifiers/SelfValidates, but the
        // per-receiver allowlist still gates in case a future builder drops
        // one of these.
        'accepted', 'declined', 'present', 'prohibited',
        'nullable', 'sometimes', 'required', 'filled',
    ];

    /**
     * Map Laravel rule-token names to fluent-validation native method names.
     * Most map identity; `size` is renamed to `exactly` per
     * `vendor/sandermuller/laravel-fluent-validation/src/Exceptions/TypedBuilderHint.php:24-25`.
     *
     * Sign helpers (`gt:0` → `positive` family) only fire when the arg is
     * a literal zero — gating happens in the per-family parsing branch
     * because the AST literal is built before the rule-name-to-method
     * resolution runs.
     *
     * @internal
     */
    public const array RULE_NAME_TO_METHOD = [
        'in' => 'in',
        'notIn' => 'notIn',
        'not_in' => 'notIn',
        'min' => 'min',
        'max' => 'max',
        'between' => 'between',
        'regex' => 'regex',
        'size' => 'exactly',
        // 1.19.0 additions:
        'enum' => 'enum',
        'gt' => 'positive',
        'gte' => 'nonNegative',
        'lt' => 'negative',
        'lte' => 'nonPositive',
        // COMMA_SEPARATED conditional rules (0.10.1 additions). Array-form
        // `->rule(['required_if', $field, $value])` → `->requiredIf($field, $value)`.
        // Category A — field + variadic values:
        'required_if' => 'requiredIf',
        'required_unless' => 'requiredUnless',
        'exclude_if' => 'excludeIf',
        'exclude_unless' => 'excludeUnless',
        'prohibited_if' => 'prohibitedIf',
        'prohibited_unless' => 'prohibitedUnless',
        'present_if' => 'presentIf',
        'present_unless' => 'presentUnless',
        'missing_if' => 'missingIf',
        'missing_unless' => 'missingUnless',
        // `Rule::requiredIf($cond)` facade form — the `Rule` facade exposes
        // these conditional rules as camelCase statics taking a single
        // `Closure|bool` condition (the first fluent overload), distinct from
        // the snake_case array/string token form above which targets the
        // `(string $field, ...$values)` overload. Both lower to the same
        // native method. `parseRuleFacadeCall` gates these to arity 1.
        'requiredIf' => 'requiredIf',
        'requiredUnless' => 'requiredUnless',
        'excludeIf' => 'excludeIf',
        'excludeUnless' => 'excludeUnless',
        'prohibitedIf' => 'prohibitedIf',
        'prohibitedUnless' => 'prohibitedUnless',
        // Category B — pure variadic fields:
        'required_with' => 'requiredWith',
        'required_with_all' => 'requiredWithAll',
        'required_without' => 'requiredWithout',
        'required_without_all' => 'requiredWithoutAll',
        'present_with' => 'presentWith',
        'present_with_all' => 'presentWithAll',
        'missing_with' => 'missingWith',
        'missing_with_all' => 'missingWithAll',
        'prohibits' => 'prohibits',
        // ArrayRule-only; isMethodAvailable() gates receivers that lack it.
        'required_array_keys' => 'requiredArrayKeys',
        // Zero-arg tokens written as `->rule('accepted')` etc. Parser in
        // `ParsesRulePayloads::ZERO_ARG_RULE_TOKENS` accepts these with no
        // tail; the map here lowers to the matching fluent method. All are
        // provided by `HasFieldModifiers`/`SelfValidates` traits so they exist
        // on every typed receiver; `isMethodAvailable` gates per-receiver.
        'accepted' => 'accepted',
        'declined' => 'declined',
        'present' => 'present',
        'prohibited' => 'prohibited',
        'nullable' => 'nullable',
        'sometimes' => 'sometimes',
        'required' => 'required',
        'filled' => 'filled',
    ];

    /**
     * Conditionable proxy hops — bail when any chain hop matches.
     * Single-arg `when()`/`unless()` returns `HigherOrderWhenProxy`; we
     * cannot prove the receiver is still the resolved typed-rule subclass.
     */
    private const array CONDITIONABLE_HOPS = ['when', 'unless', 'whenInput'];

    /**
     * Verbs that live on multiple typed rule classes (string/numeric/array/file)
     * with per-class semantics. When a `FluentRule::field()->rule('<verb>:...')`
     * chain uses one of these verbs, `PromoteFieldFactoryRector` correctly
     * declines to auto-promote — the intersection isn't a singleton, and
     * picking one would change validation behavior (string-length vs.
     * numeric-min vs. array-count, etc.). The skip log enriches with candidate
     * factories so verbose triage points users at the right explicit choice.
     *
     * @var list<string>
     */
    private const array POLYMORPHIC_TYPED_VERBS = [
        'min', 'max', 'between', 'exactly', 'gt', 'gte', 'lt', 'lte',
    ];

    /**
     * Methods whose only typed-rule home (`BooleanRule::accepted()`,
     * `BooleanRule::declined()`) is also blocklisted from auto-promotion
     * by `PromoteFieldFactoryRector::SEMANTICALLY_DIVERGENT_PROMOTION`
     * because the boolean factory's `'boolean'` seed constraint rejects
     * `"yes"` / `"on"` / `"true"` (`accepted`) or `"no"` / `"off"` /
     * `"false"` (`declined`) — inputs the corresponding Laravel rule
     * permits.
     *
     * When `SimplifyRuleWrappersRector` reaches the "method not on
     * receiver" bail with one of these on a `FieldRule` chain, the
     * generic `accepted() not on FieldRule` line gives no clue WHY
     * auto-promotion didn't happen. The enriched hint explains the
     * blocklist rationale and points at the two remaining options
     * (keep the escape hatch, or explicitly use `boolean()` if the
     * stricter input set matches the consumer's form contract).
     *
     * Surfaced by downstream peer review on 0.13.1 dogfood.
     *
     * @var array<string, string>
     */
    private const array SEMANTIC_DIVERGENCE_HINTS = [
        'accepted' => "auto-promotion to FluentRule::boolean() blocked because boolean's implicit constraint rejects 'yes'/'on'/'true' which the accepted Laravel rule permits. Keep the field()->rule('accepted') escape hatch, OR use FluentRule::boolean()->accepted() explicitly if your form submits only 1/true/\"1\".",
        'declined' => "auto-promotion to FluentRule::boolean() blocked because boolean's implicit constraint rejects 'no'/'off'/'false' which the declined Laravel rule permits. Keep the field()->rule('declined') escape hatch, OR use FluentRule::boolean()->declined() explicitly if your form submits only 0/false/\"0\".",
    ];

    /**
     * Receiver classes where a target method exists natively but its
     * semantics differ from Laravel's like-named rule token. The native
     * method must NOT be considered an equivalent rewrite target.
     *
     * `DateRule::between(from, to)` expands to `after(from)->before(to)`
     * — a chronological range. Laravel's `between:` rule, even on a date
     * field, computes through `getSize()` and falls back to `mb_strlen()`
     * — a size check on the string form. Different semantics; refusing
     * to rewrite preserves user intent.
     *
     * @var array<string, list<class-string>>
     */
    private const array METHOD_RECEIVER_DENYLIST = [
        'between' => [DateRule::class],
    ];

    /** @var array<string, class-string>|null */
    private static ?array $factoryToClass = null;

    /** @var array<class-string, array<string, true>>|null */
    private static ?array $methodAllowlist = null;

    /** @var WeakMap<MethodCall, true> */
    private WeakMap $processedCalls;

    public function __construct()
    {
        $this->processedCalls = new WeakMap();
        RunSummary::registerShutdownHandler();
        $this->bootResolutionTables();
    }

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            'Rewrite ->rule(Rule::X())/->rule("X:args") escape hatches into native typed-rule methods.',
            [
                new CodeSample(
                    <<<'CODE_SAMPLE'
FluentRule::string()->rule(Rule::in(['a','b']));
FluentRule::numeric()->rule('min:3');
FluentRule::string()->rule('size:64');
CODE_SAMPLE
                    ,
                    <<<'CODE_SAMPLE'
FluentRule::string()->in(['a','b']);
FluentRule::numeric()->min(3);
FluentRule::string()->exactly(64);
CODE_SAMPLE
                ),
            ]
        );
    }

    public function getNodeTypes(): array
    {
        return [MethodCall::class];
    }

    /**
     * @param MethodCall $node
     */
    public function refactor(Node $node): ?Node
    {
        if (! $node->name instanceof Identifier || $node->name->toString() !== 'rule') {
            return null;
        }

        // File-level relevance gate. Uses the broad rule-bearing needle
        // set rather than just `FluentRule` because chains may be
        // synthesized in-memory by upstream converter rectors during the
        // same rector pass (Validation*ToFluentRule emits FluentRule
        // chains into AST while the on-disk file still contains the
        // original `'required|string'` literals — `getFileContent()`
        // reads the on-disk source, not the mutated AST). Erring broad
        // keeps consumer pipelines that combine CONVERT + SIMPLIFY in
        // one pass safe; the str_contains scan is microsecond-cheap.
        if (! $this->currentFileLooksRuleBearing()) {
            return null;
        }

        if (isset($this->processedCalls[$node])) {
            return null;
        }

        if (count($node->args) !== 1 || ! $node->args[0] instanceof Arg) {
            return null;
        }

        // Receiver-resolve runs first so skip-logs only fire for chains
        // we can prove are FluentRule-rooted. Unrelated codebases that
        // happen to expose a `->rule()` method would otherwise spam the
        // skip log with parse-failure entries that aren't actionable.
        $resolution = $this->resolveReceiverType($node);

        if ($resolution === null) {
            return null;
        }

        if ($resolution === 'conditionable_proxy') {
            $this->logSkipForCall($node, 'receiver type unknown — Conditionable proxy in chain');

            return null;
        }

        $parsed = $this->parseRulePayload($node->args[0]->value);

        if ($parsed === null) {
            // Consumer-declared allowlist: shapes like `->rule(Model::existsRule())`
            // or `->rule(new DutchPostcodeRule())` stay as escape-hatch calls and
            // the skip log stays silent. Suppresses verbose-mode noise on
            // codebases that have their own custom rule-factory conventions.
            if ($this->isAllowlistedRuleFactory($node->args[0]->value)) {
                return null;
            }

            // Known FluentRule chain but payload shape isn't in v1 scope
            // (variable string, custom Rule object, builder tail like
            // `Rule::in(...)->where(...)`, concatenation, etc.). Legitimate
            // escape-hatch use — not actionable for consumers — so the skip
            // only surfaces in verbose mode. The payload's AST class + a
            // truncated pretty-print is included so verbose dogfood passes
            // can bucket the log by cause (StaticCall Password::default() vs
            // New_ CustomRule vs MethodCall …->withoutTrashed()) without
            // having to open every flagged file.
            $this->logSkipForCall(
                $node,
                sprintf(
                    'rule payload not statically resolvable to a v1 shape: %s',
                    $this->describeUnparseablePayload($node->args[0]->value),
                ),
                verboseOnly: true,
                actionable: false,
            );

            return null;
        }

        [$ruleName, $ruleArgs] = $parsed;

        $targetMethod = self::RULE_NAME_TO_METHOD[$ruleName] ?? null;

        if ($targetMethod === null) {
            // Recognised rule shape but rule name isn't one of the v1
            // rewrite targets (e.g. 'required', 'email', 'unique:...').
            // Silent — these are valid escape-hatch usage, not a problem.
            return null;
        }

        if (in_array($resolution['class'], self::METHOD_RECEIVER_DENYLIST[$targetMethod] ?? [], true)) {
            $shortClass = (new ReflectionClass($resolution['class']))->getShortName();

            $this->logSkipForCall($node, sprintf(
                '%s() on %s — semantics differ from Laravel rule (refusing to rewrite)',
                $targetMethod,
                $shortClass,
            ));

            return null;
        }

        if (! $this->isMethodAvailable($resolution['class'], $targetMethod)) {
            $shortClass = (new ReflectionClass($resolution['class']))->getShortName();
            $reason = sprintf('%s() not on %s', $targetMethod, $shortClass);

            // FieldRule + a polymorphic verb (min/max/between/size/gt/lt/gte/lte)
            // is the canonical "user gave up finding the native method" shape —
            // PromoteFieldFactoryRector can't auto-promote because the verb
            // exists on string/numeric/array/file and the intersection isn't
            // a singleton. Enrich the skip line with candidate factories so
            // verbose-mode triage can point users at the right replacement
            // instead of having them read the rule code. Surfaced by a
            // peer review on 0.12.0 dogfood.
            if ($resolution['class'] === FieldRule::class
                && in_array($targetMethod, self::POLYMORPHIC_TYPED_VERBS, true)) {
                $reason .= sprintf(
                    ' — %s() is type-dependent; consider FluentRule::string() / FluentRule::numeric() / FluentRule::array() / FluentRule::file() depending on the field',
                    $targetMethod,
                );
            }

            if ($resolution['class'] === FieldRule::class
                && isset(self::SEMANTIC_DIVERGENCE_HINTS[$targetMethod])) {
                // Receiver is `FluentRule::field()` — the explicit
                // escape hatch the user already opted into. The hint
                // message reads as "you did the right thing", which
                // is confirmation, not actionable. Suppress the
                // entire skip log entry on this combination (GH #2,
                // consumer dogfood 2026-04-26). Other classes
                // (`BooleanRule`, etc.) still emit because there's a
                // genuine hint to share.
                return null;
            }

            $this->logSkipForCall($node, $reason, verboseOnly: true);

            return null;
        }

        if ($this->argsContainFloat($ruleArgs)
            && ! $this->methodAcceptsFloat($resolution['class'], $targetMethod)) {
            $shortClass = (new ReflectionClass($resolution['class']))->getShortName();

            $this->logSkipForCall($node, sprintf(
                '%s(int) on %s does not accept float token — leaving as escape hatch',
                $targetMethod,
                $shortClass,
            ));

            return null;
        }

        if (! $this->stringArgsAccepted($ruleArgs, $resolution['class'], $targetMethod)) {
            $shortClass = (new ReflectionClass($resolution['class']))->getShortName();

            $this->logSkipForCall($node, sprintf(
                '%s() on %s does not accept a string token — leaving as escape hatch',
                $targetMethod,
                $shortClass,
            ));

            return null;
        }

        $this->processedCalls[$node] = true;

        return $this->withFluentNewline(new MethodCall($node->var, new Identifier($targetMethod), $ruleArgs));
    }

    /** @param  list<Arg>  $args */
    private function argsContainFloat(array $args): bool
    {
        foreach ($args as $arg) {
            $value = $arg->value instanceof UnaryMinus ? $arg->value->expr : $arg->value;

            if ($value instanceof Float_) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether every string-literal arg lands on a parameter that accepts a
     * string. `'max:1e3'` keeps its token as a string, and passing it to
     * `NumericRule::max(int|float)` throws a TypeError under `strict_types`.
     *
     * @param  list<Arg>  $args
     * @param  class-string  $class
     */
    private function stringArgsAccepted(array $args, string $class, string $method): bool
    {
        $params = (new ReflectionMethod($class, $method))->getParameters();

        foreach ($args as $i => $arg) {
            if (! $arg->value instanceof String_ || ! isset($params[$i])) {
                continue;
            }

            $type = $params[$i]->getType();
            $members = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];

            foreach ($members as $member) {
                if (! $member instanceof ReflectionNamedType || in_array($member->getName(), ['string', 'mixed'], true)) {
                    continue 2;
                }
            }

            return false;
        }

        return true;
    }

    /**
     * Whether the resolved typed-rule method accepts a `float` arg in its
     * first parameter. `int`-only signatures (e.g. `StringRule::min(int)`)
     * runtime-error on Float_ literals, so the rector must skip those.
     *
     * @param  class-string  $class
     */
    private function methodAcceptsFloat(string $class, string $method): bool
    {
        $params = (new ReflectionMethod($class, $method))->getParameters();

        if ($params === []) {
            return true;
        }

        $type = $params[0]->getType();

        if ($type === null) {
            return true;
        }

        if ($type instanceof ReflectionNamedType) {
            return ! in_array($type->getName(), ['int', 'string'], true);
        }

        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if ($member instanceof ReflectionNamedType
                    && in_array($member->getName(), ['float', 'mixed'], true)) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    /**
     * Walk `$ruleCall->var` inward to the root StaticCall against
     * FluentRule and resolve the typed-rule subclass.
     *
     * @return array{class: class-string, factoryName: string}|'conditionable_proxy'|null
     */
    private function resolveReceiverType(MethodCall $ruleCall): array|string|null
    {
        $current = $ruleCall->var;
        $factoryName = null;

        while ($current instanceof MethodCall) {
            if (! $current->name instanceof Identifier) {
                return null;
            }

            // Stop before the loop consumes a FluentSchema seed
            // (`$rules->string()`) — it's a MethodCall, so the naive walk
            // would otherwise swallow it as a chain hop and lose the factory.
            // Capture the name here so the terminal doesn't re-resolve the type.
            $factoryName = $this->fluentSchemaFactoryName($current);
            if ($factoryName !== null) {
                break;
            }

            // Step through the hop only when every provided callback
            // provably returns the receiver unchanged. `when(value,
            // callback, default)` returns `$this|TWhenReturnType` —
            // when a callback is provided its return value propagates,
            // so an un-invariant-checked step-through would miscompile
            // chains like `->when($c, fn () => FluentRule::array())`
            // whose receiver at runtime becomes `ArrayRule`, not the
            // outer `StringRule`. Codex review (2026-04-24) flagged
            // the unchecked form as a HIGH safety hole.
            if (in_array($current->name->toString(), self::CONDITIONABLE_HOPS, true) && ! $this->conditionableHopPreservesReceiver($current)) {
                return 'conditionable_proxy';
            }

            $current = $current->var;
        }

        // A FluentRule::string() static terminal (the loop exits without a
        // schema seed). Both spellings resolve to the same typed-rule class
        // via the shared factory→class table.
        $factoryName ??= $this->fluentRuleStaticFactoryName($current);

        if ($factoryName === null) {
            return null;
        }

        $resolved = self::$factoryToClass[$factoryName] ?? null;

        if ($resolved === null) {
            return null;
        }

        return ['class' => $resolved, 'factoryName' => $factoryName];
    }

    /**
     * Whether the resolved typed-rule subclass exposes a v1 rewrite-target
     * method. Per-class allowlist is built from reflection over
     * `V1_REWRITE_TARGETS` at bootstrap, so newly added native methods are
     * picked up without code changes once they fall in scope.
     *
     * @param  class-string  $class
     */
    private function isMethodAvailable(string $class, string $method): bool
    {
        return isset(self::$methodAllowlist[$class][$method]);
    }

    /**
     * Resolve the enclosing class via PHPStan scope (Rector populates the
     * SCOPE attribute reliably; the parent-node attribute is not). Falls
     * back to `top-level` for nodes outside any class — rare in practice
     * but possible in plain scripts.
     */
    /**
     * Describe an unparseable `->rule(...)` payload for the verbose skip log.
     * Emits the AST node's short class name followed by a single-line,
     * whitespace-collapsed, 60-char-truncated pretty-print so consumers can
     * bucket the 57-entry "not resolvable" category by cause without opening
     * each flagged file. Added 0.12.0 as the sequencing gate for FieldRule
     * auto-upgrade + payload-specific follow-on converters (peer `e0cp6lq3`
     * 0.11.0 dogfood, 2026-04-24).
     */
    private function describeUnparseablePayload(Expr $payload): string
    {
        $shortClass = (new ReflectionClass($payload))->getShortName();

        $rendered = (new Standard())->prettyPrintExpr($payload);
        $rendered = preg_replace('/\s+/', ' ', $rendered) ?? $rendered;
        $rendered = trim($rendered);

        $maxLength = 60;

        if (strlen($rendered) > $maxLength) {
            $rendered = substr($rendered, 0, $maxLength - 3) . '...';
        }

        return sprintf('%s %s', $shortClass, $rendered);
    }

    private function withFluentNewline(MethodCall $call): MethodCall
    {
        $call->setAttribute(AttributeKey::NEWLINE_ON_FLUENT_CALL, true);

        return $call;
    }

    private function logSkipForCall(MethodCall $node, string $reason, bool $verboseOnly = false, bool $actionable = true): void
    {
        $scope = $node->getAttribute(AttributeKey::SCOPE);
        $className = 'top-level';

        if ($scope instanceof Scope && $scope->getClassReflection() instanceof ClassReflection) {
            $className = $scope->getClassReflection()->getName();
        }

        // 0.21.0: pass the offending MethodCall as location so the
        // skip log entry includes `:<line>` on the file path. Lets
        // consumers click straight to the offending chain (e.g.
        // `FluentRule::field()->required()->rule('min:1')` on line 39
        // of OrderRowHandler.php — consumer dogfood example).
        $this->logSkipByName($className, $reason, $verboseOnly, $actionable, $node);
    }

    /**
     * Build the factory→class map and per-class method allowlist. Hard-coded
     * baseline from `FACTORY_BASELINE` is augmented by reflection over
     * `FluentRule`'s public statics so newly added factories self-register;
     * the per-class allowlist intersects each class's public methods against
     * `V1_REWRITE_TARGETS`.
     */
    private function bootResolutionTables(): void
    {
        if (self::$factoryToClass !== null && self::$methodAllowlist !== null) {
            return;
        }

        // Filter FACTORY_BASELINE to entries whose target class actually
        // exists in the installed fluent-validation surface. Mirrors the
        // class_exists guard on the reflection-discovered factory loop
        // below (around `if (! class_exists($returnClass))`). Without
        // this, BASELINE adding entries that race ahead of the
        // composer-declared `^X.Y` constraint would fatal at boot for
        // consumers on the older sister-package version (FQCN strings
        // resolve at parse time without requiring the class to exist;
        // the reflection iteration on line ~688 then fatals). Honors
        // the same correctness invariant at a single point.
        $factoryMap = array_filter(self::FACTORY_BASELINE, class_exists(...));

        $reflection = new ReflectionClass(FluentRule::class);

        foreach ($reflection->getMethods(ReflectionMethod::IS_STATIC | ReflectionMethod::IS_PUBLIC) as $method) {
            $returnType = $method->getReturnType();

            if (! $returnType instanceof ReflectionNamedType) {
                continue;
            }

            $returnClass = $returnType->getName();
            // Only register factories whose return implements FluentRuleContract
            // — excludes `anyOf` (returns AnyOf) and any future helper that
            // doesn't produce a typed-rule receiver. AnyOf isn't covered by v1
            // rewrites; receiver-type inference treats it as unknown.
            if (! class_exists($returnClass)) {
                continue;
            }

            if (! is_a($returnClass, FluentRuleContract::class, true)) {
                continue;
            }

            $factoryMap[$method->getName()] = $returnClass;
        }

        self::$factoryToClass = $factoryMap;

        $allowlist = [];

        foreach (array_unique(array_values($factoryMap)) as $class) {
            $allowlist[$class] = [];
            $classRefl = new ReflectionClass($class);

            foreach (self::V1_REWRITE_TARGETS as $target) {
                if ($classRefl->hasMethod($target) && $classRefl->getMethod($target)->isPublic()) {
                    $allowlist[$class][$target] = true;
                }
            }
        }

        self::$methodAllowlist = $allowlist;
    }
}
