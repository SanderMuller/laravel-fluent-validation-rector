<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\EmittedMethodsExist;

use Iterator;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Application\ApplicationFileProcessor;
use Rector\Configuration\ConfigurationFactory;
use Rector\NodeTypeResolver\Reflection\BetterReflection\SourceLocatorProvider\DynamicSourceLocatorProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use SanderMuller\FluentValidation\FluentRule;

/**
 * The converters build fluent method calls from rule names. A call to a
 * method that the rule class does not have is a fatal error in the converted
 * app, and no fixture shows it. This test gives the converters every type
 * token with every rule name and argument shape, and checks each emitted
 * method on the class that the `FluentRule::` factory returns.
 */
final class EmittedMethodsExistTest extends AbstractRectorTestCase
{
    private const array TYPE_TOKENS = [
        'string', 'numeric', 'integer', 'boolean', 'array', 'date', 'file', 'image',
        'email', 'url', 'uuid', 'ulid', 'ip', 'password', 'ipv4', 'ipv6', 'mac_address', 'json',
        'timezone', 'hex_color', 'active_url', 'list', 'declined',
        'email:rfc,strict,dns,spoof,filter', 'email:filter_unicode',
        self::NO_TYPE,
    ];

    private const array RULE_NAMES = [
        'required', 'nullable', 'sometimes', 'filled', 'present', 'missing', 'prohibited', 'accepted',
        'declined', 'confirmed', 'bail', 'distinct', 'lowercase', 'uppercase', 'json', 'timezone',
        'exclude', 'alpha', 'alpha_dash', 'alpha_num', 'alpha_numeric', 'ascii', 'active_url', 'ipv4',
        'ipv6', 'mac_address', 'hex_color', 'current_password', 'list', 'min', 'max', 'exactly', 'size',
        'digits', 'digits_between', 'min_digits', 'max_digits', 'multiple_of', 'between', 'decimal',
        'same', 'different', 'after', 'before', 'after_or_equal', 'before_or_equal', 'date_equals',
        'date_format', 'format', 'greater_than', 'less_than', 'greater_than_or_equal_to',
        'less_than_or_equal_to', 'gt', 'gte', 'lt', 'lte', 'in_array', 'regex', 'not_regex',
        'starts_with', 'ends_with', 'doesnt_start_with', 'doesnt_end_with', 'in', 'not_in', 'exists',
        'unique', 'required_if', 'required_unless', 'required_with', 'required_with_all',
        'required_without', 'required_without_all', 'required_if_accepted', 'required_if_declined',
        'exclude_if', 'exclude_unless', 'exclude_with', 'exclude_without', 'prohibited_if',
        'prohibited_unless', 'prohibited_if_accepted', 'prohibited_if_declined', 'prohibits',
        'missing_if', 'missing_unless', 'missing_with', 'missing_with_all', 'present_if',
        'present_unless', 'present_with', 'present_with_all', 'accepted_if', 'declined_if', 'url',
        'uuid', 'ulid', 'ip', 'email', 'string', 'integer', 'numeric', 'boolean', 'array', 'date',
        'file', 'image', 'mimes', 'mimetypes', 'extensions', 'dimensions', 'contains', 'enum',
        'required_array_keys', 'password',
    ];

    /** Stands for a field without a type rule. */
    private const string NO_TYPE = 'no type';

    /**
     * Rule objects, builders and concatenated rule strings that the array
     * converter turns into method calls.
     */
    private const array RULE_EXPRESSIONS = [
        "Rule::in(['a', 'b'])", "Rule::notIn(['a', 'b'])", "Rule::unique('posts')", "Rule::exists('posts', 'id')",
        'Rule::enum(Suit::class)', "Rule::contains(['a'])", "Rule::doesntContain(['a'])",
        "Rule::unique('posts')->ignore(1)", "Rule::exists('posts')->where('status', 1)",
        'Rule::requiredIf(true)', 'Rule::requiredUnless(fn () => true)', 'Rule::excludeIf(true)',
        'Rule::excludeUnless(true)', 'Rule::prohibitedIf(true)', 'Rule::prohibitedUnless(true)',
        "'max:' . \$this->limit", "'required_if:' . \$this->other", "'regex:' . \$this->pattern",
        "'after:' . \$this->start", "'in:' . \$this->options", "'exists:' . \$this->table",
        "new Unique('posts')", "new Exists('posts')", 'new Password(8)', 'Password::min(8)->letters()',
        'Email::default()->strict()', '(new Email())->rfcCompliant()', "File::types(['pdf'])->max(10)",
        'Rule::dimensions()->maxWidth(100)',
    ];

    /**
     * Null is a rule without arguments. One number serves the rules with one
     * argument, and two numbers serve the rules with two or with a list.
     */
    private const array ARGUMENT_SHAPES = [null, '3', '2,4'];

    #[DataProvider('provideTypeTokens')]
    public function testEveryEmittedMethodExistsOnTheRuleClass(string $typeToken): void
    {
        $missing = [];
        $chainCount = 0;

        foreach ($this->sources($typeToken) as $path => $source) {
            foreach ($this->fluentChains($this->convert($source)) as [$factory, $methods]) {
                ++$chainCount;
                $class = $this->factoryReturnClass($factory);

                if (! $class instanceof ReflectionClass) {
                    $missing[] = sprintf('%s: FluentRule::%s() does not exist', $path, $factory);

                    continue;
                }

                foreach ($methods as $method) {
                    if (! $class->hasMethod($method)) {
                        $missing[] = sprintf('%s: %s::%s() does not exist (FluentRule::%s())', $path, $class->getShortName(), $method, $factory);
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)));
        // Guards the test itself: a converter that stops converting finds no method to check.
        $this->assertGreaterThan(count(self::RULE_NAMES) * 8, $chainCount);
    }

    /** @return Iterator<string, array{string}> */
    public static function provideTypeTokens(): Iterator
    {
        foreach (self::TYPE_TOKENS as $typeToken) {
            yield $typeToken => [$typeToken];
        }
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/configured_rule.php';
    }

    /**
     * One source file for each way a rule reaches the converters.
     *
     * @return array<string, string>
     */
    private function sources(string $typeToken): array
    {
        $typePrefix = $typeToken === self::NO_TYPE ? '' : $typeToken . '|';
        $typeItem = $typeToken === self::NO_TYPE ? '' : "'" . $typeToken . "', ";

        $strings = [];
        $arrays = [];
        $tuples = [];
        $objects = [];
        $attributes = [];
        $index = 0;

        foreach (self::RULE_NAMES as $ruleName) {
            foreach (self::ARGUMENT_SHAPES as $arguments) {
                $rule = $arguments === null ? $ruleName : $ruleName . ':' . $arguments;
                $key = 'f' . $index++;

                $strings[] = sprintf("'%s' => '%s%s',", $key, $typePrefix, $rule);
                $arrays[] = sprintf("'%s' => [%s'%s'],", $key, $typeItem, $rule);
                $attributes[] = sprintf("#[Validate('%s%s')]\n    public \$%s;", $typePrefix, $rule, $key);

                if ($arguments !== null) {
                    $tuples[] = sprintf("'%s' => [%s['%s', %s]],", $key, $typeItem, $ruleName, $arguments);
                }
            }
        }

        foreach (self::RULE_EXPRESSIONS as $expression) {
            $key = 'f' . $index++;
            $objects[] = sprintf("'%s' => [%s%s],", $key, $typeItem, $expression);

            // An attribute argument must be a constant expression.
            if (! str_contains($expression, '$') && ! str_contains($expression, 'fn ')) {
                $attributes[] = sprintf("#[Validate([%s%s], as: 'Label', message: 'Wrong.')]\n    public \$%s;", $typeItem, $expression, $key);
            }
        }

        $key = 'f' . $index;
        $attributes[] = sprintf("#[Validate('%smax:3', as: 'Label', message: 'Wrong.')]\n    public \$%s;", $typePrefix, $key);

        $imports = "use Illuminate\\Validation\\Rule;\nuse Illuminate\\Validation\\Rules\\Email;\nuse Illuminate\\Validation\\Rules\\Exists;\nuse Illuminate\\Validation\\Rules\\File;\nuse Illuminate\\Validation\\Rules\\Password;\nuse Illuminate\\Validation\\Rules\\Unique;\n";

        $formRequest = static fn (array $entries): string => sprintf(
            "<?php\n\nuse Illuminate\\Foundation\\Http\\FormRequest;\n%s\nclass GeneratedRequest extends FormRequest\n{\n    public function rules(): array\n    {\n        return [\n            %s\n        ];\n    }\n}\n",
            $imports,
            implode("\n            ", $entries),
        );

        return [
            'string' => $formRequest($strings),
            'array' => $formRequest($arrays),
            'tuple' => $formRequest($tuples),
            'object' => $formRequest($objects),
            'attribute' => sprintf(
                "<?php\n\n%suse Livewire\\Attributes\\Validate;\nuse Livewire\\Component;\n\nclass GeneratedComponent extends Component\n{\n    %s\n}\n",
                $imports,
                implode("\n\n    ", $attributes),
            ),
        ];
    }

    private function convert(string $source): string
    {
        $directory = sys_get_temp_dir() . '/emitted-methods-' . uniqid('', true);
        mkdir($directory);
        $filePath = $directory . '/Generated.php';
        file_put_contents($filePath, $source);

        try {
            $this->make(DynamicSourceLocatorProvider::class)->setFilePath($filePath);
            $configuration = $this->make(ConfigurationFactory::class)->createForTests([$filePath]);
            $this->make(ApplicationFileProcessor::class)->processFiles([$filePath], $configuration);

            return (string) file_get_contents($filePath);
        } finally {
            @unlink($filePath);
            @rmdir($directory);
        }
    }

    /**
     * Every `FluentRule::factory()->a()->b()` chain in the code, as the factory
     * name and the method names.
     *
     * @return list<array{string, list<string>}>
     */
    private function fluentChains(string $code): array
    {
        $nodes = (new ParserFactory())->createForHostVersion()->parse($code) ?? [];
        $nodeFinder = new NodeFinder();
        $inner = [];

        /** @var list<MethodCall> $methodCalls */
        $methodCalls = $nodeFinder->findInstanceOf($nodes, MethodCall::class);

        foreach ($methodCalls as $methodCall) {
            $inner[spl_object_id($methodCall->var)] = true;
        }

        $chains = [];

        /** @var list<MethodCall|StaticCall> $calls */
        $calls = $nodeFinder->find($nodes, static fn (Node $node): bool => $node instanceof MethodCall || $node instanceof StaticCall);

        foreach ($calls as $call) {
            if (isset($inner[spl_object_id($call)])) {
                continue;
            }

            $methods = [];

            while ($call instanceof MethodCall) {
                if ($call->name instanceof Identifier) {
                    $methods[] = $call->name->toString();
                }

                $call = $call->var;
            }

            if (! $call instanceof StaticCall || ! $call->class instanceof Name || ! $call->name instanceof Identifier) {
                continue;
            }

            if ($call->class->getLast() !== 'FluentRule') {
                continue;
            }

            $chains[] = [$call->name->toString(), array_reverse($methods)];
        }

        return $chains;
    }

    /** @return ReflectionClass<object>|null */
    private function factoryReturnClass(string $factory): ?ReflectionClass
    {
        if (! method_exists(FluentRule::class, $factory)) {
            return null;
        }

        $returnType = (new ReflectionMethod(FluentRule::class, $factory))->getReturnType();

        if (! $returnType instanceof ReflectionNamedType || ! class_exists($returnType->getName())) {
            return null;
        }

        return new ReflectionClass($returnType->getName());
    }
}
