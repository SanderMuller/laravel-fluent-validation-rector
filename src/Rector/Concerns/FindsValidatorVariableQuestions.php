<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Rector\Concerns;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Finally_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use Rector\PhpParser\Enum\NodeGroup;

/**
 * Reads how a function uses a variable that holds a validator, for
 * `ValidatorToRuleSetRector`: the variable can become a `Validated` only when
 * every use is a question that `Validated` answers too.
 *
 * @internal
 */
trait FindsValidatorVariableQuestions
{
    /** Method on a validator variable, lowercased, to the method of `Validated`. */
    private const array VARIABLE_METHODS = [
        'fails' => 'fails',
        'passes' => 'passes',
        'errors' => 'errors',
        'messages' => 'errors',
        'validated' => 'validated',
        'validate' => 'validated',
        'safe' => 'safe',
    ];

    /** `MessageBag` methods, lowercased, that change the bag. */
    private const array ERROR_BAG_WRITERS = ['add', 'addif', 'merge', 'forget', 'setformat'];

    /** Functions that read or write a variable by its name. */
    private const array VARIABLE_NAME_FUNCTIONS = ['compact', 'extract', 'get_defined_vars'];

    /**
     * The first question runs the validation, and a later `fails()`,
     * `passes()` or `validate()` runs it again. `check()` runs it once.
     *
     * @param  list<MethodCall>  $questions
     */
    private function validatesMoreThanOnce(array $questions): bool
    {
        return count($questions) > 1;
    }

    /**
     * Every use of the variable apart from its assignment, when each one is a
     * question that `Validated` can answer. Null when the variable has another
     * use: a second write, an argument, a closure that captures it.
     *
     * @return list<MethodCall>|null
     */
    private function questionsTo(ClassMethod|Function_|Closure $functionLike, Variable $assigned): ?array
    {
        $name = $assigned->name;
        $questions = [];
        $receivers = [];
        $nested = [];

        foreach ((new NodeFinder())->find($functionLike, static fn (Node $node): bool => $node instanceof FunctionLike && $node !== $functionLike) as $inner) {
            foreach ((new NodeFinder())->findInstanceOf($inner, Variable::class) as $variable) {
                $nested[spl_object_id($variable)] = true;
            }
        }

        foreach ((new NodeFinder())->findInstanceOf($functionLike, MethodCall::class) as $call) {
            if (! $call->var instanceof Variable || $call->var->name !== $name) {
                continue;
            }

            if (! $call->name instanceof Identifier || $call->args !== [] || ! isset(self::VARIABLE_METHODS[$call->name->toLowerString()])) {
                return null;
            }

            $questions[] = $call;
            $receivers[spl_object_id($call->var)] = true;
        }

        // `validated()` on a validator reads the error bag as it is then. `Validated` does not.
        foreach ((new NodeFinder())->findInstanceOf($functionLike, MethodCall::class) as $call) {
            if (in_array($call->var, $questions, true) && (! $call->name instanceof Identifier || in_array($call->name->toLowerString(), self::ERROR_BAG_WRITERS, true))) {
                return null;
            }
        }

        foreach ((new NodeFinder())->findInstanceOf($functionLike, Variable::class) as $variable) {
            if ($variable === $assigned || $variable->name !== $name) {
                continue;
            }

            if (! isset($receivers[spl_object_id($variable)]) || isset($nested[spl_object_id($variable)])) {
                return null;
            }

            if ($variable->getStartTokenPos() < $assigned->getStartTokenPos()) {
                return null;
            }
        }

        return $questions;
    }

    /**
     * Whether the statement asks one of the questions before anything else:
     * at the start of the condition of an `if`, or of the expression of a
     * `return` or an expression statement. A question in a branch or behind
     * `&&` may never be asked, and `check()` validates in every case.
     *
     * @param  list<MethodCall>  $questions
     */
    private function asksIn(Stmt $stmt, array $questions): bool
    {
        $evaluated = match (true) {
            $stmt instanceof If_ => $stmt->cond,
            $stmt instanceof Return_, $stmt instanceof Expression => $stmt->expr,
            default => null,
        };

        while ($evaluated instanceof Expr) {
            if (in_array($evaluated, $questions, true)) {
                return true;
            }

            $evaluated = match (true) {
                $evaluated instanceof BooleanNot, $evaluated instanceof Assign => $evaluated->expr,
                $evaluated instanceof BinaryOp => $evaluated->left,
                $evaluated instanceof MethodCall, $evaluated instanceof PropertyFetch, $evaluated instanceof ArrayDimFetch => $evaluated->var,
                $evaluated instanceof Ternary => $evaluated->cond,
                default => null,
            };
        }

        return false;
    }

    private function readsVariablesByName(ClassMethod|Function_|Closure $functionLike): bool
    {
        return (new NodeFinder())->findFirst($functionLike, function (Node $node): bool {
            if ($node instanceof Variable) {
                return ! is_string($node->name);
            }

            return $node instanceof FuncCall
                && (! $node->name instanceof Name || in_array($node->name->toLowerString(), self::VARIABLE_NAME_FUNCTIONS, true));
        }) instanceof Node;
    }

    /**
     * The statement lists of a function, without those of a function nested
     * in it.
     *
     * @return list<list<Stmt>>
     */
    private function statementLists(ClassMethod|Function_|Closure $functionLike): array
    {
        $nodeFinder = new NodeFinder();
        $nested = [];

        foreach ($nodeFinder->find($functionLike, static fn (Node $node): bool => $node instanceof FunctionLike && $node !== $functionLike) as $inner) {
            foreach ($nodeFinder->find($inner, NodeGroup::isStmtAwareNode(...)) as $node) {
                $nested[spl_object_id($node)] = true;
            }
        }

        $lists = [];

        foreach ($nodeFinder->find($functionLike, NodeGroup::isStmtAwareNode(...)) as $node) {
            if (! isset($nested[spl_object_id($node)])) {
                $lists[] = array_values($this->statementsOf($node));
            }
        }

        return $lists;
    }

    /**
     * @return array<Stmt>
     */
    private function statementsOf(Node $node): array
    {
        if ($node instanceof Block || $node instanceof Closure || $node instanceof Case_ || $node instanceof Catch_
            || $node instanceof ClassMethod || $node instanceof Do_ || $node instanceof Else_ || $node instanceof ElseIf_
            || $node instanceof Finally_ || $node instanceof For_ || $node instanceof Foreach_ || $node instanceof Function_
            || $node instanceof If_ || $node instanceof TryCatch || $node instanceof While_) {
            return $node->stmts ?? [];
        }

        return [];
    }
}
