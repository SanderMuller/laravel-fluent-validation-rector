<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Facades\Validator;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use SanderMuller\FluentValidation\RuleSet;
use SanderMuller\FluentValidationRector\Rector\Concerns\FindsValidatorVariableQuestions;
use SanderMuller\FluentValidationRector\Rector\Concerns\ProvesRuleSetEngineParity;
use SanderMuller\FluentValidationRector\Rector\Concerns\ResolvesGlobalValidatorHelper;
use SanderMuller\FluentValidationRector\Rector\Concerns\ShortCircuitsIrrelevantFiles;
use SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\ValidatorToRuleSetRectorTest;
use Symplify\RuleDocGenerator\Contract\DocumentedRuleInterface;
use Symplify\RuleDocGenerator\ValueObject\CodeSample\CodeSample;
use Symplify\RuleDocGenerator\ValueObject\RuleDefinition;

/**
 * Rewrites an inline validator to `RuleSet::from()`.
 *
 * `Validator::make($data, $rules)->validate()` becomes
 * `RuleSet::from($rules)->validate($data)`. A validator that code asks for
 * its result (`fails()`, `passes()`, `errors()`, `validated()`, `safe()`)
 * becomes `RuleSet::from($rules)->check($data)`, either chained or assigned
 * to a variable.
 *
 * `RuleSet` runs its own engine, so the rule converts only the shapes where
 * that engine and Laravel's validator give the same validated data and the
 * same errors, see {@see ProvesRuleSetEngineParity}. It leaves these as they
 * are:
 *
 * - a key with a `*`: `RuleSet` returns the keys of an item in the order of
 *   the input, and Laravel returns them in the order of the rules.
 * - a fluent chain with a factory or method that is not in the parity lists,
 *   such as `each()`, `children()`, `excludeIf()` or `FluentRule::accepted()`:
 *   a fluent rule that Laravel gets as an object validates itself, and that
 *   differs from `RuleSet` there.
 * - a rule value the rule cannot read, such as a variable that holds an
 *   array.
 * - `$request->validate()`: Laravel filters its rules for a precognitive
 *   request, and `RuleSet` does not.
 *
 * `check()` validates at once, and a validator validates on its first
 * question. So the variable form converts only when the next statement asks
 * the first question.
 *
 * @see ValidatorToRuleSetRectorTest
 */
final class ValidatorToRuleSetRector extends AbstractRector implements DocumentedRuleInterface
{
    use FindsValidatorVariableQuestions;
    use ProvesRuleSetEngineParity;
    use ResolvesGlobalValidatorHelper;
    use ShortCircuitsIrrelevantFiles;

    /** Parameter names that `Validator::make()` and `validator()` share, in order. */
    private const array MAKE_PARAMETERS = ['data', 'rules', 'messages', 'attributes'];

    /** Method on a chained validator, lowercased, to `[RuleSet method, method on its result]`. */
    private const array CHAINED_METHODS = [
        'validate' => ['validate', null],
        'validated' => ['validate', null],
        'fails' => ['check', 'fails'],
        'passes' => ['check', 'passes'],
        'errors' => ['check', 'errors'],
        'messages' => ['check', 'errors'],
        'safe' => ['check', 'safe'],
    ];

    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
    ) {}

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition(
            'Rewrite an inline Validator::make() or validator() call to RuleSet::from().',
            [
                new CodeSample(
                    <<<'CODE_SAMPLE'
$validator = Validator::make($input, [
    'title' => FluentRule::string()->required()->max(120),
]);

if ($validator->fails()) {
    return $validator->messages()->first();
}
CODE_SAMPLE,
                    <<<'CODE_SAMPLE'
$validator = RuleSet::from([
    'title' => FluentRule::string()->required()->max(120),
])->check($input);

if ($validator->fails()) {
    return $validator->errors()->first();
}
CODE_SAMPLE,
                ),
            ],
        );
    }

    /**
     * @return array<class-string<Node>>
     */
    public function getNodeTypes(): array
    {
        return [ClassMethod::class, Function_::class, Closure::class, MethodCall::class, StaticCall::class];
    }

    /**
     * @param  ClassMethod|Function_|Closure|MethodCall|StaticCall  $node
     */
    public function refactor(Node $node): ?Node
    {
        if (! $this->currentFileContainsAny(['Validator::', 'validator(', 'Validation\\Factory', 'Facades\\Validator'])) {
            return null;
        }

        if ($node instanceof MethodCall) {
            return $this->refactorChainedCall($node);
        }

        if ($node instanceof StaticCall) {
            return $this->refactorFacadeValidate($node);
        }

        return $this->refactorValidatorVariables($node) ? $node : null;
    }

    protected function reflectionProvider(): ReflectionProvider
    {
        return $this->reflectionProvider;
    }

    /** `Validator::make(...)->fails()` and the other chained questions. */
    private function refactorChainedCall(MethodCall $node): ?MethodCall
    {
        if (! $node->name instanceof Identifier || $node->args !== []) {
            return null;
        }

        $methods = self::CHAINED_METHODS[$node->name->toLowerString()] ?? null;

        if ($methods === null) {
            return null;
        }

        $arguments = $this->makeArguments($node->var);

        if ($arguments === null) {
            return null;
        }

        [$ruleSetMethod, $resultMethod] = $methods;
        $call = $this->ruleSetCall($ruleSetMethod, $arguments);

        return $resultMethod === null ? $call : new MethodCall($call, $resultMethod);
    }

    /** `Validator::validate($data, $rules)`. */
    private function refactorFacadeValidate(StaticCall $node): ?MethodCall
    {
        if (! $node->name instanceof Identifier || $node->name->toLowerString() !== 'validate') {
            return null;
        }

        if (! $node->class instanceof Name || ! $this->isObjectType($node->class, new ObjectType(Validator::class))) {
            return null;
        }

        $arguments = $this->orderedArguments($node->args);

        return $arguments === null ? null : $this->ruleSetCall('validate', $arguments);
    }

    /**
     * `$validator = Validator::make(...);` followed by questions to
     * `$validator`.
     */
    private function refactorValidatorVariables(ClassMethod|Function_|Closure $functionLike): bool
    {
        if ($functionLike->stmts === null || $this->readsVariablesByName($functionLike)) {
            return false;
        }

        $changed = false;

        foreach ($this->statementLists($functionLike) as $stmts) {
            foreach ($stmts as $position => $stmt) {
                $next = $stmts[$position + 1] ?? null;

                if ($next instanceof Stmt && $this->refactorAssignedValidator($functionLike, $stmt, $next)) {
                    $changed = true;
                }
            }
        }

        return $changed;
    }

    private function refactorAssignedValidator(ClassMethod|Function_|Closure $functionLike, Stmt $stmt, Stmt $next): bool
    {
        if (! $stmt instanceof Expression || ! $stmt->expr instanceof Assign) {
            return false;
        }

        $assign = $stmt->expr;

        if (! $assign->var instanceof Variable || ! is_string($assign->var->name)) {
            return false;
        }

        $arguments = $this->makeArguments($assign->expr);

        if ($arguments === null) {
            return false;
        }

        $questions = $this->questionsTo($functionLike, $assign->var);

        if ($questions === null || ! $this->asksIn($next, $questions)) {
            return false;
        }

        if ($this->validatesMoreThanOnce($questions) && $this->mayExcludeFields($arguments['rules'])) {
            return false;
        }

        foreach ($questions as $question) {
            /** @var Identifier $name */
            $name = $question->name;
            $question->name = new Identifier(self::VARIABLE_METHODS[$name->toLowerString()]);
        }

        $assign->expr = $this->ruleSetCall('check', $arguments);

        return true;
    }

    /**
     * The data, rules, messages and attributes of a call that makes a
     * validator, when its rules are safe to give to `RuleSet`.
     *
     * @return array{data: Expr, rules: Array_, messages: ?Expr, attributes: ?Expr}|null
     */
    private function makeArguments(Expr $expr): ?array
    {
        if ($expr instanceof FuncCall) {
            if (! $this->resolvesToGlobalValidatorHelper($expr)) {
                return null;
            }

            $arguments = $this->orderedArguments($expr->args);

            // The helper validates `[]` for null data. `RuleSet` does not accept null.
            return $arguments !== null && $this->getType($arguments['data'])->isNull()->no() ? $arguments : null;
        }

        if (! $expr instanceof StaticCall && ! $expr instanceof MethodCall) {
            return null;
        }

        if (! $expr->name instanceof Identifier || $expr->name->toLowerString() !== 'make') {
            return null;
        }

        $isFactory = $expr instanceof StaticCall
            ? $expr->class instanceof Name && $this->isObjectType($expr->class, new ObjectType(Validator::class))
            : $this->isObjectType($expr->var, new ObjectType(Factory::class));

        return $isFactory ? $this->orderedArguments($expr->args) : null;
    }

    /**
     * @param  array<Node>  $args
     * @return array{data: Expr, rules: Array_, messages: ?Expr, attributes: ?Expr}|null
     */
    private function orderedArguments(array $args): ?array
    {
        $values = [];

        foreach ($args as $position => $arg) {
            if (! $arg instanceof Arg || $arg->unpack || $arg->byRef) {
                return null;
            }

            $parameter = $arg->name instanceof Identifier ? $arg->name->toString() : (self::MAKE_PARAMETERS[$position] ?? null);

            if ($parameter === null || ! in_array($parameter, self::MAKE_PARAMETERS, true) || isset($values[$parameter])) {
                return null;
            }

            $values[$parameter] = $arg->value;
        }

        $rules = $values['rules'] ?? null;

        if (! isset($values['data']) || ! $rules instanceof Array_) {
            return null;
        }

        if (! $this->validatesLikeLaravel($rules, $values['messages'] ?? null, $values['attributes'] ?? null)) {
            return null;
        }

        return [
            'data' => $values['data'],
            'rules' => $rules,
            'messages' => $values['messages'] ?? null,
            'attributes' => $values['attributes'] ?? null,
        ];
    }

    /**
     * @param  array{data: Expr, rules: Array_, messages: ?Expr, attributes: ?Expr}  $arguments
     */
    private function ruleSetCall(string $method, array $arguments): MethodCall
    {
        $args = [new Arg($arguments['data'])];

        if ($arguments['messages'] instanceof Expr || $arguments['attributes'] instanceof Expr) {
            $args[] = new Arg($arguments['messages'] ?? new Array_());
        }

        if ($arguments['attributes'] instanceof Expr) {
            $args[] = new Arg($arguments['attributes']);
        }

        return new MethodCall(
            new StaticCall(new FullyQualified(RuleSet::class), 'from', [new Arg($arguments['rules'])]),
            $method,
            $args,
        );
    }
}
