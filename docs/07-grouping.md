# Wildcard grouping

## `GroupWildcardRulesToEachRector`

Folds flat wildcard and dotted keys into nested `each()` / `children()` calls, in FormRequests and Livewire components alike. When the folded children are [`FluentSchema`](11-schema.md) chains, the synthesized parent is emitted in instance form (`$rules->array()->children([...])`) to match the receiver.

```php
// Before
'tags'   => FluentRule::array()->nullable(),
'tags.*' => FluentRule::string()->max(50),

// After
'tags' => FluentRule::array()->nullable()->each(
    FluentRule::string()->max(50),
),
```

On Livewire this is safe: the `HasFluentValidation` trait's `getRules()` flattens the nested form back to wildcard keys at runtime.

**The fold keeps the array's limits as they are.** When the parent has no upper bound, the flat rules had none either, but the [`noUnboundedArrayEach`](https://github.com/SanderMuller/laravel-fluent-validation-phpstan#nounboundedarrayeachrule) rule of laravel-fluent-validation-phpstan only reports the `each()` form, so it starts failing after the fold. The rector does not choose a limit. Each such fold writes an entry to the [skip log](15-diagnostics.md) under `=actionable` that names the key. Add `->max(N)`, `->between(min, N)` or `->exactly(N)` to the parent.

<details>
<summary>Bail conditions</summary>

Each emits its own [skip-log](15-diagnostics.md) entry under `=actionable`:

- A wildcard group with non-FluentRule entries, such as `'items' => ['required', ...]` beside `'items.*' => FluentRule::...`.
- A parent or nested child factory without `each()` / `children()`. Only `FluentRule::array()` and `FluentRule::list()` have `each()`; `FluentRule::field()` also has `children()`. A nested child such as `'meta.label' => FluentRule::string()` beside `'meta.label.*.code'` skips the whole group.
- A wildcard parent (`items.*`, or a nested one such as `meta.links.*`) carrying type-specific rules that folding would silently drop. Only a bare `array()` or a `field()` with presence modifiers (`required()`, `nullable()` and the like) is absorbed; a typed factory such as `string()` counts as a type-specific rule.
- A parent or nested child that already sets nested rules, through `each()`, `addEachRule()`, `mergeEachRules()`, `children()`, `addChildRule()` or `mergeChildRules()`, or that has a `when()` / `unless()` callback that could. A later `each()` or `children()` replaces those rules, and the two overlap on `*` keys.
- A double wildcard (`**`), or a non-first `*` in a key suffix.
- A concat-keyed wildcard (`$prefix . '.*.foo'`) whose prefix is not a static class constant.
- Branched-return bodies (several top-level returns) bail uniformly, rather than rewrite across branches.
- A rules array with a spread item (`...$this->sharedRules()`), and a method whose result another method of the same class uses (through a spread, `array_merge()` or `+`). A folded parent key could replace a rule of the same key when the arrays combine.
- A non-private method of a non-final class that a subclass calls (`parent::rules()`, `$this->sharedRules()`), in any file of the project outside `vendor/`. A subclass that adds or `put()`s its own key could replace the folded rule. The check is conservative: it also skips the fold when no key collides.

</details>

<details>
<summary>Edge cases it handles</summary>

- A dot-notation key with no explicit parent gets a synthesized bare `FluentRule::array()` parent, so nested `required` children still fire.
- A nested child gets the same treatment: `'meta.tags.*' => FluentRule::string()` as the only nested key becomes `'tags' => …->each(FluentRule::string())`, and a missing nested child with wildcard keys under it (`'meta.rows.*.name'`) gets a synthesized `FluentRule::array()`.
- A `FluentRule::field()->…->rule(Rule::array())` parent is promoted to `array()` before folding, because the array factory seeds the same implicit rule, but only `array()` exposes `each()`. Gated to provably equivalent chains: no label arg on the `field()` root, the only rule hop is the bare array rule, and every other hop exists on both `FieldRule` and `ArrayRule`. Labeled parents, `FieldRule`-only methods, conditionable closures, object-valued `->rule(...)` hops, a `message()` bound to the array rule, keyed `Rule::array([...])` and macro-based size constraints keep the escape hatch.
- Wildcard-prefix concat keys (`'*.' . CONST_NAME => …`) fold when every sibling resolves its suffix from a self/static class constant. A mixed group keeps its literal-keyed entries and bails-with-log on the const branch. Partial conversion, no rule loss.
- `rules()` returning `RuleSet::from([...])` folds by descending into the array argument; the wrapper stays intact.

</details>
