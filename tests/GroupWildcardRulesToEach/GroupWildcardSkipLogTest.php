<?php declare(strict_types=1);

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;
use ReflectionClass;
use SanderMuller\FluentValidationRector\Internal\Diagnostics;
use SanderMuller\FluentValidationRector\Rector\Concerns\LogsSkipReasons;
use SanderMuller\FluentValidationRector\Rector\GroupWildcardRulesToEachRector;

/**
 * Regression coverage for the skip-log entries emitted by
 * `GroupWildcardRulesToEachRector` at decision-point bails. Each
 * `skip_<reason>.php.inc` fixture under `Fixture/` exercises a
 * specific bail; this test runs the rector with verbose mode enabled
 * and asserts the expected reason string lands in the skip log.
 *
 * Pinning the reason strings here means a future refactor that
 * silently drops or renames a skip message produces a test failure
 * rather than a silent regression.
 */
final class GroupWildcardSkipLogTest extends AbstractRectorTestCase
{
    private ?string $originalVerbose = null;

    private string $originalCwd = '';

    private string $tempCwd = '';

    protected function setUp(): void
    {
        parent::setUp();

        $env = getenv(Diagnostics::VERBOSE_ENV);
        $this->originalVerbose = $env === false ? null : $env;
        putenv(Diagnostics::VERBOSE_ENV . '=1');

        // Switch cwd to a per-test tempdir so the verbose-mode skip log
        // (which Diagnostics derives from cwd) lands inside an isolated
        // dir. Without this, parallel test workers (paratest) targeting
        // the same repo cwd would race on the same log file + sentinel,
        // producing flaky reads. Per-test cwd guarantees per-process,
        // per-test isolation.
        $this->originalCwd = getcwd() ?: sys_get_temp_dir();
        $this->tempCwd = sys_get_temp_dir() . '/group-wildcard-skiplog-' . uniqid('', true);

        if (! mkdir($this->tempCwd) && ! is_dir($this->tempCwd)) {
            $this->fail('Failed to create per-test cwd');
        }

        chdir($this->tempCwd);

        $this->resetSkipLogState();
        $this->unlinkSkipLog();
    }

    protected function tearDown(): void
    {
        $this->unlinkSkipLog();
        $this->resetSkipLogState();

        if ($this->originalVerbose === null) {
            putenv(Diagnostics::VERBOSE_ENV);
            unset($_SERVER[Diagnostics::VERBOSE_ENV], $_ENV[Diagnostics::VERBOSE_ENV]);
        } else {
            putenv(Diagnostics::VERBOSE_ENV . '=' . $this->originalVerbose);
        }

        if ($this->originalCwd !== '') {
            chdir($this->originalCwd);
        }

        if ($this->tempCwd !== '' && is_dir($this->tempCwd)) {
            @rmdir($this->tempCwd);
        }

        parent::tearDown();
    }

    #[DataProvider('skipFixtures')]
    public function testFixtureEmitsExpectedSkipReason(string $fixturePath, string $expectedReasonSubstring): void
    {
        // Copy fixture to a unique temp path so Rector's per-process file
        // cache (path+mtime keyed) doesn't hit a stale entry from
        // GroupWildcardRulesToEachRectorTest having already processed
        // the canonical fixture path in the same suite run.
        $tempFixture = $this->copyFixtureToUniquePath($fixturePath);

        try {
            $this->doTestFile($tempFixture);
        } finally {
            @unlink($tempFixture);
        }

        $logPath = Diagnostics::skipLogPath();
        $this->assertFileExists($logPath, sprintf(
            'Expected skip log at %s after processing %s',
            $logPath,
            basename($fixturePath),
        ));

        $contents = (string) file_get_contents($logPath);

        $this->assertStringContainsString(
            $expectedReasonSubstring,
            $contents,
            sprintf(
                "Fixture '%s' did not emit expected skip reason.\nLog contents:\n%s",
                basename($fixturePath),
                $contents,
            ),
        );
    }

    #[DataProvider('unboundedEachFixtures')]
    public function testUnboundedEachFoldIsLogged(string $fixturePath, string $expectedEntry): void
    {
        $this->assertSame([$expectedEntry], $this->unboundedEachEntriesFor($fixturePath));
    }

    public function testBoundedEachFoldIsNotLogged(): void
    {
        $this->assertSame([], $this->unboundedEachEntriesFor(__DIR__ . '/Fixture/bounded_each_parents.php.inc'));
    }

    public function testGroupThatDoesNotFoldLogsNoUnboundedEach(): void
    {
        $this->assertSame([], $this->unboundedEachEntriesFor(__DIR__ . '/Fixture/nested_bail_keeps_later_group_log_clean.php.inc'));
    }

    /**
     * @return Iterator<string, array{0: string, 1: string}>
     */
    public static function unboundedEachFixtures(): Iterator
    {
        $base = __DIR__ . '/Fixture/';

        yield 'each() with child keys' => [
            $base . 'simple_each.php.inc',
            "folded 'items.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to 'items'",
        ];

        yield 'each() with one rule for every item, on a synthesized parent' => [
            $base . 'flat_wildcard_synthesized_parent.php.inc',
            "folded 'tags.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to 'tags'",
        ];

        yield 'FluentSchema parent' => [
            $base . 'schema_wildcard_folds_to_each.php.inc',
            "folded 'items.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to 'items'",
        ];

        yield 'empty keys argument' => [
            $base . 'empty_keys_array_parent_each.php.inc',
            "folded 'items.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to 'items'",
        ];

        yield 'nested array child, next to a bounded one' => [
            $base . 'nested_array_child_each.php.inc',
            "folded 'content.blocks.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to 'content.blocks'",
        ];
    }

    /**
     * @return list<string> the log lines about an unbounded each() fold
     */
    private function unboundedEachEntriesFor(string $fixturePath): array
    {
        $tempFixture = $this->copyFixtureToUniquePath($fixturePath);

        try {
            $this->doTestFile($tempFixture);
        } finally {
            @unlink($tempFixture);
        }

        $logPath = Diagnostics::skipLogPath();
        $lines = is_file($logPath) ? file($logPath, FILE_IGNORE_NEW_LINES) : [];

        $entries = [];

        foreach ($lines ?: [] as $line) {
            if (str_contains($line, 'into each() on an array with no upper bound')) {
                $entries[] = $line;
            }
        }

        return array_map(
            static fn (string $line): string => substr($line, (int) strpos($line, 'folded ')),
            $entries,
        );
    }

    private function copyFixtureToUniquePath(string $sourcePath): string
    {
        // Use sys_get_temp_dir() rather than dirname($sourcePath) so a
        // crash mid-test doesn't leave `__skiplog_*` files in the
        // Fixture/ directory, where they would be picked up by the
        // sibling AbstractRectorTestCase's `yieldFilesFromDirectory()`
        // provider on the next run and fail with a no-such-fixture
        // contract mismatch.
        $contents = (string) file_get_contents($sourcePath);
        $unique = uniqid('', true);
        $destination = sys_get_temp_dir() . '/skiplog_' . $unique . '_' . basename($sourcePath);
        file_put_contents($destination, $contents);

        return $destination;
    }

    /**
     * @return Iterator<string, array{0: string, 1: string}>
     */
    public static function skipFixtures(): Iterator
    {
        $base = __DIR__ . '/Fixture/';

        yield 'double wildcard' => [
            $base . 'skip_double_wildcard.php.inc',
            "double wildcard or non-first '*' in key suffix",
        ];

        yield 'non-redundant wildcard parent' => [
            $base . 'skip_non_redundant_wildcard.php.inc',
            "wildcard parent 'tags.*' has type-specific rules that would be lost in grouping",
        ];

        yield 'raw array parent (group has non-FluentRule entries)' => [
            $base . 'skip_raw_array_parent.php.inc',
            "wildcard group has non-FluentRule entries — cannot fold to each() (parent: 'interactions')",
        ];

        yield 'wrong parent factory type for each()' => [
            $base . 'skip_wrong_parent_type.php.inc',
            "parent factory string() doesn't support each() — only array() and list() do",
        ];

        yield 'complex concat key (variable prefix — non-static part)' => [
            $base . 'skip_complex_concat_key.php.inc',
            'concat key contains a non-static part (variable / method call)',
        ];

        yield "0.20.0 consumer dogfood — literal-prefix concat key 'credentials.' isn't `'*.'` wildcard form" => [
            $base . 'skip_literal_prefix_concat.php.inc',
            "concat-key prefix 'credentials.' isn't the canonical `'*.'` wildcard form",
        ];

        yield 'wildcard-prefix concat strict prefix routing (`*. `, `*.foo.`, `**.` all fall through to non-canonical-prefix path)' => [
            $base . 'skip_wildcard_prefix_concat_strict_prefix.php.inc',
            "isn't the canonical `'*.'` wildcard form",
        ];

        yield 'wildcard-prefix concat case (d) clobber — sibling non-wildcard `*` rule already exists' => [
            $base . 'skip_wildcard_prefix_concat_clobber.php.inc',
            "wildcard fold target '*' is already used by a non-wildcard sibling rule",
        ];

        yield 'wildcard-prefix concat case (c) const value collision — two consts evaluating to same string' => [
            $base . 'skip_wildcard_prefix_concat_const_collision.php.inc',
            'const value collision in wildcard fold',
        ];

        yield 'nested each() on a child that is not an array' => [
            $base . 'nested_bail_keeps_later_group_log_clean.php.inc',
            "child 'meta.label' is string(), which has no each() — cannot fold its nested keys",
        ];

        yield 'fold onto a parent that already calls each()' => [
            $base . 'skip_fold_onto_existing_each.php.inc',
            "'items' already calls each(), which can set nested rules — folding its wildcard keys could replace them",
        ];

        yield 'nested fold onto a child that already calls each()' => [
            $base . 'skip_fold_onto_existing_each.php.inc',
            "'meta.tags' already calls each(), which can set nested rules — folding its wildcard keys could replace them",
        ];

        yield 'wildcard parent with a typed factory' => [
            $base . 'skip_typed_wildcard_parent.php.inc',
            "wildcard parent 'items.*' has type-specific rules that would be lost in grouping",
        ];

        yield 'nested wildcard parent with a typed factory' => [
            $base . 'skip_typed_wildcard_parent.php.inc',
            "wildcard parent 'meta.rows.*' has type-specific rules that would be lost in grouping",
        ];

        yield 'fold onto a parent with addEachRule()' => [
            $base . 'skip_fold_onto_added_each_rule.php.inc',
            "'items' already calls addEachRule(), which can set nested rules — folding its wildcard keys could replace them",
        ];

        yield 'fold onto a parent whose children() overlaps each()' => [
            $base . 'skip_fold_onto_existing_children_or_when.php.inc',
            "'items' already calls children(), which can set nested rules",
        ];

        yield 'fold onto a parent with a when() callback' => [
            $base . 'skip_fold_onto_existing_children_or_when.php.inc',
            "'tags' already calls when(), which can set nested rules",
        ];

        yield 'nested wildcard parent with type-specific rules' => [
            $base . 'skip_nested_non_redundant_wildcard_parent.php.inc',
            "wildcard parent 'meta.links.*' has type-specific rules that would be lost in grouping",
        ];

        yield '0.19.1 RuleSet::from() with non-literal argument' => [
            $base . 'skip_ruleset_from_non_literal_argument.php.inc',
            'RuleSet::from() argument is not a literal array',
        ];

        yield '0.19.1 RuleSet::from() inside rules() with multiple top-level returns' => [
            $base . 'skip_ruleset_from_multi_return.php.inc',
            'rules() body has multiple top-level return statements',
        ];

        yield '0.19.1 codex-review #2 — bare-array branch + bare-array branch (mixed-branch unified bail)' => [
            $base . 'skip_mixed_branch_returns.php.inc',
            'rules() body has multiple top-level return statements',
        ];
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config/configured_grouping_rule.php';
    }

    private function unlinkSkipLog(): void
    {
        foreach (Diagnostics::allSkipLogArtifacts() as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    private function resetSkipLogState(): void
    {
        $reflection = new ReflectionClass(GroupWildcardRulesToEachRector::class);
        $traitNames = array_map(
            static fn (object $t): string => $t::class,
            $reflection->getTraits(),
        );

        if (! in_array(LogsSkipReasons::class, $traitNames, true)) {
            return;
        }

        foreach (['loggedSkips', 'logSessionVerified'] as $propName) {
            if ($reflection->hasProperty($propName)) {
                $prop = $reflection->getProperty($propName);
                $prop->setValue(null, $propName === 'loggedSkips' ? [] : false);
            }
        }
    }
}
