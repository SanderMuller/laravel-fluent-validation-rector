<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\ArrayRule;
use SanderMuller\FluentValidation\Rules\StringRule;

class SkipDivergentRules
{
    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $rules
     * @param list<string> $titleRules
     */
    public function run(array $input, array $rules, array $titleRules, string $key, mixed $rule, bool $strict, ArrayRule $arrayRule, StringRule $stringRule, ValidationRule $validationRule, CompiledRule $compiledRule, LabelledRule $labelledRule): void
    {
        Validator::make($input, ['tags' => FluentRule::array()->each(FluentRule::string())])->validate();
        Validator::make($input, ['meta' => FluentRule::array()->children(['k' => FluentRule::string()])])->validate();
        Validator::make($input, ['meta' => FluentRule::array()->when($strict, fn ($r) => $r->children(['k' => FluentRule::string()]))])->validate();
        Validator::make($input, ['rows' => Rule::forEach(fn (): array => ['integer'])])->validate();
        Validator::make($input, ['rows' => 'array', 'rows.*.id' => 'integer'])->validate();
        Validator::make($input, ['rows' => 'array', 'rows.*.v' => [Rule::when($strict, ['integer'])]])->validate();
        Validator::make($input, ['rows.*.v' => FluentRule::field()->rule(Rule::unless($strict, 'integer'))])->validate();
        Validator::make($input, ['rows' => FluentRule::field()->when($strict, fn ($r) => $r->rule(Rule::forEach(fn (): array => ['integer'])))])->validate();
        Validator::make($input, ['rows.*.v' => FluentRule::field()->when($strict, fn ($r) => $r->rule(Rule::when($strict, 'integer')))])->validate();
        Validator::make($input, ['title' => FluentRule::string()->{$key}()])->validate();
        Validator::make($input, ...['rules' => ['title' => 'required']])->validate();
        Validator::make($input, ['code' => FluentRule::field()->rule(Rule::unless($strict, ['required', 'alpha_dash']))])->validate();
        Validator::make($input, ['code' => FluentRule::field()->rule(Rule::when(fn (): bool => $strict, ['alpha_dash']))])->validate();
        Validator::make($input, ['terms' => FluentRule::accepted()])->validate();
        Validator::make($input, ['tags' => FluentRule::array()->rule(fn () => null)])->validate();
        Validator::make($input, ['terms' => FluentRule::boolean()->accepted()])->validate();
        Validator::make($input, ['note' => FluentRule::string()->excludeIf('kind', 'a')])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule(FluentRule::string())])->validate();
        Validator::make($input, ['meta' => FluentRule::array(), 'meta.k' => 'string'])->validate();
        Validator::make($input, ['title' => FluentRule::string()->required()], [], ['title' => 'heading'])->validate();
        Validator::make($input, ['title' => FluentRule::string()->required()], ['title.required' => 'Add it.', 'title.*' => 'Fix it.'])->validate();
        Validator::make($input, ['title' => FluentRule::string()->required(message: 'Add it.')], ['title.max' => 'Shorter.'])->validate();
        Validator::make($input, ['title' => FluentRule::string()->required()], $titleRules)->validate();
        Validator::make($input, ['meta' => $arrayRule])->validate();
        Validator::make($input, ['meta' => ['required', $arrayRule]])->validate();
        Validator::make($input, ['note' => $stringRule])->validate();
        Validator::make($input, ['note' => $validationRule])->validate();
        Validator::make($input, ['note' => ['required', FluentRule::string()]])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($stringRule)])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule('exclude_if:kind,a')])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule(['exclude_if', 'kind', 'a'])])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule('required')])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule('accepted' . '')])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($strict ? 'required' : 'max:5')])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($this->ruleName())])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($this->ruleTuple())])->validate();
        Validator::make($input, ['note' => FluentRule::string()->max(2, 'Too long.')], ['note.max' => 'Shorten the note.'])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($strict ? 'accepted' : Rule::in(['a']))])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($compiledRule)])->validate();
        Validator::make($input, ['note' => FluentRule::string()->rule($rule)])->validate();
        Validator::make($input, ['note' => ['required', $compiledRule]])->validate();
        Validator::make($input, ['note' => ['required', $labelledRule]])->validate();
        Validator::make($input, ['note' => ['required', RuleCase::Short]])->validate();
        Validator::make($input, ['title' => FluentRule::string()->label('Heading'), 'copy' => 'same:title'])->validate();
        Validator::make($input, ['title' => FluentRule::string()->required()], ['*.required' => 'Fill it.', 'title.*' => 'Fix the title.'])->validate();
        Validator::make($input, ['meta.name' => FluentRule::string()->required()], ['meta.*' => 'Fix the meta.', 'meta.name.*' => 'Fix the name.'])->validate();
        validator($strict ? $input : null, ['title' => 'required'])->validate();
        Validator::make($input, ['email' => FluentRule::email()])->validate();
        Validator::make($input, ['email' => FluentRule::email(defaults: true)])->validate();
        Validator::make($input, ['note' => FluentRule::string('Note')])->validate();
        Validator::make($input, $rules)->validate();
        Validator::make($input, ['title' => $titleRules])->validate();
        Validator::make($input, ['title' => ['required', $rule]])->validate();
        Validator::make($input, ['rows.*.title' => FluentRule::string()->rule($rule)])->validate();
        Validator::make($input, ['title' => FluentRule::string()->rule($arrayRule)])->validate();
        Validator::make($input, [$key => 'required'])->validate();
        Validator::make($input, ['title' => 'required', ...$rules])->validate();
        Validator::make($input, ['required'])->validate();
        Validator::make($input, ['title' => 'required'])->after(fn () => null)->validate();
        Validator::make($input, ['title' => 'required'])->safe(['title']);
        Validator::make($input, ['title' => 'required'])->stopOnFirstFailure()->fails();
        Validator::make(...[$input, ['title' => 'required']])->validate();
        Validator::validate($input, $rules);
    }

    private function ruleName(): string
    {
        return 'max:5';
    }

    /** @return list<string> */
    private function ruleTuple(): array
    {
        return ['max', '5'];
    }
}

final class CompiledRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $attribute) {
            $fail('Not the name of the field.');
        }
    }

    public function compiledRules(): string
    {
        return 'string';
    }
}

final class LabelledRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $attribute) {
            $fail('Not the name of the field.');
        }
    }

    public function getLabel(): string
    {
        return 'Heading';
    }
}

enum RuleCase implements ValidationRule
{
    case Short;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $attribute) {
            $fail('Not the name of the field.');
        }
    }

    public function compiledRules(): string
    {
        return 'max:5';
    }
}

?>
