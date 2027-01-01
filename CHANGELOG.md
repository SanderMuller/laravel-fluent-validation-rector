# Changelog

All notable changes to `sandermuller/laravel-fluent-validation-rector` will be documented in this file.

## 1.22.1 - 2027-01-01

### Fixed

- The `SCHEMA` set could remove a `use SanderMuller\FluentValidation\FluentRule;` import that the file still needs, and the code then failed with a "class not found" error (#21). It happened in two cases:
  - A form request with `FluentRule` in `rules()` had string or array rules in another method, and the same run converted those.
  - A trait, enum or interface in the same file used `FluentRule`.

If an earlier version removed the import from your code, add it back by hand.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.22.0...1.22.1

## 1.22.0 - 2026-12-23

### Breaking

- Dropped PHP 8.3. This version requires PHP 8.4 or later; stay on `~1.21.1` for PHP 8.3 (#13).

### Added

- Added `UseValidatedInputNullableBooleanRector` to the opt-in `VALIDATED_INPUT` set. It needs laravel-fluent-validation 1.58.0; older versions are left alone:
  ```php
  // before
  $featured = $safe->filled('is_featured') ? $safe->boolean('is_featured') : null;
  // after
  $featured = $safe->nullableBoolean('is_featured');
  ```

### Internal

- Added PHP 8.6 to the test matrix (#15).
- Pinned every GitHub Action to a full commit SHA (#14).

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.21.1...1.22.0

## 1.21.1 - 2026-12-13

<!-- verified-sha: 87bc893aa1fcedc25d8cad2adf9c34bfb8b0c1c8 -->

## Fixed

- The string, array and Livewire attribute converters emitted a method that the fluent rule class does not have, and the converted code failed at runtime. `'boolean|max:3'` became `FluentRule::boolean()->max(3)`, `['declined', 'max:3']` became `FluentRule::declined()->max(3)`, and `'date|regex:...'` became `FluentRule::date()->regex(...)`. Such a rule now stays as `->rule('max:3')`.
- A chained `Rule::unique(...)->ignore(...)` or `Rule::exists(...)->where(...)` next to a `boolean`, `array`, `file`, `image`, `password` or `declined` rule became `->unique(...)` or `->exists(...)`, which those rule classes do not have. It now stays as `->rule(Rule::unique(...)->ignore(...))`.

If an earlier version converted such a rule in your code, change the call back to `->rule('...')` by hand: the rule does not rewrite code that is already fluent.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.21.0...1.21.1

## 1.21.0 - 2026-12-13

<!-- verified-sha: 3cfcfca4f828f7f8493520933ee199b68bb01df1 -->

## Added

- `ValidatorToRuleSetRector`, in the new opt-in set `FluentValidationSetList::RULE_SET`. It rewrites an inline validator to `RuleSet::from()`:

  ```php
  // before
  $validated = Validator::make($input, ['title' => FluentRule::string()->required()])->validate();

  $validator = validator($input, ['title' => 'required|string']);

  if ($validator->fails()) {
      return $validator->messages()->first();
  }

  // after
  $validated = RuleSet::from(['title' => FluentRule::string()->required()])->validate($input);

  $validator = RuleSet::from(['title' => 'required|string'])->check($input);

  if ($validator->fails()) {
      return $validator->errors()->first();
  }
  ```

  The set is not part of `ALL`. The rule converts a validator only when `RuleSet` and Laravel's validator give the same validated data and the same errors. It leaves wildcard keys, fluent chains with `each()`, `children()`, `exclude*()` or `accepted()`, rules it cannot read, and `$request->validate()`. See [Inline validators to RuleSet](https://sandermuller.github.io/laravel-fluent-validation-rector/rule-set).

## Changed

- Requires `sandermuller/laravel-fluent-validation` ^1.48.3 (was ^1.45.1). On an older version, pin this package below 1.21.

## Fixed

- `'numeric|digits:4'` and `'numeric|digits_between:2,4'` converted to `FluentRule::numeric()->digits(4)` and `->digitsBetween(2, 4)`. Those methods add the `integer` rule, which refuses a value with a leading zero such as `0123`. Both now convert to `->rule('digits:4')` and `->rule('digits_between:2,4')`. A field with `integer` in the source still gets `->digits()`.
- `'string|digits:4'` converted to `FluentRule::string()->digits(4)`, a method that does not exist. It now converts to `FluentRule::string()->rule('digits:4')`.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.20.0...1.21.0

## 1.20.0 - 2026-12-13

<!-- verified-sha: 9e735190c2694cdd0af950b2a331d4959def6dc3 -->

## Added

- `ValidationArrayToFluentRuleRector` converts fields that use `Rule::when()` or `Rule::unless()`. The call moves into the fluent chain unchanged:

  ```php
  // before
  'code' => [Rule::requiredIf(fn (): bool => $this->strict), Rule::unless($isLegacy, ['numeric', 'max:9999'])],

  // after
  'code' => FluentRule::field()
      ->requiredIf(fn(): bool => $this->strict)
      ->rule(Rule::unless($isLegacy, ['numeric', 'max:9999'])),
  ```

  The field keeps its native array when the fluent form could validate differently: a callable condition, a branch with an implicit, flow, `array` or `list` rule, a closure or variable branch, named arguments, a wildcard or non-literal key, or a sibling `bail` / `exclude*` rule. See [String and array converters](https://sandermuller.github.io/laravel-fluent-validation-rector/converters). `Rule::forEach()` still stays native.

## Fixed

- `validator()->make($data, [...])` and `make()` on a factory typed with `Illuminate\Contracts\Validation\Factory` were never converted. Both converters now handle them like `Validator::make()`.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.19.0...1.20.0

## 1.19.0 - 2026-12-13

<!-- verified-sha: e937fb41201535f29974339a90b6e018b398d031 -->

## Added

- `ValidationStringToFluentRuleRector` and `ValidationArrayToFluentRuleRector` now convert a `validator($data, [...])` call without a leading `\` in a namespaced file. Before, only `\validator(...)` or a call in a file without a namespace converted. The call converts when it resolves to Laravel's global `validator()` helper. A namespaced `validator()` function that Rector can load, for example through the project autoloader, still keeps the call as it is. See [Detection and limitations](https://sandermuller.github.io/laravel-fluent-validation-rector/limitations).

## Changed

- The minimum `rector/rector` version is now 2.9.3. Rector 2.9.3 changed the indentation of multiline method-call arguments, and this keeps the converted output the same on every supported Rector version.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.18.0...1.19.0

## 1.18.0 - 2026-12-03

<!-- verified-sha: d8597d5cec3faa849864394d930e454424300a77 -->
### Added

- `GroupWildcardRulesToEachRector` writes an actionable [skip-log](https://sandermuller.github.io/laravel-fluent-validation-rector/diagnostics) entry when a fold creates an `each()` with no upper bound: `folded 'items.*' into each() on an array with no upper bound — add ->max(N), ->between(min, N) or ->exactly(N) to 'items'`. The flat rules had no limit either, but the `noUnboundedArrayEach` rule of laravel-fluent-validation-phpstan only reports the `each()` form.

### Fixed

These fixes are all in `GroupWildcardRulesToEachRector`:

- A nested wildcard rule such as `'meta.tags.*' => FluentRule::string()` was dropped, so the items were no longer validated. It now becomes `->each(FluentRule::string())` on `tags`.
- A nested wildcard under a missing child (`'meta.rows.*.name'`) gave `FluentRule::field()->each(...)`, and one under a non-array child gave `FluentRule::string()->each(...)`. Both throw at runtime. A missing child now gets `FluentRule::array()`. For a child whose rule has no `each()`, the group is skipped.
- A wildcard rule with a typed factory, such as `'items.*' => FluentRule::string()->required()`, was absorbed as if it only repeated presence modifiers, which dropped the type check. Only a bare `array()` or a `field()` is absorbed now.
- A fold onto a parent that already sets nested rules replaced those rules. This covers `each()`, `addEachRule()`, `mergeEachRules()`, `children()`, `addChildRule()`, `mergeChildRules()` and a `when()` or `unless()` callback. The fold now skips that group.
- `FluentRule::list()` parents now fold to `each()` and `children()` like `array()`.
- When a nested child made the group skip, the file could still get an unused `FluentRule` import and a log entry for the fold that did not happen.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.17.0...1.18.0

## 1.17.0 - 2026-12-03

<!-- verified-sha: 2266a39e7e5d69b529435ae46a4b90e978d41d71 -->
### Changed

- **Requires `sandermuller/laravel-fluent-validation` ^1.45.1** (was ^1.32.0). Older versions report `max` before the email format check, and compile presence conditionals after the password and email checks. On an older fluent-validation, pin the rector to `>=1.9 <1.17`.
- `ConvertToFluentSchemaRector`, the `UseValidatedInput*` rules and the password/email conversions no longer check which fluent-validation version is installed.

### Fixed

- Fixed decimal arguments becoming strings: `'numeric|min:0.01'` gave `->min('0.01')`, which throws a `TypeError` under `strict_types`. It now gives `->min(0.01)`. The same applies to `max`, `between` and `multipleOf`, and to tuples such as `['min', '0.01']` and `['max', '255']`.
- An argument that the typed method can't take exactly now stays in `->rule(...)`. Examples: a decimal on an `int` method (`string|max:1.5`, `digits:1.5`), `1e3`, `1.50`, and numbers that would round.
- `SimplifyRuleWrappersRector` no longer turns `->rule('max:1e3')` into `->max('1e3')` or `->rule(['min', -1.5])` on a string rule into `->min(-1.5)`.
- When `SimplifyFluentRuleRector` merges `min()` and `max()` into `between()`, a multi-line `->each([...])` array in the same chain keeps one item per line.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.16.3...1.17.0

## 1.16.3 - 2026-12-01

<!-- verified-sha: 316a2d00c07195abce272608ab0b8f642e6d3a96 -->
### Changed

- `UpdateRulesReturnTypeDocblockRector` now narrows `@return` types that allow only strings, scalars or arrays.
- Converters now replace a strings-or-arrays `@return`, such as `array<string, list<string>>`, with the standard rules union.

### Fixed

- Fixed the `FluentRuleContract` import being removed when another rule had read the docblock first.
- Fixed a duplicate `use` when the file already imports another class with the same short name.
- Docblocks now use the fully qualified name when the contract is aliased or the file has several namespaces.
- Fixed a `@return` mentioned in prose being rewritten instead of the real tag.

**Full changelog:** https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.16.2...1.16.3

## 1.16.2 - 2026-11-20

<!-- verified-sha: f86cb2c6fc787e812c7a6430521984a8b93498f3 -->
### Fixed

- When an ancestor's own `rules()` keeps `ConvertToFluentSchemaRector` from renaming a request's `rules()` to `schema()`, the skip log now names that ancestor. When the ancestor's `rules()` is only `return [];`, the entry says to remove it. Before, the entry said only "an ancestor", so with many requests on one base class it did not show which class to fix. Which requests convert does not change.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.16.1...1.16.2

## 1.16.1 - 2026-11-20

<!-- verified-sha: a350e8179e2f8b5ee67fbcb1f30126665bf703d0 -->
### Fixed

- `GroupWildcardRulesToEachRector` no longer folds wildcard keys in a rules array that holds a spread item (`...$this->sharedRules()`), or in a method whose result another method of the same class combines through a spread, `array_merge()` or `+`. Before, the fold could create a parent key, for example `'summary' => FluentRule::array()->children([...])`, that replaced a rule with the same key when the arrays were combined. So `required` on the parent could be lost.
- `GroupWildcardRulesToEachRector` no longer folds wildcard keys in a non-private method of a non-final class when a subclass in the project calls that method, for example `parent::rules()` or `$this->sharedRules()`. A subclass that adds or `put()`s its own key could replace a folded parent key. The rector scans the project once per run and skips `vendor/`. The check is conservative: it also skips the fold when no key collides. Each skip writes a skip-log entry.

### Documentation

- The converter docs now describe two changes to error messages when a rule converts to `email()`, `url()`, `uuid()` or `ip()`. Whether a value passes does not change. A non-string value gets an extra "must be a string" message. On laravel-fluent-validation 1.42.0 and later, `email()` also reports the format error before the `max` error. New parity tests cover both.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.16.0...1.16.1

## 1.16.0 - 2026-11-19

<!-- verified-sha: 2ee7826947def61bc6b35506eb220714ee7545ff -->
### Added

- On laravel-fluent-validation 1.45.1 or later, `PromoteFieldFactoryRector` and `ValidationArrayToFluentRuleRector` again convert password and email rules that have `requiredIf()`, `requiredUnless()`, `excludeIf()`, `excludeUnless()`, `prohibitedIf()` or `prohibitedUnless()` with a closure or bool argument. 1.45.1 runs those conditions before the password or email check, so `password()` and `email()` give the same result as the original rules. The rector checks how the installed version orders these rules. On older versions it still leaves these rules as they are, as 1.15.0 and 1.15.1 did.

### Fixed

- The rector no longer keeps skipping a parent class in later runs. It records parent classes that a child changes as a plain array, and that record now applies to one run only. Before, it stayed in a temp file, so a parent marked unsafe once stayed unconverted in every later run from the same project, even after the child changed.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.15.1...1.16.0

## 1.15.1 - 2026-11-19

<!-- verified-sha: 1c3e1f942176069a24c6ddddf71c5a11c286e9bb -->
### Fixed

- `PromoteFieldFactoryRector` no longer promotes an email chain that has `requiredIf()`, `requiredUnless()`, `excludeIf()`, `excludeUnless()`, `prohibitedIf()` or `prohibitedUnless()` with a closure or bool argument. `email()` runs those conditions after the email check, so `string()->excludeIf(fn () => true)->rule(Email::default())` became a chain that failed a value the original excluded. 1.15.0 fixed the same case for `password()`.
- `ValidationArrayToFluentRuleRector` no longer converts a rules array to `password()` or `email()` when the array holds one of these conditionals, as `Rule::excludeIf(...)` or `new ExcludeIf(...)`. For example, `[Rule::excludeIf(fn () => true), 'required', Password::default()]` became a chain that failed values the array excluded. These arrays now stay as they are.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.15.0...1.15.1

## 1.15.0 - 2026-11-19

<!-- verified-sha: 6fb4bd956dfc7b53a341f6f1b8f93a1335e0e926 -->
### Added

- `PromoteFieldFactoryRector` now promotes `string()->...->rule(Password::default())` chains that use `different()` or `notIn()` to `FluentRule::password()`. This needs laravel-fluent-validation 1.45 or later, which adds both methods to `PasswordRule`. On older versions these chains stay on `string()`. A `->notIn()` after the `->rule(Password::...)` call also stays on `string()`, because `password()` checks `notIn` before the password rules.

### Fixed

- `PromoteFieldFactoryRector` no longer promotes a password chain that has `requiredIf()`, `requiredUnless()`, `excludeIf()`, `excludeUnless()`, `prohibitedIf()` or `prohibitedUnless()` with a closure or bool argument. `password()` runs those conditions after the password rules, so `string()->excludeIf(fn () => true)->rule(Password::default())` became a chain that failed a value the original excluded. With a field name as the first argument, the chain is still promoted.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.14.0...1.15.0

## 1.14.0 - 2026-11-19

<!-- verified-sha: d122f7bd6d46e684a496b99585962af011c9cbfa -->
### Added

- `PromoteFieldFactoryRector` turns `field()` with a type token into the typed factory: `FluentRule::field()->nullable()->rule('array')` becomes `FluentRule::array()->nullable()`. This works for `string`, `array`, `boolean` and `numeric`, and `->rule('numeric')->rule('integer')` becomes `integer()`. The compiled rules stay the same. The rule leaves a chain alone when the result could differ, for example when another constraint comes before the token.

### Fixed

- `ConvertToFluentSchemaRector` no longer renames `rules()` to `schema()` when an ancestor declares its own `rules()` that does not convert, for example an abstract base with `rules(): array { return []; }`. After such a rename, `$request->rules()` returned the ancestor's rules, so a test or static-analysis rule that calls `rules()` directly saw the wrong rules. Request validation itself was not affected. The class is now skipped, with an actionable skip-log entry.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.13.0...1.14.0

## 1.13.0 - 2026-11-19

<!-- verified-sha: f7a076f6770883b5dac118a8fc1c28f02d3b3bef -->
### Added

- Three new rules in the opt-in `VALIDATED_INPUT` set:
  
  - `UseValidatedInputNullableIntegerRector` turns `$safe->filled('k') ? $safe->integer('k') : $fallback` into `$safe->nullableInteger('k', $fallback)`. It needs laravel-fluent-validation 1.43.0 or later.
  - `UseValidatedInputDateRector` turns `$safe->filled('k') ? $safe->date('k') : null` into `$safe->date('k')`, because `date()` already returns null for a blank field. It also accepts the inverted `isNotFilled()` form.
  - `UseValidatedInputEnumRector` turns `Status::tryFrom($safe->string('k')->value())` into `$safe->enum('k', Status::class)`, for a string-backed enum with no blank or numeric case value. For a float with a fraction, `enum()` also logs a deprecation, and for an array it throws a `TypeError` where the original returned null. Enum, `string` and `in` validation reject both values.
  
- The date and enum rules work on Laravel's own `ValidatedInput` and on a `Request`, so they need no laravel-fluent-validation upgrade.
  
- On Laravel 12, `FormRequest::safe()` is typed `ValidatedInput|array`, so the `VALIDATED_INPUT` rules skip reads through `$request->safe()`. They fire on Laravel 13, or with `HasFluentRules` from laravel-fluent-validation 1.40.0. The docs now say so.
  

### What's Changed

* build(deps): bump actions/checkout from 6 to 7 by @dependabot[bot] in https://github.com/SanderMuller/laravel-fluent-validation-rector/pull/8
* build(deps): bump actions/cache from 5 to 6 by @dependabot[bot] in https://github.com/SanderMuller/laravel-fluent-validation-rector/pull/9
* build(deps-dev): bump source-map-js from 1.2.1 to 1.2.4 in /docs in the npm_and_yarn group across 1 directory by @dependabot[bot] in https://github.com/SanderMuller/laravel-fluent-validation-rector/pull/10

### New Contributors

* @dependabot[bot] made their first contribution in https://github.com/SanderMuller/laravel-fluent-validation-rector/pull/8

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.12.0...1.13.0

## 1.12.0 - 2026-11-19

<!-- verified-sha: dcbfe4f72750f0df190428020a056dc5e8dce0f5 -->
### Added

- A new opt-in set, `FluentValidationSetList::VALIDATED_INPUT`, that is not part of `ALL`. Its rules rewrite reads of `SanderMuller\FluentValidation\ValidatedInput`:
  - `UseValidatedInputNullableStringRector` turns `$safe->filled('k') ? $safe->string('k')->value() : $fallback` into `$safe->nullableString('k', $fallback)`. It also accepts `str()`, `->toString()`, a `(string)` cast, `strval()`, and the inverted `! filled()` / `isNotFilled()` forms. It needs laravel-fluent-validation 1.41.0 or later.
  - `UseValidatedInputFileRector` turns `$safe->input('k') instanceof UploadedFile ? $safe->input('k') : null` into `$safe->file('k')`. It needs laravel-fluent-validation 1.40.0 or later.
  

### Changed

- A plain `email` rule, `Rule::email()` and `new Email()` now convert to `FluentRule::email(defaults: false)`. These rules do not apply the app's `Email::defaults()`, and `FluentRule::email()` does, so the converted rule now validates the same as the original rule. `Email::default()` still converts to `FluentRule::email()`.

### Fixed

- Email modes are kept: `email:rfc,dns` converts to `FluentRule::email()->rfcCompliant()->validateMxRecord()`, and `strict`, `spoof`, `filter` and `filter_unicode` map the same way. Before, the converters dropped them.
- A type rule with arguments that have no fluent equivalent, such as `array:name,email` or an unknown email mode, stays unconverted. Before, the converters dropped the arguments.
- On Rector 2.8, `AddHasFluentRulesTraitRector` no longer inserts the trait on every pass and hangs, and the `FluentRule` import is no longer added twice. The import order is now the same on every supported Rector version.
- Livewire message migration takes the message from the `#[Validate]` attribute that converts, also when an earlier attribute stays unconverted.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.11.1...1.12.0

## 1.11.1 - 2026-07-16

<!-- verified-sha: 818c9ab26235638afe8450cd7051997d7780e63b -->
### Fixed

- **`ConvertToFluentSchemaRector` stays compatible with laravel-fluent-validation 1.33's `rules()` fallback.** 1.33 added a fallback `rules()` on the `HasFluentRules` trait that re-exposes `schema()`, so `ReflectionClass::hasMethod('rules')` now reports `true` on every class using the trait. The rector's parent-conversion probe used that check to recognize a base already converted to a `schema(FluentSchema)`-only builder and rewrite a child's `parent::rules()` → `parent::schema($rules)`; the fallback made the probe stop recognizing such a base, so re-running `SCHEMA` over a partly-converted inheritance chain left the child unconverted. The probe now discounts the trait's fallback — identified by its declaring file, the same signal the runtime's own `rules()`-source detection uses — and counts only a genuinely declared or inherited `rules()`. Backward-compatible: on 1.32 (no fallback) a schema-only base has no `rules()` at all, so the check is correct on both versions. The composer floor stays `^1.32.0`; verified against the full `SCHEMA` suite on 1.32.0 and 1.33.0.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.11.0...1.11.1

## 1.11.0 - 2026-07-14

<!-- verified-sha: 3106dd6f5692eefdca1b27496637199ae018ea01 -->
### Added

- **`ConvertToFluentSchemaRector` converts children of an already-`schema()` base.** When a base was converted to a `schema(FluentSchema)` builder in an earlier pass — its `rules()` renamed away — a child that calls `parent::rules()` is now rewritten to `parent::schema($rules)` instead of being left stranded. The base is recognized by reflection as a `schema()`-only ancestor (no `rules()` resolvable anywhere on it) — a concrete on-disk fact, independent of the run's file set — so re-running `SCHEMA` over a partly-converted inheritance chain finishes a previously-stranded child rather than dangling on a `parent::rules()` the base no longer has.
- **`FluentRule::` chains inside closures now convert.** A rule built inside a plain `function () { … }` closure — e.g. a `->when(…, function (RuleSet $rules) { return $rules->put('x', FluentRule::integer()…); })` callback — is rewritten onto the injected builder, and the closure gains a `use ($builder)` capture so the builder is in scope there. The builder name is chosen to avoid clashing with the closure's own parameters (falling back from `$rules` to `$schema`, …). Arrow functions auto-capture and need no `use`. Previously such a body was refused.

### Fixed

- **A rule call the builder can't reach is now skip-logged instead of silently dropped.** When a `rules()` builds a `FluentRule::` chain inside an anonymous class or a nested named function (which the injected builder cannot be threaded into) *and* also calls `parent::rules()`, the converter now emits an actionable skip-log — leaving it as `rules()` would strand `parent::rules()` once the base converts. It was previously a silent no-op.

### Internal

- Extracted the reflection-based `rules()`/`schema()`-surface inspection into an `InspectsReflectedRuleSurface` concern, keeping the rector's class cognitive-complexity in range.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.10.0...1.11.0

## 1.10.0 - 2026-07-13

<!-- verified-sha: bbaa46759e0c2b40223c1dd0df9feac92c37f828 -->
### Added

- **`ConvertToFluentSchemaRector` now converts inheritance chains.** A child `rules()` that calls `parent::rules()` (or `self::`/`static::`/`$this->rules()`) is rewritten to the `schema($rules)` builder form — `parent::rules()` becomes `parent::schema($rules)` — when the parent provably converts. Provability is resolved by reflection, walking the full ancestor `rules()`-chain: a concrete (or `#[FluentRules]`-opted) `HasFluentRules` base with a public, parameterless `rules()` converts terminally; an unresolvable, vendor, or non-converting base fails closed so the call keeps resolving against the base's `rules()`. Chains that previously stranded on `parent::rules()` after the `rules()` → `schema()` rename now convert end-to-end. Multi-level chains, aliased `FluentRule` imports (`use FluentRule as Rule`), and bases that inherit `schema()` are all handled; `#[FluentRules]` on the child's `rules()` forces the rewrite once you have audited the chain.

### Fixed

- **The array-union operator `parent::rules() + [...]` is now recognized by the cross-class parent-safety guard.** A subclass that unions its parent's rules with `+` treats the parent's return as a plain array — the same "mixed `FluentRule`/array once the parent is fluentized" hazard as `array_merge` — but `+` was missing from the manipulation set. Such a base is now left unconverted (and skip-logged) instead of being fluentized into a shape the child would union incorrectly. Numeric addition is never affected: an operand must trace to a `parent::*()` call for the union to register.

### Internal

- Parent-`rules()` AST resolution was extracted into a shared `ParsesParentRulesMethod` concern (also adopted by `InlineResolvableParentRulesRector`), and `schema()` call rewriting into a `RewritesRuleMethodCalls` concern.

### Known limitations

- The `schema()` `parent::rules()` rewrite predicts the parent's conversion but cannot confirm the parent's file is part of the current Rector run. Running `SCHEMA` on a lone child while excluding its convertible, not-yet-`schema()` parent — e.g. `rector process app/Http/Requests/ChildRequest.php` — rewrites the child while leaving the parent on `rules()`, producing a loud `Call to undefined method parent::schema()` (surfaced immediately by PHPStan and on the first request, never silent). Process the inheritance chain together — the directory / whole-codebase run the separate-`SCHEMA`-pass workflow already prescribes.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.9.0...1.10.0

## 1.9.0 - 2026-07-13

<!-- verified-sha: 74b6bb5d9b3fa1d2215ff55f76d17bc65520ff87 -->
Adds Rector support for the instance-based `schema(FluentSchema $rules)` builder
that `sandermuller/laravel-fluent-validation` shipped in 1.31, and makes the
existing SIMPLIFY/POLISH rules work on the resulting `$rules->…` chains.

**Requires `sandermuller/laravel-fluent-validation` ^1.32.0.** The
`schema()`/`rules()` merge that shipped there is what lets `#[FluentRules]`-marked
abstract bases convert safely — a subclass's `rules()` override merges with (not
shadows) the renamed base `schema()`.

### Added

- **`ConvertToFluentSchemaRector` and the opt-in `SCHEMA` set.** Rewrites a
  `FluentRule::`-based `rules()` method into a `schema(FluentSchema $rules)`
  builder, swapping every `FluentRule::` static call for a `$rules->` receiver
  and dropping the repeated prefix. Adopting the builder is stylistic, so
  `SCHEMA` ships on its own and is never bundled into `ALL` — run it as a pass
  after `CONVERT` + `TRAITS` have produced FluentRule chains on a
  `HasFluentRules` class.
- **FluentSchema-aware SIMPLIFY/POLISH rules.** `SimplifyRuleWrappersRector`,
  `SimplifyFluentRuleRector`, `InlineMessageParamRector`,
  `PromoteFieldFactoryRector`, `GroupWildcardRulesToEachRector`, and
  `UpdateRulesReturnTypeDocblockRector` now detect and optimize instance-based
  `$rules->…` chains, not only `FluentRule::…` static ones — so a `schema()`
  builder receives the same rewrites a static FluentRule chain does.
- **Abstract-class conversion via `#[FluentRules]`.** Marking an abstract base's
  `rules()` method with `#[FluentRules]` asserts subclass-safety (no
  `parent::rules()` manipulation, no dropped base key) and opts the base into
  both the `rules()` → `schema()` rename and the trait-add. The full
  `ALL + SCHEMA` pipeline then converts such a base end-to-end in a single run:
  string rules → FluentRule chains → `HasFluentRules` trait → `schema()`.
- **`AddHasFluentRulesTraitRector` schema coverage.** Adds `HasFluentRules` to
  FormRequests that declare a hand-written `schema(FluentSchema $rules)` builder
  (the trait is the only runtime that dispatches it). A schema()-only abstract
  base receives the trait too — it has no `rules()` for a subclass to
  manipulate, but without the trait its builder would never dispatch.

### Internal

- New `ResolvesFluentFactoryRoot` concern centralizes FluentRule / FluentSchema
  chain-root detection shared across the schema-aware rules.
- Composer floor for `sandermuller/laravel-fluent-validation` raised to
  `^1.32.0`; installation docs updated to reflect the `^1.32.0` and Rector
  `^2.5` requirements.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.8.0...1.9.0

## 1.8.0 - 2026-06-29

<!-- verified-sha: c0e00120fffe1ae5ae2e832e56372b98b74db9f6 -->
### Added

- **Rule-generated fluent chains now render one method call per line.** Every
  fluent call a rule creates is stamped with `NEWLINE_ON_FLUENT_CALL`, so a
  converted chain reads as:
  
  ```php
  'email' => FluentRule::email()
      ->required()
      ->max(255),
  ```
  The line breaks are stamped only on the calls a rule creates, so calls
  already present inline in your source stay inline. Consumers no longer need a
  global `withFluentCallNewLine()` flag in `rector.php` to get readable
  multi-line output — the formatting is targeted to the nodes each rule
  produces. If you prefer single-line chains, run a formatter that collapses
  method chains after Rector.
  

### Changed

- **Minimum `rector/rector` raised to `^2.5.2`** (was `^2.4.1`). rector 2.5.2
  changed how unused imports are removed, which the previous floor could not
  satisfy consistently across versions. Make sure your project resolves
  rector 2.5.2 or newer when upgrading.

### Internal

- Migrated the rules that queued `use` imports off the deprecated
  `UseNodesToAddCollector` service onto the FileNode-owned pending-imports
  queue introduced in rector 2.4.7. Behaviour is unchanged.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.7.1...1.8.0

## 1.7.1 - 2026-06-17

<!-- verified-sha: e324b235b56845fc0121da9d9a70a6e79ddbea10 -->
### Changed

- **Leaner Composer dist archive.** The `specs/` directory is now `export-ignore`d from the published archive, so it no longer ships to downstream installs. No runtime impact — `specs/` is development-only.

### Documentation

- **Shipped rule examples are now fully synthetic.** The `CodeSample` heredocs and inline comments across the rule classes were reconstructed as generic, framework-conventional snippets (`App\Http\Requests\…`, `Article`, `Order`). The transformations are unchanged; the examples just read as neutral tutorial snippets instead of carrying incidental domain noise.
- **Fixed the rule table in the shipped `fluent-validation-rector` boost skill.** The Rule Classes table listed only `SimplifyFluentRuleRector`, which made the configuration section's `SimplifyRuleWrappersRector` and `UpdateRulesReturnTypeDocblockRector` references read like typos. They are distinct rules (the `SIMPLIFY` and `POLISH` sets); each now has its own table row so the configuration names resolve.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.7.0...1.7.1

## 1.7.0 - 2026-06-09

<!-- verified-sha: a49a2f6a01c852b57748f8c4ed8a488bd0378e6c -->
### Added

- **`GroupWildcardRulesToEachRector` now folds wildcard groups whose parent is a `field()` carrying a bare array rule.** A parent written as `FluentRule::field()->…->rule(Rule::array())` (or `->rule('array')`) previously blocked the fold — only `array()` exposes `each()`, and the parent resolved to `field()`. Because the array factory seeds the same implicit `array` rule, such a parent is equivalent to `array()`, so it's now re-rooted (dropping the redundant rule hop) before the wildcard children fold into `each()`:
  
  ```php
  // before
  'items' => FluentRule::field()->nullable()->rule(Rule::array()),
  'items.*' => FluentRule::string()->nullable()->max(255),
  // after
  'items' => FluentRule::array()->nullable()->each(
      FluentRule::string()->nullable()->max(255)
  ),
  ```
  The promotion is gated to chains where it is provably behavior-preserving: the `field()` root must have no label argument (`array()`'s first parameter is `$keys`, not `$label`), the only rule hop must be the bare array rule, and every other hop must be a presence/dependency modifier native to both `FieldRule` and `ArrayRule`. Labeled parents, `FieldRule`-only methods (`same()` / `different()` / `confirmed()`), conditionable closures, object-valued `->rule(...)` hops, a `message()` bound to the array rule, keyed `Rule::array([...])`, and macro-based size constraints (`min` / `max` / …) all keep the escape hatch and skip the fold.
  

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.6.0...1.7.0

## 1.6.0 - 2026-06-09

<!-- verified-sha: 549333afeae8ff51a60e7bf4f065ff9687aa9c4a -->
### Added

- **`SimplifyRuleWrappersRector` now lowers string-form and concatenated comma-separated conditional rules.** Previously only the array form (`->rule(['required_with', 'end'])`) was rewritten; the string form and dynamic concatenations stayed on the `->rule(...)` escape hatch. Now:
  
  - **String form** — `->rule('required_with:end')` becomes `->requiredWith('end')`, and `->rule('required_if:type,admin')` becomes `->requiredIf('type', 'admin')`. The rule tail is split on commas; the pure-field family (`required_with` / `required_without` / `prohibits` / `required_array_keys` / …) needs at least one field, the field-plus-values family (`required_if` / `exclude_unless` / …) needs a field plus at least one value.
    
  - **Concatenation** — `->rule('required_with:' . self::END_DATE)` becomes `->requiredWith(self::END_DATE)`, scoped to the pure-field family. The whole post-colon expression is passed as a single field argument, which is provably equivalent because the fluent method rebuilds `'required_with:' . implode(',', $fields)` — re-joining a one-element list reproduces the exact rule string for any tail. Operands are gated to statically-simple, string-oriented shapes (string literals, variables, class constants, `Enum::CASE->value`, and nested concatenations of those); a method call, arithmetic, or ternary operand keeps the escape hatch so it can't `TypeError` against the method's `string` parameter under `declare(strict_types=1)`.
    
  
  Both forms re-serialize to a byte-identical rule string, so escaped or quoted commas in the original round-trip unchanged and validation behavior is preserved. `->rule(Rule::date()->format(...))` is deliberately left untouched: rewriting it would flip the chain's root factory from `string()` to `date()` and change the validated type.
  

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.5.1...1.6.0

## 1.5.1 - 2026-06-08

<!-- verified-sha: df42f00c490c1f07248f5c38939b3a84a9f31234 -->
Performance release. The rule pipeline does substantially less work per file, and the temporary file used to coordinate cross-worker safety decisions no longer grows without bound across runs. Emitted code is unchanged — conversions are byte-identical.

### Fixed

- **The shared unsafe-parents temp file no longer grows without bound.** The converter rectors coordinate "this parent class is unsafe to convert" decisions across parallel workers through an append-only file under the system temp directory (scoped to the working directory). It was appended to on every detection and re-read in full on nearly every class visited, so over repeated Rector runs it accumulated thousands of duplicate entries — and that growing re-read had become the dominant cost of the FormRequest conversion path. Each parent FQCN is now written at most once per process, and the file is re-parsed only when it has actually changed (gated on its size and modification time), collapsing the steady state to a single `stat`. Cross-worker detection is unchanged, including a retry on a transient write failure so a momentary error can't drop the signal.

### Internal

- Lower per-node overhead across the rule pipeline, with no effect on emitted code: the per-file relevance gate no longer rebuilds its lookup key on every node; the validation converters use a direct identifier comparison instead of the name-resolver call when matching `validate()` / `make()` call sites; and suppressed verbose skip-log entries bail before resolving the class name and line.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.5.0...1.5.1

## 1.5.0 - 2026-06-08

<!-- verified-sha: a235374968f0496bc011b877de9a7c56f469298f -->
### Added

- **`ValidationArrayToFluentRuleRector` now converts dynamically-built rule strings.** A rules-array element assembled by concatenation — e.g. `'required_if_accepted:' . $field` — lowers to the native fluent method (`->requiredIfAccepted($field)`) when the rule name is a static leading literal and the rule takes the post-colon tail as a single string argument. Previously any such element bailed the entire array back to its native form.
  
  When a native lowering can't be proven safe, the element is kept on a `->rule(<concat>)` escape hatch instead of bailing the whole array — so the surrounding rules still convert. This applies to two cases: a single non-literal operand, where the concatenation's string coercion can't be statically guaranteed (passing the raw value could `TypeError` against the method's `string` parameter under `declare(strict_types=1)`); and the value-appending `requiredIf` / `requiredUnless` / `excludeIf` / `excludeUnless` / `prohibitedIf` / `prohibitedUnless` / `presentIf` / `presentUnless` / `missingIf` / `missingUnless` family, where collapsing the whole tail into one argument would emit a stray trailing comma.
  

### Fixed

- **`GroupWildcardRulesToEachRector` no longer drops a non-redundant wildcard parent's rules.** When a wildcard group had only fixed children and no wildcard children — e.g. `'address.*' => FluentRule::string()->min(2)` next to `'address.street'` and `'address.city'` — the parent was absorbed and the group folded into `->children([...])`, silently discarding the `address.*` constraint. The group now stays unfolded (with a skip log) so the type-specific parent rule is preserved.

### Internal

- Bumped the `sandermuller/package-boost-php` development dependency to `^1.0`. This is dev-only tooling and does not affect the shipped package.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.4.1...1.5.0

## 1.4.1 - 2026-06-04

<!-- verified-sha: e49a390185949064073baf1e7447c6e40c7342ec -->
`SimplifyRuleWrappersRector` now unwraps `->rule(Rule::requiredIf(...))` escape-hatch calls into the dedicated fluent method. 1.4.0 added this for the array form (`['nullable', Rule::requiredIf(...)]`); this release covers the `Rule::` facade form on a FluentRule chain, which was still being left as a wrapper.

### Fixed

- `FluentRule::email()->rule(Rule::requiredIf($cond))` now simplifies to `FluentRule::email()->requiredIf($cond)`, and likewise for the `requiredUnless` / `excludeIf` / `excludeUnless` / `prohibitedIf` / `prohibitedUnless` siblings. Previously only the array/string token forms were rewritten — the `Rule::` facade form fell through and stayed on the escape hatch.
  
  ```php
  // before
  'email' => FluentRule::email()->bail()->rule(Rule::requiredIf($userEmailEnabled)),
  
  // after
  'email' => FluentRule::email()->bail()->requiredIf($userEmailEnabled),
  ```
- A literal-`null` condition is left untouched. `Rule::requiredIf(null)` is valid Laravel (the condition normalizes to `false`), but the native fluent method is typed `Closure|bool|string`, so rewriting to `->requiredIf(null)` would `TypeError` at runtime. The wrapper is preserved instead.
  
- Named arguments on any `Rule::` facade call (`Rule::in(values: [...])`, `Rule::requiredIf(callback: $cond)`) are left untouched. Parameter names differ between the `Rule::` facade and the FluentRule builder, so a positional rewrite could bind to the wrong slot.
  

A multi-argument facade conditional (not valid Laravel usage) is also left as-is.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.4.0...1.4.1

## 1.4.0 - 2026-06-02

<!-- verified-sha: ab37495ee3b926b0a0256cd3e7e9b5ce22439c10 -->
`ValidationArrayToFluentRuleRector` now folds `Rule::` presence conditionals into their dedicated fluent methods. The minimum PHP and `laravel-fluent-validation` versions also move up.

### Added

- `Rule::requiredIf` / `requiredUnless` / `excludeIf` / `excludeUnless` / `prohibitedIf` / `prohibitedUnless` with a **closure or bool-literal** argument now convert to the matching dedicated fluent method:
  
  ```php
  // before
  'role' => ['nullable', Rule::requiredIf(fn () => $this->isAdmin())],
  
  // after
  'role' => FluentRule::field()->nullable()->requiredIf(fn () => $this->isAdmin()),
  ```
  Matching is case-insensitive — `Rule::requiredif(...)` converts to the canonical `->requiredIf(...)` too.
  

### Fixed

- `Rule::requiredIf(...)` (and the other five presence conditionals) no longer emit the invalid `->rule(Rule::requiredIf(...))` wrapper. An argument whose runtime type can't be proven a closure or bool — a variable, or a string the fluent method would read as a *field name* — is now left as the native array rather than converted unsafely.
- `Rule::when()` / `Rule::unless()` (`ConditionalRules`) and `Rule::forEach()` (`NestedRules`) are left as the native array. They have no faithful fluent equivalent, so the field is preserved untouched instead of being wrapped.

### Requirements

#### Minimum PHP is now 8.3

`require.php` moves from `^8.2` to `^8.3`. This is not a breaking API change: Composer's platform resolver simply won't offer 1.4+ to projects still on PHP 8.2 — they stay on the latest compatible 1.3.x with no install or runtime breakage. Projects on PHP 8.3+ are unaffected.

The package source remains 8.2-compatible; the floor follows the supported and CI-tested runtime (the dev toolchain, notably `laravel/pao`, requires 8.3).

#### Minimum `laravel-fluent-validation` is now ^1.27.2

`require.sandermuller/laravel-fluent-validation` moves from `^1.20` to `^1.27.2`. 1.27.2 fixes a self-validation null short-circuit so a `nullable` field carrying a required-family conditional validates identically to the native array form — the new conversion relies on that behaviour. As with the PHP floor, Composer holds projects on an older fluent-validation at the latest compatible 1.3.x; projects already on `^1.27.2` are unaffected.

### Internal / tooling (no consumer impact)

- AI tooling migrated to `sandermuller/package-boost-php`; boost config moved to `.config/boost.php` (conventions + a pinned remote `rector-developer` skill).
- Dev test matrix dropped the Laravel 11 lane (the `laravel/pao` dev dep conflicts `laravel/framework <12`); dev floors raised to Pest 4.6.3 and Collision 8.9.3. The package declares no `illuminate/*` runtime dependency, so consumer Laravel-version support is unchanged.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.3.0...1.4.0

## 1.3.0 - 2026-05-11

### Highlights

`PromoteFieldFactoryRector` now lifts single-rule chains
`FluentRule::field()->...->rule('accepted')` and
`FluentRule::field()->...->rule('declined')` to the dedicated
`FluentRule::accepted()` / `FluentRule::declined()` factories,
splicing the redundant `->rule('<name>')` hop because the dedicated
factory's constructor already seeds the constraint.

Before 1.3.0 these chains stayed stuck on `field()`. The intersection-
based promotion path checks which typed builder exposes every method
named in the chain; `AcceptedRule` and `DeclinedRule` deliberately do
NOT expose `->accepted()` / `->declined()` instance methods, so the
only intersection candidate was `BooleanRule` — which the existing
divergence guard correctly rejects (boolean's implicit type pre-check
rejects `"yes"` / `"on"` / `"true"` for `accepted` and `"no"` /
`"off"` / `"false"` for `declined`, inputs the bare Laravel rule
permits, including HTML checkbox defaults). The result was a safe
typed-factory target sitting one hop away with no path to reach it.

Post-1.3.0 a dedicated trigger handles the case directly:

```php
// Before
FluentRule::field()->required()->rule('accepted')
FluentRule::field('Agree to TOS')->required()->rule('accepted')

// After
FluentRule::accepted()->required()
FluentRule::accepted('Agree to TOS')->required()
```
The label-arg variant rebinds cleanly because both `field()` and
`accepted()` / `declined()` are in `LABEL_FIRST_TARGETS`. A leading
`->message(...)` hop that PRECEDES the spliced `->rule()` survives
verbatim, since its `lastConstraint` binding was already set by the
preceding constraint hop and is unchanged by the splice.

### Bails

Dedicated promotion bails on:

- **Multiple `->rule(...)` payloads** in the chain. `AcceptedRule` /
  `DeclinedRule` expose no typed methods for further rule names, so
  lowering a second constraint would `BadMethodCall` after
  `SimplifyRuleWrappersRector` runs its pass.
- **Trailing `->message(...)`** after the spliced `->rule()`. Source
  order binds the message to `lastConstraint`, which the `->rule()`
  hop set to `'accepted'` / `'declined'`. Splicing the rule away
  retargets the message to whatever preceded — a silent message
  rebind. Caught by an adversarial-review pass before tag-cut; a
  `skip_field_accepted_with_trailing_message` fixture pins the bail.
- **Conditionable proxies** anywhere in the chain (receiver type isn't
  guaranteed across the proxy).
- **Non-rule hops naming a method missing on the dedicated target.**

### Why this matters

The escape hatch — `FluentRule::field()->rule('accepted')` — was
designed for shapes the rector cannot safely promote. Once a safe
promotion path exists, leaving the chain on the generic `field()`
factory carries two costs: the consumer's source reads as if the
chain is still hedging on a typed factory, and the diff a consumer
gets when migrating to fluent validation has a permanent
`->rule('accepted')` blot that looks like the rector didn't finish.
The 1.3.0 path removes both.

The bail-on-trailing-message guard is the load-bearing safety
property. Without it, a chain like
`field()->required()->rule('accepted')->message('You must accept.')`
would lower to `accepted()->required()->message('You must accept.')`,
silently rebinding the message from `'accepted'` to `'required'`.
Cosmetic message text is exactly the kind of regression that escapes
test coverage and only surfaces in production error bags.

### Versioning rationale

MINOR bump. The change is purely additive on a SIMPLIFY-set rector:
new promotion target, new bail paths, no public-API surface renamed
or removed, no fixture in the existing suite flips result. The three
pre-1.3.0 skip fixtures
(`skip_field_accepted_semantic_divergence`,
`skip_field_accepted_with_label_arg`,
`skip_field_declined_semantic_divergence`) are removed because the
shapes they covered now promote cleanly — three new
`promote_field_to_accepted*` / `promote_field_to_declined` fixtures
take their place, plus two new bail fixtures
(`skip_field_accepted_with_extra_rule`,
`skip_field_accepted_with_trailing_message`) pin the post-promotion
guard boundaries.

Consumers running `SIMPLIFY` will see the rector touch additional
files — chains previously left on `field()->rule('accepted')` now
promote. The output is equivalent at the validator level: both
sides produce a `RuleSet` whose compiled Laravel rules include
`'accepted'` (verified by the parity harness via three new
`field_*_promotion.php` fixtures under
`tests/Parity/Fixture/PromoteFieldFactoryRector/`).

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.2.2...1.3.0

## 1.2.2 - 2026-05-06

Per-file relevance gate cuts the cold parallel rector pipeline by **~15%** on real Laravel codebases (3m 54s → 3m 20s on a 4157-file production app, byte-identical skip-log and transformed-file count).

### What's Changed

* All 11 rules now short-circuit at `refactor()` entry on files that contain none of the rule-bearing tokens (`function rules`, `validate(`, `Validator::`, `RuleSet::`, `FluentRule`, etc.). Decision cached per file path. No public API change, no behavior change, no skip-log shape change.

**Full Changelog**: https://github.com/SanderMuller/laravel-fluent-validation-rector/compare/1.2.1...1.2.2

## 1.2.1 - 2026-04-29

### Changed

- TIER_ALL stderr summary appends a tip pointing at `FLUENT_VALIDATION_RECTOR_VERBOSE=actionable` to filter informational entries.
- `ConvertLivewireRuleAttributeRector` overlap-bail emits per-property skip-log entries naming each property and whether its keys overlap explicit `$this->validate(...)` keys.

### Fixed

- README doc-sync: `ConvertLivewireRuleAttributeRector` "Bails on" list mentions the 1.2.0 layer-2 ancestor-trait conflict; Diagnostics section adds a TIER_ALL stderr-line example.

## 1.2.0 - 2026-04-29

### Added

- `ConvertLivewireRuleAttributeRector` detects and warns on a Livewire property `#[Rule]`/`#[Validate]` attribute whose abstract ancestor uses `HasFluentValidation` or `HasFluentValidationForFilament`; emits a verbose-mode skip-log entry naming remediation paths (move rule into parent's `rules()` method, or drop the trait from the parent).

### Changed

- Direct-trait use on the class itself is intentionally NOT flagged — that shape converts cleanly.

## 1.1.0 - 2026-04-29

### Added

- `ValidationStringToFluentRuleRector` and `ValidationArrayToFluentRuleRector` descend into `RuleSet::from([...])` regardless of surrounding-class qualification (covers FormRequest with `rules(): RuleSet`, action methods, service-class methods).
- Skip-log emit on non-literal `RuleSet::from($injected)` argument matching the wording used by `GroupWildcardRulesToEachRector`.

### Changed

- The `RuleSet::from(...)` wrapper and chained methods are preserved verbatim — only the inner Array_ argument is rewritten.

## 1.0.0 - 2026-04-29

### Changed

- Stable release. Public API surface in `PUBLIC_API.md` is committed under SemVer 2.0. Tag-only release; no behavior change vs 0.22.3.
- Compatibility: PHP 8.3/8.4, Laravel 11/12/13, `sandermuller/laravel-fluent-validation` ^1.20, Rector 2.x.

### Frozen surface

- 12 rector class FQNs under `SanderMuller\FluentValidationRector\Rector\`.
- 6 set list constants on `FluentValidationSetList` (`ALL`, `CONVERT`, `GROUP`, `TRAITS`, `POLISH`, `SIMPLIFY`).
- Configuration constant names + their string wire keys on configurable rectors.
- Typed-config DTO builders under `Config\` and shared value objects under `Config\Shared\` (`AllowlistedFactories`, `BaseClassRegistry`, `OverlapBehavior`).
- `FLUENT_VALIDATION_RECTOR_VERBOSE` env var name and accepted values (`off`, `actionable`, `all`).
- Skip-log file paths, line format, header shape; trait FQNs referenced by the trait-add rectors.

## 0.22.3 - 2026-04-29

### Changed

- README: `UpdateRulesReturnTypeDocblockRector` config gains a per-rector clarifier; DTO worked example leads with the shared-instance pattern (`AllowlistedFactories` extracted to local, fed to both `SimplifyRuleWrappersRector` and `UpdateRulesReturnTypeDocblockRector`).
- Cross-rector callout reinforces silent-partial-config framing alongside lockstep-update narrative.
- Boost skill (`resources/boost/skills/fluent-validation-rector/SKILL.md`) reframed for consumer use; new "Cross-rector configuration" section.
- `PUBLIC_API.md` adds a constant-reference clarifier paragraph after `ConvertLivewireRuleAttributeRector` example, recommending the self-documenting form.

## 0.22.2 - 2026-04-28

### Fixed

- `class_exists` pre-filter applied at two more sites: `InlineMessageSurface::TYPED_RULE_CLASSES` reflection iteration and `PromoteFieldFactoryRector::TYPED_BUILDER_TO_FACTORY`.

### Changed

- `tests/RectorInternalContractsTest.php` retires site-specific `testFactoryBaselineClassesAllResolve` for a registry-driven `HARDCODED_CLASS_TABLES` sweep (`testEveryHardcodedClassTableResolves`, `testRectorClassesWithHardcodedTablesBootCleanly`).
- `specs/PROCESS.md` candidate-pen gains a runtime-simulation methodology entry and three epistemic anchors.

## 0.22.1 - 2026-04-28

### Fixed

- `SimplifyRuleWrappersRector::bootResolutionTables()` filters `FACTORY_BASELINE` via `array_filter(..., 'class_exists')` at merge point so reflection iteration degrades gracefully when a BASELINE class isn't shipped by the installed sister-package version.

### Changed

- `InlineMessageParamRector::RULE_OBJECT_KEY_OVERRIDES` and `PASSWORD_L11_L12_SKIP_TEMPLATE` constants tagged `@internal`.
- `PUBLIC_API.md` documents per-rector configuration semantics explicitly and adds CI-gating guidance against gating on skip-log entry counts.
- New `tests/PublicConstAuditTest.php` mechanically enforces the tag-or-document rule for public consts.
- New `testFactoryBaselineClassesAllResolve` and `testSimplifyRuleWrappersRectorBootsCleanly` fixtures pin the `FACTORY_BASELINE` correctness invariant.
- `specs/PROCESS.md` candidate-pen section opens with two epistemic anchors and registers the cross-package constraint pre-flight finding.

## 0.22.0 - 2026-04-28

### Removed

- Root-namespace `Diagnostics` / `RunSummary` shims (added 0.20.0). Use `SanderMuller\FluentValidationRector\Internal\Diagnostics` / `Internal\RunSummary` instead — both `@internal`.

### Deprecated

- `LEGACY_FQN_STANDARD_RULES_ANNOTATION_BODY` recognition path in `NormalizesRulesDocblock`. Behavior preserved through 1.x; removal slated for 2.0.

### Changed

- `PUBLIC_API.md` adds a heuristic-boundaries section explicitly carving out detection rules, classification confidence, trace depth, skip-text reason content, fixture coverage, and diagnostic granularity as NOT SemVer-committed.
- `FLUENT_VALIDATION_RECTOR_VERBOSE` documents three canonical values — `off`, `actionable`, `all` — with `1` / `true` as legacy synonyms preserved indefinitely.
- Cold-consumer fixture inspection uses anchored GitHub links to `tests/Parity/Fixture/` etc. instead of clone instructions.
- `Diagnostics::skipLogHeader()` docblock corrected; new `tests/SkipLogHeaderTest` pins the `Composer\InstalledVersions::getPrettyVersion()` resolution path.

## 0.21.1 - 2026-04-28

### Fixed

- Class-wide skip-log line resolves to the `class Foo` declaration line via `Class_::$name->getStartLine()` instead of the `Class_` node's start line (which was the first attached attribute / docblock / use-import).

## 0.21.0 - 2026-04-28

### Changed

- Unsafe-parent heuristic narrowed via depth-1 alias data-flow trace: array op must operate on a `parent::*()` return value (direct, Variable assignment, or ArrayDimFetch receiver). Filament Page subclasses and Livewire wrapper components no longer false-positive on unrelated `parent::canAccess()` + `array_map($users)` shapes.

### Added

- Skip-log line format gains optional `:<line>` suffix on the file path. Per-key/per-item skips emit the offending node's `getStartLine()`; class-wide skips emit the `class Foo` declaration line; name-only sites omit the suffix. IDE click-to-open works on PhpStorm, VS Code terminal, vim quickfix, iTerm2.

## 0.20.2 - 2026-04-28

### Fixed

- Unsafe-parent skip suppressed on classes with no rules-bearing surface (no `rules()` method, no `#[FluentRules]`-attributed method, no auto-detect-qualified rules-shaped method).
- `STANDARD_RULES_ANNOTATION_BODY` in `NormalizesRulesDocblock` now emits short-name `array<string, ValidationRule|string|array<mixed>>` and queues a `Illuminate\Contracts\Validation\ValidationRule` use import via new `queueValidationRuleUseImport()` hook.

### Changed

- `ConvertLivewireRuleAttributeRector` overlap skip message appends `→ see PUBLIC_API.md#convertlivewireruleattributerector`. PUBLIC_API section includes the canonical `withConfiguredRule(... => [KEY_OVERLAP_BEHAVIOR => OVERLAP_BEHAVIOR_PARTIAL])` shape.
- New "Inspecting test fixtures" section in `PUBLIC_API.md` points at `tests/Parity/Fixture/`.

## 0.20.1 - 2026-04-28

### Fixed

- `ConvertsValidationRuleStrings::collectUnsafeParentClass` now skips Closure / ArrowFunction / nested Function_ / ClassLike boundaries; closes false positive on `parent::rules()->modify(self::FOO, function (ArrayRule $r) { ... })` shapes.

### Changed

- Unsafe-parent fallback message rewritten to a single honest line about the heuristic's scan-tier limitation (replaces 3-sentence misleading "re-run with apply" advice).
- `ConvertLivewireRuleAttributeRector` overlap-skip message rewritten to hedge certainty and name the `KEY_OVERLAP_BEHAVIOR=partial` config knob inline.

## 0.20.0 - 2026-04-28

### Changed

- `Diagnostics` and `RunSummary` moved to `SanderMuller\FluentValidationRector\Internal\` namespace. `class_alias` shims at old locations marked `@deprecated since 0.20.0`; removal slated for 1.0.
- Skip-log message rewrites: parent-factory bails split per `each()` vs `children()` case; concat-key bails classified per failure shape via `describeConcatKeyFailure`; unsafe-parent skip names offender (descendant FQCN, method name, matched op).
- Unsafe-parent detector adds `Illuminate\Support\Arr` static-call helpers (`Arr::except`, `Arr::only`, `Arr::add`, `Arr::forget`, `Arr::set`, `Arr::pull`).

### Added

- `tests/InternalAuditTest::testEveryClassUnderInternalNamespaceIsThereByNamespace` asserts every class under `src/Internal/` declares an `Internal\`-prefixed namespace.
- `/pre-release` skill step 5c PUBLIC_API audit; `.ai/guidelines/public-api-discipline.md`.
- `PUBLIC_API.md` namespace-structure section carves out Public, Public-scoped, and Internal tiers.

## 0.19.1 - 2026-04-27

### Fixed

- `RuleSet::from([...])` return shape now folds: rector descends into the inner Array_ argument while preserving the wrapper. New `=actionable` skip-log reasons for non-literal `RuleSet::from()` argument and branched `rules()` body.
- `UpdateRulesReturnTypeDocblockRector` predicate widened to accept both short-name and FQN `FluentRule` forms; post-fold output narrows to `array<string, FluentRuleContract>` end-to-end with `ALL` + `POLISH` loaded.
- Recursive `Return_` traversal in `GroupWildcardRulesToEachRector` anchored on direct-child `Return_` only, with scope-local traversal that skips `FunctionLike` + `ClassLike`.
- Unified ambiguity guard moved ahead of branch-specific paths so mixed `if () return [...]; return RuleSet::from([...]);` bodies bail uniformly.

## 0.19.0 - 2026-04-27

### Added

- `GroupWildcardRulesToEachRector` recognizes wildcard-prefix concat keys: sibling `'*.' . CONST_NAME => rule()` entries fold into `'*' => FluentRule::array()->children([CONST => ...])`, preserving the suffix `ClassConstFetch` verbatim as the children-array key.
- Single-entry fold and custom rule values (`->rule(new ColorRule())`) preserved verbatim.

### Fixed

- Mixed literal-keyed + const-keyed `'*.'` groups: const branch now correctly bails when a literal-keyed parent already exists (was last-write-wins silently dropping a branch).

### Changed

- CI: composer cache (`actions/cache`) added to `run-tests.yml`. `pest --parallel` attempted then reverted (paratest workers re-bootstrap autoloader and conflict on `nikic/php-parser`).

## 0.18.0 - 2026-04-27

### Added

- New `Options::with(AllowlistedFactories|BaseClassRegistry): self` named constructor on `RuleWrapperSimplifyOptions`, `DocblockNarrowOptions`, `HasFluentRulesTraitOptions`. Reads more naturally than `default()->withFoo(...)` for explicit non-default builds.

### Changed

- README §Typed configuration: cross-rector consolidation via shared `$allowlist` is now the canonical multi-rector form.
- README §Formatter integration documents the rector emit as not formatter-clean by design; recommended pipeline is `vendor/bin/rector process && vendor/bin/pint --dirty`.
- New `tests/UpdateRulesReturnTypeDocblock/Fixture/narrows_after_groupwildcard_fold.php.inc` fixture pins post-fold docblock-narrow on `'*' => FluentRule::array()->each(...)` shapes.

## 0.17.1 - 2026-04-27

### Fixed

- `GroupWildcardRulesToEachRector` now bails on Validator subclasses qualifying solely via `#[FluentRules]` whose parent class postprocesses `rulesWithoutPrefix()` output. New `qualifiesForShapeChange(Class_): bool` predicate in `Concerns\QualifiesForRulesProcessing` returns true only for class-wide-qualifying signals (FormRequest ancestry, fluent-validation trait, Livewire component); excludes attribute-only qualifying classes.

### Changed

- README ships a "What `#[FluentRules]` does NOT do" subsection documenting the three guards the attribute does NOT lift.

## 0.17.0 - 2026-04-27

### Added

- Typed configuration DTO builders under `SanderMuller\FluentValidationRector\Config\`: `LivewireConvertOptions`, `RuleWrapperSimplifyOptions`, `DocblockNarrowOptions`, `HasFluentRulesTraitOptions`. Each terminates in `->toArray()`.
- Shared types under `Config\Shared\`: `OverlapBehavior` (backed enum: `Bail`, `Partial`), `AllowlistedFactories` (class FQNs, wildcard patterns, `[Class, methodName]` tuples), `BaseClassRegistry`.
- Magic-constant array configs continue to work unchanged. `AllowlistedFactories` shared by `RuleWrapperSimplifyOptions` + `DocblockNarrowOptions` keeps simplify and docblock rectors in lockstep.

## 0.16.0 - 2026-04-27

### Added

- `#[FluentRules]` opt-in unlocks two previously-skipped class shapes: abstract classes with `rules()` (attribute on `rules()` is the user's audit assertion that subclasses don't manipulate `parent::rules()` as a plain array) and custom Validator subclasses (e.g. `JsonImportValidator extends FluentValidator`).
- 3-layer denylist guard for `#[FluentRules]` on denylisted method names (`casts()`, `messages()`, `attributes()`, `toArray()`, `jsonSerialize()`, etc.): qualification gate, mistake warning (one skip-log entry per class deduped by FQCN), per-method conversion gate. Single denylist on new `Concerns\NonRulesMethodNames` trait used by all three call sites.
- README ships a "Opting in: #[FluentRules] attribute" section.
- Three new fixtures under `tests/Parity/Fixture/Attributed/`. `CoverageTest` extended.

### Fixed

- Abstract-with-rules guard tightened from `hasRulesMethod()` to `hasLiteralRulesMethod()` so the misleading "Add `#[FluentRules]` to the rules() method" log no longer fires when no literal `rules()` method exists.

## 0.15.0 - 2026-04-26

### Added

- `PUBLIC_API.md` enumerates 12 rector class FQNs, 6 `FluentValidationSetList` constants, 10 rector configuration constant names + string values, `FLUENT_VALIDATION_RECTOR_VERBOSE` env var + accepted values, both skip-log file paths, the skip-log line format and header shape, and trait FQNs.
- README §Versioning policy section.
- `@internal` PHPDoc on `SanderMuller\FluentValidationRector\Diagnostics` and `RunSummary`.
- Validation parity harness under `tests/Parity/` runs Laravel's validator over pre- and post-rector rule shapes; in scope: `SimplifyRuleWrappersRector`, `GroupWildcardRulesToEachRector`, `PromoteFieldFactoryRector`. 14 fixtures shipped. Coverage gate asserts every in-scope rector ships ≥1 parity fixture.
- Cross-Laravel-version CI matrix: 11.x / 12.x / 13.x with matching `orchestra/testbench` (9.x / 10.x / 11.x). 24-cell matrix (2 OS × 2 PHP × 2 stability × 3 Laravel). `tests/CIMatrixSanityTest.php` enforces matrix-leg drift detection.
- `composer.json` `orchestra/testbench` constraint widened to `^9.0||^10.11||^11.0`.
- New tests: `InternalAuditTest`, `PublicApiSurfaceTest`, `ParityHarnessTest`, `DivergenceCategoryTest`, `ParityTest`.
- Governance scaffolding: `CONTRIBUTING.md`, `SECURITY.md`, GitHub issue + PR templates.
- `phpstan.neon.dist` pins `featureToggles.internalTag: true`.

### Changed

- Namespace move to `SanderMuller\FluentValidationRector\Internal\` deferred to 1.0 (Composer `--classmap-authoritative` would fatal on stale optimized classmap).

## 0.14.1 - 2026-04-26

### Fixed

- `AddHasFluentRulesTrait` now requires FormRequest ancestry before inserting `HasFluentRules` (its `createDefaultValidator` override is dead code on Controllers, Actions, Nova resources, tests, etc.). Configured `base_classes` still get the trait.
- `AddHasFluentValidationTrait` now requires Livewire-side validation surface (Filament trait, `rules()` method, `#[FluentRules]`-attributed method, `#[Validate]`/`#[Rule]` property, or `$this->validate(...)` / `validateOnly(...)` call body) before inserting `HasFluentValidation` / `HasFluentValidationForFilament`.
- `[#2]` `SEMANTIC_DIVERGENCE_HINTS` no longer fires on `FluentRule::field()->rule(...)` receivers for `accepted` / `declined`.
- `[#3]` Skip log moved from `<cwd>/.rector-fluent-validation-skips.log` to `<cwd>/.cache/rector-fluent-validation-skips.log`. Auto-creates `.cache/`; falls back to cwd on read-only mounts. Legacy paths cleaned up by `unlinkLogArtifacts()`.
- `[#4]` Skip log gains a per-run header with package version (via `Composer\InstalledVersions`), ISO-8601 UTC timestamp, and verbose tier; always emitted under verbose mode regardless of entry count.
- `UpdateRulesReturnTypeDocblock` emits short `FluentRuleContract` name and queues import via `UseNodesToAddCollector` (was emitting FQN inline).
- Blank `*`-only PHPDoc separator lines preserved across rewrites.

### Added

- 13 regression fixtures across 8 false-positive shapes + 5 positive Livewire surfaces.
- Livewire 4 contract fixture for empty `#[Validate]` markers under `OVERLAP_BEHAVIOR_PARTIAL`.

## 0.14.0 - 2026-04-26

### Added

- Three new discovery surfaces: `Validator::validate(...)` static call (same arg layout as `Validator::make`), global `validator(...)` helper (conservative — bails on userland shadows and `use function` imports), and auto-detect rules-shaped methods on qualifying classes (`rules()`, `editorRules()`, `rulesWithoutPrefix()`, etc. with single `return [...]` / literal-string keys / rule-shaped values).
- Class-qualification gate (FormRequest ancestry, `HasFluentRules` / `HasFluentValidation` / `HasFluentValidationForFilament`, Livewire component, or `#[FluentRules]`-attributed method); class-wide auto-detection gated on the first three.
- Method-name denylist for auto-detect: `casts()`, `getCasts()`, `getDates()`, `attributes()`, `validationAttributes()`, `messages()`, `validationMessages()`, `middleware()`, `getRouteKeyName()`, `broadcastOn()`, `broadcastWith()`, `toArray()`, `toJson()`, `jsonSerialize()` (case-insensitive). `ClassConstFetch` keys and multi-statement bodies skip auto-detect.
- Parent-safety guard widened: scans every method on the child for `parent::*()` + array manipulation; recognises `unset($rules['x'])` as `Stmt\Unset_` and `collect()` as a manipulation primitive; multi-class file resolution returns every parent FQCN; alias-aware `use ... as` matching.
- `AddHasFluentRulesTraitRector` and `AddHasFluentValidationTraitRector` now walk every method (not just `rules()`) for FluentRule usage.

## 0.13.3 - 2026-04-25

### Changed

- `GroupWildcardRulesToEachRector` emits specific skip-log reasons under `=actionable` for 5 decision-point bails that previously returned `null` silently (non-FluentRule entries, parent factory missing each/children, type-specific rules in wildcard parent, double-wildcard suffix, complex concat key).

## 0.13.2 - 2026-04-25

### Changed

- `SimplifyRuleWrappersRector` skip log emits an enriched message when bail target is `accepted` or `declined` on a `FieldRule` receiver, naming the boolean implicit-constraint divergence and the `field()->rule('accepted')` escape hatch.
- New `SEMANTIC_DIVERGENCE_HINTS` const on `SimplifyRuleWrappersRector` keyed by method name; checked after polymorphic-verb hint inside the FieldRule-receiver bail.
- README's `PromoteFieldFactoryRector` paragraph lists the accepted/declined bail.

## 0.13.1 - 2026-04-24

### Fixed

- `PromoteFieldFactoryRector` no longer auto-promotes `FluentRule::field()->rule('accepted')` / `'declined'` to `FluentRule::boolean()->accepted()` — boolean's implicit constraint rejects `'yes'`/`'on'`/`'true'` (HTML checkbox defaults) which `accepted` permits. Extends the existing `SEMANTICALLY_DIVERGENT_PROMOTION` pattern.
- `FluentRule::boolean()->rule('accepted')` (user explicitly chose `boolean()`) still rewrites via `SimplifyRuleWrappersRector` zero-arg token rewrite.
- `SimplifyRuleWrappersRector::TREAT_AS_FLUENT_COMPATIBLE` and `::ALLOW_CHAIN_TAIL_ON_ALLOWLISTED` (plus same two on `UpdateRulesReturnTypeDocblockRector`) re-declared directly on each rector to silence `intelephense` / PHPStan "undefined class constant" diagnostics on inherited trait constants.

## 0.13.0 - 2026-04-24

### Added

- `InlineResolvableParentRulesRector` variable-spread resolver: inlines `...$base` when `$base` is the method's only top-level assignment and its RHS is a literal array or `parent::rules()`. Strips dead `$base = ...;` after inline. Bails on peer top-level assignments, nested-scope assignments, multi-use variables, `unset($base)`.
- `ConvertLivewireRuleAttributeRector` `KEY_OVERLAP_BEHAVIOR` config: `'bail'` (default) preserves classwide skip; `'partial'` converts attrs whose predicted emit keys don't appear in any explicit `validate([...])` array. Extraction-unsafe wrappers force classwide bail under both. Keyed-array attrs check internal keys (not property name); named `rules:` arg takes precedence over positional index.
- `PromoteFieldFactoryRector` Password/Email promotion: `FluentRule::string()->rule(Password::default())` / `Email::default()` promotes to `FluentRule::password()` / `::email()`. Gates: zero-arg source factory, single match, no Conditionable hops, target class has every modifier method used. Guards against label-rebinding hazard and colliding signatures (`min(int, ?string)` vs `min(int)`).
- `SimplifyRuleWrappersRector` zero-arg string-token rewrites: `accepted`, `declined`, `present`, `prohibited`, `nullable`, `sometimes`, `required`, `filled` → native methods.
- Conditionable proxy walk: `->when($cond, fn ($r) => $r->rule('...'))` no longer bails when closure body is bare-return / no-return / identity.
- Consumer-declared allowlist via `TREAT_AS_FLUENT_COMPATIBLE` + `ALLOW_CHAIN_TAIL_ON_ALLOWLISTED` (default off). Glob patterns: exact / `*` (single segment) / `**` (recursive).

## 0.12.1 - 2026-04-24

### Fixed

- `UpdateRulesReturnTypeDocblockRector` now narrows `@return array<string, mixed>` (Laravel's IDE-scaffolded default) and recognizes `array<string, FluentRuleContract>` short-name form as already-narrowed.
- `AddHasFluentRulesTraitRector` Livewire-detect skip-log message downgraded to `verboseOnly: true`.

### Changed

- `SimplifyRuleWrappersRector` polymorphic-verb skip line now lists candidate factory names (`FluentRule::string()` / `numeric()` / `array()` / `file()`) for `min` / `max` / `between` / `exactly` / `gt` / `gte` / `lt` / `lte`.
- Internal: `GroupWildcardRulesToEachRector::groupRulesArray()` extracted `indexRuleItem()`; class cognitive complexity drops from 198 to 174. `ConvertsValidationRuleStrings::collectUnsafeParentClassesFromFile` split into `collectExtendingClassesFromFile` + `extractExtendingClasses`.

## 0.12.0 - 2026-04-24

### Added

- `InlineResolvableParentRulesRector` (in `CONVERT`): inlines `parent::rules()` spread at index 0 of a child `rules()` when parent is a plain `return [...];`. Bails on `array_merge`, `+`, method calls on return, multi-statement bodies. Cached by `path + mtime` per invocation.
- `PromoteFieldFactoryRector` (in `SIMPLIFY`): promotes `FluentRule::field()` to `::string()` / `::numeric()` / `::array()` etc. when every `->rule(...)` parses to a v1-scope rule whose target lives on exactly one typed FluentRule subclass. Bails on Conditionable hops, ambiguous intersections, and unconstrained payloads. `V1_REWRITE_TARGETS` and `RULE_NAME_TO_METHOD` consts on `SimplifyRuleWrappersRector` flipped from `private` to `public`.

### Changed

- `SimplifyRuleWrappersRector` verbose-only "rule payload not statically resolvable" skip now includes the rejected payload's AST class and a truncated pretty-print.

## 0.11.0 - 2026-04-24

### Fixed

- Livewire-class detection no longer misfires on `render()`-method carriers (Exceptions, DataObjects, Action classes, Blade view components, Filament `Page` subclasses, Nova tools). `IdentifiesLivewireClasses::isLivewireClass()` walks the parent chain via `ReflectionClass` looking for `Livewire\Component` or `Livewire\Form`, and treats direct `HasFluentValidation` / `HasFluentValidationForFilament` use as a Livewire signal.

### Changed

- Default skip log only contains actionable entries. Demoted to verbose-only: abstract-class skip (gated on `hasMethod('rules')`), already-has-trait, ancestor-uses-trait, configured-base-class, user-customized `@return` tag, "rule payload not statically resolvable", `<method>() not on <ShortClass>`.
- Livewire components with string-form `rules()` are now flagged with a specific actionable hint pointing at `ValidationStringToFluentRuleRector`.

### Added

- `->rule(['required_array_keys', ...])` lowers to `->requiredArrayKeys(...)` on `ArrayRule`.

## 0.10.1 - 2026-04-23

### Added

- `ValidationArrayToFluentRuleRector` converts rules whose tuples contain dynamic expressions (`Ternary`, `MethodCall`, `FuncCall`, `PropertyFetch` on `$this`, `NullsafePropertyFetch`, `ArrayDimFetch`, `Cast`, `Match_`, `StaticCall`). Applied to fluent-method lowering and `->rule([...])` escape-hatch paths.
- `SimplifyRuleWrappersRector` lowers `->rule(['required_if', ...])` and 18 other conditional/pure-variadic forms to native fluent methods when every tuple arg is statically scalar. Bare BackedEnum cases auto-wrapped with `->value`.

### Changed

- COMMA_SEPARATED conditional rules keep the strict whitelist; dynamic tuples fall through to `->rule([...])` escape hatch instead of `->requiredIf(...)`.
- Non-scalar producers (`New_`, `Clone_`, `Closure`, `Array_`, `Yield_`, `Throw_`, `Include_`, `Eval_`, side-effectful mutators, `Concat` containing any of these) still bail.

## 0.10.0 - 2026-04-23

### Added

- `ValidationArrayToFluentRuleRector` accepts `Enum::CASE->value` (PropertyFetch on ClassConstFetch) as a conditional arg.
- In-tuple variadic spread (`...Enum::list()`, `...$values`) preserved on field+variadic and pure-variadic conditional rules.

## 0.9.0 - 2026-04-22

### Added

- New `InlineMessageParamRector` in opt-in `SIMPLIFY` set. Three rewrite predicates: factory-direct (`->message()` immediately on factory), rule-method matched-key `messageFor`, rule-object `messageFor`. Collapses `->message()` / `->messageFor()` chains into inline `message:` named parameter against the `laravel-fluent-validation` 1.20.0 surface.
- Skip-log taxonomy in 6 categories: variadic-trailing methods, composite methods, mode-modifier methods, deferred-key factories, L11/L12-divergent `Password`, no-implicit-constraint factories.
- Literal-only rewrite guard (only `String_` literal or flat `Concat` chain of literals); named-arg always; reflection-based surface discovery via `InlineMessageSurface::load()`; composer floor guard.

### Changed

- Composer floor `sandermuller/laravel-fluent-validation`: `^1.19` → `^1.20`.

## 0.8.1 - 2026-04-22

### Added

- `ValidationEquivalenceTest` runtime parity harness pins string-form ↔ fluent-form equivalence across `setAttributeNames([...])`, `setCustomMessages([...])`, and lang-file overrides. 27 new data rows (43 total, 123 assertions).
- `rector-developer` skill expanded with "Preventing Duplicate Attributes" and "Reducing Rule Risk" patterns; missing frontmatter block added.

## 0.8.0 - 2026-04-22

### Added

- `ConvertLivewireRuleAttributeRector` `MIGRATE_MESSAGES` config flag (default `false`): migrates `message:` attribute args into a generated `messages(): array` method. String form keys by property name; array form keys with `<prop>.<rule>` pattern. Preflight bails on non-trivial existing `messages()` shapes.
- 9 new tokens recognized as direct factory shortcuts in converters: `'ipv4'`, `'ipv6'`, `'mac_address'`, `'json'`, `'timezone'`, `'hex_color'`, `'active_url'`, `'list'`, `'declined'`. Sibling-token promotion: `'string|ipv4'` → `FluentRule::ipv4()` (not `string()->ipv4()`).
- `SimplifyFluentRuleRector` factory-shortcut collapse for the 9 new factories plus `regex` and `enum` (arg-passthrough). Conservative arg-passthrough gate (no `label()` call). Redundant-call removal extended.
- `SimplifyRuleWrappersRector` `enum` rewrite: `->rule(Rule::enum(X::class))` / `->rule(['enum', X::class])` → `->enum(X::class)` on 5 `HasEmbeddedRules` consumers. Literal-zero comparisons: `'gt:0'` → `->positive()`, `'gte:0'` → `->nonNegative()`, `'lt:0'` → `->negative()`, `'lte:0'` → `->nonPositive()` (NumericRule only).

### Changed

- Composer floor `sandermuller/laravel-fluent-validation`: `^1.18` → `^1.19`.

## 0.7.0 - 2026-04-21

### Added

- `SimplifyRuleWrappersRector` (under `SIMPLIFY`): rewrites escape-hatch `->rule(...)` calls into native fluent methods on the correct typed-rule subclass. Covers `in` / `notIn` / `min` / `max` / `between` / `size` (renamed to `exactly`) / `regex` for accepted receivers (String, Numeric, Email, Field, Date, Array, File, Password where applicable).
- `SIMPLIFY` registers `SimplifyRuleWrappersRector` after `SimplifyFluentRuleRector`. `ALL` does not include `SIMPLIFY`.

## 0.6.1 - 2026-04-20

### Fixed

- `UpdateRulesReturnTypeDocblockRector` now narrows `@return` annotations referencing Laravel validation contracts (`ValidationRule`, `DataAwareRule`, `ValidatorAwareRule`, `ImplicitRule`, `Rule`) in both generic-array and `T[]`-shorthand forms.
- `Concat`-keyed array items (`'credentials.' . Class::CONST => ...`) now recognized via recursive walk accepting `String_` / `ClassConstFetch` leaves.
- Skip-log reason for spread items now reads "encountered spread at index N" instead of misleading "key is not String_ / ClassConstFetch".

### Added

- 4 new fixtures + updated `skip_user_annotation`. 50 fixtures total (22 emit + 28 skip).

## 0.6.0 - 2026-04-20

### Added

- New opt-in polish rule `UpdateRulesReturnTypeDocblockRector`: narrows `rules()` `@return` from `array<string, ValidationRule|string|array<mixed>>` to `array<string, FluentRuleContract>` when every value is a `FluentRule::*()` chain. Five qualification gates (method shape, return shape, item shape, existing-annotation respect, class context). Ships behind new `FluentValidationSetList::POLISH` set; not in `ALL`.
- New helpers on `Concerns\DetectsInheritedTraits`: `anyAncestorExtends(Class_, string): bool` (alias-safe), `currentOrAncestorUsesTrait(Class_, string): bool`.
- `STANDARD_RULES_ANNOTATION_BODY` and `RETURN_TAG_PATTERN` flipped from `private` to `protected` on `NormalizesRulesDocblock`. New helper `annotationBodyMatchesStandardUnionExactlyOrProse(string): bool`.

### Changed

- Composer requirement bumped: `sandermuller/laravel-fluent-validation` `^1.8.1` → `^1.17`.

## 0.5.3 - 2026-04-17

### Added

- First release shipping the implementation behind 0.5.0–0.5.2 CHANGELOG entries (which were CHANGELOG-only commits). Surface: `SanderMuller\FluentValidationRector\Diagnostics`, `RunSummary::unlinkLogArtifacts()`, `ConvertLivewireRuleAttributeRector` lowers `new Password($n)`, `new Unique(...)`, `new Exists(...)` in `#[Validate([...])]`.
- Pinning `^0.5.3` is required to actually receive the documented 0.5.x changes.

## 0.5.2 - 2026-04-17

### Added

- `new Password(...)` / `new Unique(...)` / `new Exists(...)` in attribute context lower to `FluentRule::password($n)` / `->unique(...)` / `->exists(...)`. Non-attribute `rules()` arrays still route to the `->rule(new X(...))` escape hatch.

### Fixed

- Skip-log cleanup now sweeps both verbose (cwd) and off-mode (tmp) paths with their sentinels on every parent-init pass; legacy 0.4.x logs disappear automatically.
- `RunSummary::format()` made side-effect-free; cleanup moved to shutdown closure; end-of-run hint includes `--clear-cache`.

## 0.5.1 - 2026-04-17

### Added

- Constructor-form rule objects in Livewire `#[Validate([...])]` attributes lower to fluent factory chains; non-attribute `rules()` arrays unchanged.

## 0.5.0 - 2026-04-17

### Changed

- Skip log default flipped: off by default, opt-in via `FLUENT_VALIDATION_RECTOR_VERBOSE=1`. Default runs still count skips; default end-of-run summary points at the env var. Verbose runs land the log at `.rector-fluent-validation-skips.log` as before.

## 0.4.19 - 2026-04-15

### Fixed

- Keyed-array `#[Validate]` (Livewire v3) now expands per-key into `rules()` (was silently collapsing all values into one chain, dropping `.*` wildcard scoping).
- `#[Validate]` empty marker preserved after conversion to keep `wire:model.live` real-time validation. Aggregate veto on `#[Validate(onUpdate: false)]`.
- `as:` and `attribute:` recognised as `->label()` synonyms; `attribute:` wins on conflict.
- `messages:` (plural) reclassified as "unrecognized arg; likely typo for message:?"; `translate: false` added to dropped list; array-form `message:` gets dedicated "deferred to messages() method generation" log.

### Added

- New config: `ConvertLivewireRuleAttributeRector::PRESERVE_REALTIME_VALIDATION` (bool, default `true`); `AddHasFluentRulesTraitRector::BASE_CLASSES` (list of strings) documented in README.
- 6 shared concerns extracted: `ExpandsKeyedAttributeArrays`, `ExtractsLivewireAttributeLabels`, `ReportsLivewireAttributeArgs`, `ResolvesRealtimeValidationMarker`, `ResolvesInheritedRulesVisibility`, `DetectsLivewireRuleAttributes`.

## 0.4.18 - 2026-04-15

### Fixed

- Body-mutation rectors (`ConvertLivewireRuleAttributeRector`, `ValidationArrayToFluentRuleRector`, `ValidationStringToFluentRuleRector`, `GroupWildcardRulesToEachRector`) normalize stale `@return array<string, StringRule>`-style docblocks to `array<string, ValidationRule|string|array<mixed>>`. Broad/unrelated annotations preserved.
- `ConvertLivewireRuleAttributeRector` hybrid-bail now silent on classes without Livewire rule attributes (fired spuriously on Actions, FormRequests, Controllers, DataObjects with unrelated `validate()` calls).

### Removed

- `vendor/bin/fluent-validation-migrate` regex CLI (corrupted multi-trait `use X, Y, Z { ... }` blocks). `bin` entry dropped from `composer.json`. Hand-fix recipe documented in README Known Limitations.

### Changed

- Three extracted concerns: `DetectsLivewireRuleAttributes`, `IdentifiesLivewireClasses`, `NormalizesRulesDocblock`.

## 0.4.17 - 2026-04-15

### Fixed

- Stale `@return` docblock normalization for body-mutation rectors (same scope as 0.4.18 — 0.4.17 ships the same fixes; both tags are present).
- Hybrid-bail silenced on non-candidate classes.

### Removed

- `vendor/bin/fluent-validation-migrate` removed.

### Changed

- Three extracted concerns added.

## 0.4.16 - 2026-04-15

### Added

- `AddHasFluentValidationTraitRector` on a Livewire component that directly uses a Filament form trait (`InteractsWithForms` / `InteractsWithSchemas`) emits the 4-method `insteadof` block (`validate`, `validateOnly`, `getRules`, `getValidationAttributes`) automatically. `getMessages` intentionally absent (no Filament collision).
- `vendor/bin/fluent-validation-migrate` standalone source-text migrator for `1.7.x → 1.8.1` upgrade. Operates on file bytes only — no class autoload, no Rector, no PhpParser. Idempotent. Default path `app/`; supports `--dry-run` and custom paths.

### Changed

- Ancestor-only Filament now skip-logs (was attempting auto-composition); points at adding `HasFluentValidationForFilament` directly on the concrete subclass.
- Conflict guard widened: class declaring `validate()` / `validateOnly()` / `getRules()` / `getValidationAttributes()` directly skip-logs and refuses trait insertion.
- Swap-on-detect for the wrong variant on Filament classes includes the insteadof adaptation.

### Required

- `sandermuller/laravel-fluent-validation ^1.8.1` (1.8.0 not supported — replaced within hours).

## 0.4.15 - 2026-04-15

### Changed

- `AddHasFluentValidationTraitRector` picks the right trait variant for Filament components: plain Livewire → `HasFluentValidation`; Livewire + Filament (`InteractsWithForms` v3/v4 OR `InteractsWithSchemas` v5, directly or via ancestor) → `HasFluentValidationForFilament`.
- Swap-on-detect: wrong variant gets removed and replaced; orphaned top-level `use` import dropped.
- Conflict guard skips trait insertion when class declares colliding public-surface methods.

### Required

- `sandermuller/laravel-fluent-validation ^1.8`.

### Added

- `DetectsFilamentForms` concern centralises Filament-trait substring match + ancestor walk.
- 4 new fixtures under `tests/AddHasFluentValidationTrait/Fixture/`.

## 0.4.14 - 2026-04-15

### Changed

- `ConvertLivewireRuleAttributeRector::installRulesMethod()` emits `@return array<string, ValidationRule|string|array<mixed>>` and queues `Illuminate\Contracts\Validation\ValidationRule` import via Rector's import-names pass. Replaces the semantically-wrong `array<string, FluentRule>` from 0.4.13.

### Changed

- 10 fixtures under `tests/ConvertLivewireRuleAttribute/Fixture/` updated to match new annotation.

## 0.4.13 - 2026-04-14

### Changed

- `ConvertLivewireRuleAttributeRector` `@return` annotation narrowed from three-way union `array<string, FluentRule|string|array<string, mixed>>` to `array<string, FluentRule>`. Covariance-safe with PHPStan-inferred specific subclass types; pre-empts `DocblockReturnArrayFromDirectArrayInstanceRector`.

## 0.4.12 - 2026-04-14

### Fixed

- `ConvertLivewireRuleAttributeRector` `installRulesMethod()` now inheritance-aware via new `resolveGeneratedRulesVisibility()`: ancestor with `final rules()` → bail with skip log (avoids fatal-on-load); ancestor with `public rules()` → emit `public function rules(): array`; ancestor with `protected`/`private` or none → emit `protected`. Walks parent chain via `ReflectionClass` from AST `$class->extends`.
- Visibility check runs BEFORE `extractAndStripRuleAttribute()` so a bail never strips attributes the rector couldn't replace.

### Added

- 2 new fixtures + 2 helper classes under `tests/ConvertLivewireRuleAttribute/FixtureSupport/`.

## 0.4.11 - 2026-04-14

### Changed

- `GroupWildcardRulesToEachRector` no longer skips Livewire components — `sandermuller/laravel-fluent-validation` 1.7.0 `HasFluentValidation::getRules()` flattens nested `each()`/`children()` back to wildcard keys via `RuleSet::flattenRules()`. Removed `isLivewireClass()` check, `LIVEWIRE_CLASSES` const, and Livewire skip-log message.
- Composer constraint bumped to `sandermuller/laravel-fluent-validation: ^1.7.1`.

### Changed

- `skip_livewire*.php.inc` fixtures converted to `group_livewire_*.php.inc` exercising nested-each form.

## 0.4.10 - 2026-04-14

### Fixed

- Run summary no longer depends on `rector/extension-installer`. Registration moved into each of the 7 rule constructors via `RunSummary::registerShutdownHandler()`. `config/config.php` registration retained as belt-and-suspenders.
- New `isRectorInvocation()` second gate (basename check against `$_SERVER['argv'][0]`) prevents the summary from emitting under pest / phpunit / phpstan / composer / IDE inspection.

### Changed

- Tests reorganized into per-rule folder convention (`tests/<RuleName>/{<RuleName>RectorTest.php, Fixture/, config/}`). Skip fixtures renamed `bail_*` / `*_bails` → `skip_*`.

## 0.4.9 - 2026-04-13

### Added

- Run-summary STDOUT line at end of each Rector invocation when skip log is non-empty: `[fluent-validation] N skip entries written to .rector-fluent-validation-skips.log — see for details`. Implemented via shutdown function from `config/config.php`. Gated on parent process (no `--identifier` in `$_SERVER['argv']`); writes to STDOUT; idempotent.
- Public API: `SanderMuller\FluentValidationRector\RunSummary::registerShutdownHandler()` and `format(): ?string`.

## 0.4.8 - 2026-04-13

### Added

- `tests/ValidationEquivalenceTest.php`: 16 parametrized cases running Laravel's validator over invalid input with both string-form rules and equivalent FluentRule builder; asserts identical error messages. Uses Orchestra Testbench for container + facade bootstrap.
- `tests/RectorInternalContractsTest.php::testNewlinedArrayPrintConstantExists` regression guard against Rector `AttributeKey::NEWLINED_ARRAY_PRINT` constant churn.

### Changed

- `ManagesTraitInsertion::resolveSortedTraitInsertPosition()` inserts new class-body trait at the alphabetically-correct position (parity with the 0.3.0 namespace-import sort behavior).

## 0.4.7 - 2026-04-13

### Changed

- Skip-log noise reduction: `AddHasFluentValidationTraitRector` gates on `isLivewireClass()` first (silent no-op for non-Livewire classes); `AddHasFluentRulesTraitRector` silences "no FluentRule usage in rules() method" bail. Other interesting categories (abstract, already-has-trait, ancestor-trait, validate-conflict, configured base class, isLivewireClass on the FormRequest rector, unsafe parent, attribute-converter skips) untouched.

## 0.4.6 - 2026-04-13

### Added

- `ConvertLivewireRuleAttributeRector` handles array-form attribute rules (`#[Rule(['required', 'string', 'max:255'])]` / `#[Validate(['nullable', 'email'])]`); parity with string-form. `as:` mapping retained. Empty arrays emit specific skip-log entry.
- Rule-object constructors fall through to `->rule(new X(...))` escape hatch (PHP attribute args must be const-expressions).

### Changed

- `ConvertsValidationRules` (1061 lines) split into `ConvertsValidationRuleStrings` and `ConvertsValidationRuleArrays`. `ValidationArrayToFluentRuleRector` drops from 1009 → ~170 lines.

## 0.4.5 - 2026-04-13

### Fixed

- Skip-log `fflush($handle)` before `flock($handle, LOCK_UN)` in `ensureLogSessionFreshness()` closes a data-loss race under `withParallel()` where the session marker sat in PHP's userland stream buffer while another worker re-truncated.
- `@return` docblock emits short alias `FluentRule` pre-Pint (was emitting fully-qualified `\SanderMuller\FluentValidation\FluentRule`).

## 0.4.4 - 2026-04-13

### Fixed

- Skip-log `fflush` before sentinel unlock (data loss under `withParallel()`).
- `@return` docblock emits short `FluentRule` alias pre-Pint.

## 0.4.3 - 2026-04-13

### Fixed

- Skip-log truncation race under `withParallel()`: per-process `static $logFileTruncated` flag replaced with PPID-keyed session sentinel (`.rector-fluent-validation-skips.log.session`) coordinated via `flock(LOCK_EX)`. Non-POSIX falls back to mtime-based staleness heuristic with 300s threshold.
- `validateOnly($field, [rules])` with explicit second-arg rules array now triggers hybrid bail in `ConvertLivewireRuleAttributeRector::hasExplicitValidateCall()`. Plain `validateOnly($field)` keeps converting.
- Generated `rules(): array` method from `ConvertLivewireRuleAttributeRector` pre-emptively gets `@return array<string, FluentRule|string|array<string, mixed>>` to pre-empt rector-preset's loose `array<string, mixed>` inference.
- `.gitignore` updated for `.session` sentinel.

## 0.4.2 - 2026-04-13

### Fixed

- `LogsSkipReasons` now writes each skip line to `.rector-fluent-validation-skips.log` (cwd) via `FILE_APPEND | LOCK_EX` (works across worker processes); STDERR mirroring preserved when `FLUENT_VALIDATION_RECTOR_VERBOSE=1`. Log truncated at first write per Rector run. `.gitignore` entry added.
- `ConvertLivewireRuleAttributeRector` inserts `Nop` statement between previous member and appended `rules(): array` method to prevent Pint's `class_attributes_separation` from always firing.
- Property-type-aware type inference for untyped attribute rule strings (`#[Validate('max:2000')]` on `public string $description` → `FluentRule::string()->max(2000)` instead of `FluentRule::field()->rule('max:2000')`). Maps `string` / `int` / `bool` / `float` / `array`. Nullable types unwrap. Inference only when rule string has no type token.

## 0.4.1 - 2026-04-13

### Fixed

- File-sink skip log under `withParallel()` (same as 0.4.2).
- Blank line before generated `rules(): array` (same as 0.4.2).
- Property-type-aware type inference for untyped rule strings (same as 0.4.2).

## 0.4.0 - 2026-04-13

### Added

- New `ConvertLivewireRuleAttributeRector` migrates `#[Rule]` / `#[Validate]` Livewire validation attributes into a `rules(): array` method using FluentRule chains. Handles short and FQN forms; `as:` named arg becomes `->label()`; multiple properties collect into a single `rules()` method with one item per line; existing simple-return `rules()` is merged into; non-trivial `rules()` bails with skip log; Form components (`extends \Livewire\Form`) work the same.
- Hybrid-class bail: classes with `#[Rule]`/`#[Validate]` AND `$this->validate([...])` skip with a log reason.
- `message:` / `messages:` / `onUpdate:` named attribute args dropped and logged.
- Array-form `#[Rule([...])]` deferred (logs skip).
- `FluentValidationSetList::CONVERT` now includes the new rector.

### Changed

- `convertStringToFluentRule()` moved from `ValidationStringToFluentRuleRector` to `ConvertsValidationRules` trait. `wrapInRuleEscapeHatch()` factored out.

## 0.3.2 - 2026-04-12

### Fixed

- `FluentValidationSetList::ALL` now applies all three rules. Reverted converter node types to `[ClassLike, MethodCall, StaticCall]`; `use FluentRule;` import queued via `UseNodesToAddCollector` / `UseAddingPostRector` instead of sorted insertion. `GroupWildcardRulesToEachRector::getFluentRuleFactory()` and trait rectors' `usesFluentRule()` accept both FQN and short-name forms.
- New `FullPipelineRectorTest` runs `FluentValidationSetList::ALL` end-to-end against a fixture exercising the full chain.

## 0.3.1 - 2026-04-12

### Fixed

- `ConvertsValidationRules::buildFluentRuleFactory()` emits `new Name('FluentRule')` (short) and auto-inserts `use SanderMuller\FluentValidation\FluentRule;` at the alphabetically-sorted position when not already present (mirrors 0.3.0 fix on `GroupWildcardRulesToEachRector`).

### Changed

- `ValidationStringToFluentRuleRector` and `ValidationArrayToFluentRuleRector` register `[Namespace_]` as their node type (was `[ClassLike, MethodCall, StaticCall]`); test configs no longer use `withImportNames()`. Classes without a namespace are now skipped (documented limitation).

## 0.3.0 - 2026-04-12

### Added

- Array-tuple rules lower directly to fluent method calls in `ValidationArrayToFluentRuleRector` via new `buildModifierCallFromTupleExprArgs()`. Covers `NUMERIC_ARG_RULES`, `TWO_NUMERIC_ARG_RULES`, `STRING_ARG_RULES`, plus `regex` / `format` / `startsWith`. Falls back to `->rule([...])` for unknown rule names; mixed tuples + closure preserve closure as `->rule(fn)`.
- Flat wildcard `'items.*'` entries fold into parent `->each(<scalar>)` in `GroupWildcardRulesToEachRector`. Synthesizes bare `FluentRule::array()` parent when none exists. Handles const-concat wildcard keys.
- Both trait rectors walk class's ancestor chain via `ReflectionClass` and skip insertion when any parent already uses the trait.

### Fixed

- `GroupWildcardRulesToEachRector` synthesized parent uses short `FluentRule::array()` and inserts use import at sorted position.
- Trait `use` imports insert alphabetically (manual insertion, falls back to "append after last use" when existing imports aren't sorted). Shared logic in new `Concerns\ManagesNamespaceImports`.
- Switched `FluentRules::class` reference to a string literal so PHPStan doesn't trip on the optional forward-compatible attribute reference.
- Added regression fixture for `Rule::unique(User::class)->withoutTrashed()` → fluent `->unique()` callback.

## 0.2.0 - 2026-04-12

### Added

- Array-tuple rules lower directly to fluent method calls (same scope as 0.3.0).
- Flat wildcard `'items.*'` entries fold into parent `->each(<scalar>)` (same scope as 0.3.0).

### Fixed

- Trait `use` imports insert alphabetically. Shared AST logic in new `Concerns\ManagesTraitInsertion`.
- `FluentRules::class` reference switched to string literal (PHPStan).

## 0.1.1 - 2026-04-12

### Fixed

- `GroupWildcardRulesToEachRector` no longer injects `->nullable()` on synthesized parents (was silently accepting payloads without the parent key, short-circuiting nested `required()` children).
- `children()` and `each()` arrays always print one-key-per-line via `NEWLINED_ARRAY_PRINT`.
- `AddHasFluentRulesTraitRector` and `AddHasFluentValidationTraitRector` now emit a top-of-file `use` import for the trait via `UseNodesToAddCollector` and reference the short name in the class body.
- Trait rectors emit a blank line between the inserted trait and the next class member via a `Nop` statement (Livewire components with docblocked first members previously had the trait glued to the docblock).

## 0.1.0 - 2026-04-12

### Added

- Initial release. Rector rules for migrating Laravel validation to `sandermuller/laravel-fluent-validation`:
  
  - `ValidationStringToFluentRuleRector` — string-based rules (`'required|email|max:255'`).
  - `ValidationArrayToFluentRuleRector` — array-based rules (`['required', 'email']`).
  - `SimplifyFluentRuleRector` — collapses redundant fluent chains.
  - `GroupWildcardRulesToEachRector` — wildcard (`items.*`) rules into `FluentRule::each()`.
  - `AddHasFluentRulesTraitRector` and `AddHasFluentValidationTraitRector` — trait insertion for FormRequests, Livewire components, custom validators.
  
- Set lists in `FluentValidationSetList` for individual or full-pipeline runs.
  
- Covers `Validator::make()`, FormRequest `rules()`, Livewire `$rules`, inline validator calls.
  
