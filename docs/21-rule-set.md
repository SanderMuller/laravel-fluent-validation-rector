# Inline validators to RuleSet

`RULE_SET` is **opt-in** and not part of `ALL`. It rewrites an inline `Validator::make()` or `validator()` call to `RuleSet::from()`, the inline form of the fluent package.

```php
->withSets([FluentValidationSetList::RULE_SET])
```

## `ValidatorToRuleSetRector`

```php
// Before
$validated = Validator::make($input, ['title' => FluentRule::string()->required()])->validate();

$validator = validator($input, ['title' => 'required|string'], ['title.required' => 'Add a title.']);

if ($validator->fails()) {
    return $validator->messages()->first();
}

// After
$validated = RuleSet::from(['title' => FluentRule::string()->required()])->validate($input);

$validator = RuleSet::from(['title' => 'required|string'])->check($input, ['title.required' => 'Add a title.']);

if ($validator->fails()) {
    return $validator->errors()->first();
}
```

It works on string rules and on fluent rules.

<details>
<summary>What it rewrites</summary>

- **Calls that make a validator**: `Validator::make()`, `validator(...)`, `validator()->make()` and `make()` on a factory typed with `Illuminate\Contracts\Validation\Factory`. Named arguments are mapped by name.
- **Chained**: `->validate()` and `->validated()` become `RuleSet::from($rules)->validate($data)`. `->fails()`, `->passes()`, `->errors()`, `->messages()` and `->safe()` go through `->check($data)`.
- **`Validator::validate($data, $rules)`** becomes `RuleSet::from($rules)->validate($data)`.
- **Assigned to a variable**: the assignment becomes `->check($data)`, `messages()` becomes `errors()` and `validate()` becomes `validated()`.

</details>

<details>
<summary>What it leaves alone</summary>

`RuleSet` runs its own engine. The rule converts only where that engine and Laravel's validator give the same validated data and the same errors. A parity test runs every accepted fluent factory and method through both, alone and combined with `required`, `nullable`, `sometimes`, `bail` and a closure rule.

- **A key with a `*`.** `RuleSet` returns the keys of an item in the order of the input, and Laravel returns them in the order of the rules.
- **A fluent chain outside the proven list.** A fluent rule that Laravel gets as an object validates itself, and that differs from `RuleSet` in places. So `each()`, `children()`, the `exclude*()` modifiers, `FluentRule::accepted()` and `declined()`, `when()` and `unless()` on the chain, `exists()`, `unique()` and `enum()` stay. So does a factory with arguments other than `email(defaults: false)`, and `->rule()` with an implicit or flow rule such as `'required'` or `'exclude_if:…'`, also in a branch of `Rule::when()` or `Rule::unless()`.
- **Fluent rules with an attributes argument**, with a `message:` argument beside a messages argument, with messages that mix `field.rule` and `field.*` keys or use another wildcard form, with `label()` beside a rule for another field, or on an array that also has a rule for one of its keys (`'meta'` and `'meta.name'`).
- **Rules the rule cannot read**: a rules argument that is not an array literal, a spread, a key that is not a constant string, and a rule value held in an array variable or an untyped variable, and a fluent rule held in a variable or placed in a list.
- **A validator variable with another use**: passed as an argument, captured by a closure, assigned twice, or asked anything other than the methods above, for example `after()` or `stopOnFirstFailure()`.
- **A variable that is not asked at once.** `check()` validates at the assignment. A validator validates on its first question. So the next statement must ask the first question in its own condition or expression.
- **Rules given to `->rule()` as a variable** that holds an array, a string whose value is not known, or a value of unknown type. A rule object from a macro has an unknown type: give the macro a return type, for example with an `@method` tag, and the call converts.
- **A rule object with a `compiledRules()`, `getChildRules()`, `getLabel()` or `getCustomMessages()` method.** `RuleSet` calls these, and Laravel does not.
- **`validator()` with data that can be null.**
- **A variable asked more than one question** when a rule can exclude a field, or when the code changes the error bag (`errors()->add()`).
- **`$request->validate()`.** Laravel filters the rules of a precognitive request there, and `RuleSet` does not.
- **Livewire `$this->validate()`.** It puts the errors on the component.

The rule assumes that rules and data have no side effects. `RuleSet::from($rules)` evaluates the rules before the data, `check()` validates once where a validator validates again on each `passes()` or `fails()`, and a closure condition such as `requiredIf(fn () => …)` runs before the first field is validated. A `ValidationException` that a rule throws becomes a failed result in `check()`. It also assumes that an injected `Factory` is the one behind the `Validator` facade.

String and array rules have none of the fluent limits. So `RULE_SET` converts more when it runs before `CONVERT`: `CONVERT` then converts the rules inside `RuleSet::from()`.

</details>

`safe()` then returns the package's `ValidatedInput`, which extends Laravel's. That is the receiver the [validated input accessors](20-validated-input.md) need.
