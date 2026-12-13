# String and array converters

Three rectors in `CONVERT` rewrite rule arrays. All of them fire in FormRequest `rules()`, `$request->validate()`, `Validator::make()`, and `RuleSet::from([...])` wrappers anywhere in PHP source. The wrapper stays; only the inner array converts.

## `ValidationStringToFluentRuleRector`

Pipe-delimited strings (`'required|string|max:255'`) become fluent chains.

A plain `email` rule converts to `FluentRule::email(defaults: false)`. `FluentRule::email()` applies the app's `Email::defaults()`, and the plain rule does not, so the argument keeps validation the same. The array converter does the same for `Rule::email()` and `new Email()`. `Email::default()` converts to `FluentRule::email()`. Drop the argument when the app defaults are what you want.

Both converters can change the error messages of a field that fails, but not whether it fails:

- `email()`, `url()`, `uuid()` and `ip()` add Laravel's implicit `string` rule. A non-string value then gets a "must be a string" message before the format message. Laravel's own format rules already reject a non-string.
- `email()` runs its format check right after `string`. So `'required|max:255|email'` reports `email` before `max` when both fail, the order of `required|string|email|max:255`.

Email modes map to methods: `email:rfc,dns` becomes `FluentRule::email()->rfcCompliant()->validateMxRecord()`, and `strict`, `spoof`, `filter` and `filter_unicode` map the same way. Explicit modes replace the app defaults, so these chains do not need `defaults: false`. A rule with an unknown email mode, or a different type rule with arguments (for example `array:name,email`), stays unconverted.

## `ValidationArrayToFluentRuleRector`

Array-based rules (`['required', 'string', Rule::unique(...)]`), including `Rule::` objects, `Password::min()` chains, conditional tuples, closures and custom rule objects.

<details>
<summary>Conditional tuples and dynamic arguments</summary>

- **Conditional tuples accept**: explicit enum-value args (`['exclude_unless', 'type', Enum::CASE->value]`), and in-tuple variadic spread on variadic fluent signatures (`['required_unless', $field, ...Enum::list()]`).
- **Conditional tuples bail** on spread targeting non-variadic methods (`excludeWith`, `requiredIfAccepted`), or spread on the rule-name or field position. The array form is preserved.
- **Non-conditional tuples accept dynamic expressions**: `['max', $this->limit ?? 10]`, `['between', config('a'), config('b')]`, `['max', match($x) { ... }]`.
- **Non-conditional tuples bail** on object/callable/array producers (`new Obj()`, `fn() => 5`, `[1, 2]`) and side-effectful mutators (`$x = 5`, `$i++`).
- **Numeric arguments** (`min:0.01`, `['max', '255']`) become int or float literals. A float goes only to `numeric()` / `integer()` `min`, `max`, `between` and `multipleOf`. An argument the typed method can't take, or that would not print back unchanged (`1e3`, `1.50`), keeps the rule in `->rule(...)`.
- **COMMA_SEPARATED conditional rules** keep strict string-like args, to avoid `Closure|bool|string $field` overload ambiguity.
- **Dynamic concat rule strings** (`'required_if_accepted:' . $field`) lower to the native method when the rule name is a static leading literal and the rule takes the tail as one string. Otherwise they stay on a string-coercion-safe `->rule(<concat>)`.
- **`Rule::` presence conditionals** (`requiredIf`, `requiredUnless`, `excludeIf`, `excludeUnless`, `prohibitedIf`, `prohibitedUnless`) convert when the argument is a closure or bool literal; matching is case-insensitive. Any other shape could be read as a *field name*, so the native array stays.
- **`Rule::when()` / `Rule::unless()`** become `->rule(Rule::when(...))` when the condition is not callable and each branch is a literal rule string or array with no implicit, flow, `array` or `list` rule (`required*`, `present*`, `accepted*`, `declined*`, `missing*`, `prohibited*`, `exclude*`, `filled`, `sometimes`, `nullable`, `bail`). Such a rule in a branch behaves differently once the field is a fluent rule, so the native array stays. It also stays for a closure condition, a closure or variable branch, a named argument, a field that also has `bail` or an `exclude*` rule, and a key that is not a literal string or holds `*`. A custom implicit rule registered with `Validator::extendImplicit()` is not detected.
- **`Rule::forEach()`** (`NestedRules`) has no fluent equivalent, so the native array stays.

</details>

## `InlineResolvableParentRulesRector`

Inlines `parent::rules()` when it is a spread at index 0 of a child `rules()`, unblocking the converters, which otherwise bail on spread items. Runs first in `CONVERT`.

<details>
<summary>Supported shapes and bail conditions</summary>

- **Handles** `...parent::rules()` when the parent is a plain `return [...];`, and `...$base` when `$base` is the method's only top-level assignment and its right-hand side is a literal array or `parent::rules()`. That covers the `$base = parent::rules(); return [...$base, 'new' => '...'];` idiom.
- **Bails on** parents that merge, concatenate or call methods over their return, and on methods with peer top-level assignments, assignments in nested scope (`if` / `foreach` / `try`), or multi-use variables.

</details>
