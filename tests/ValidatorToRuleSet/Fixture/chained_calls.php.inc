<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use SanderMuller\FluentValidation\FluentRule;

class ChainedCalls
{
    /** @param array<string, mixed> $input */
    public function run(array $input, Factory $factory, In $rule): void
    {
        $validated = Validator::make($input, [
            'title' => FluentRule::string()->required()->max(120),
        ])->validate();

        $same = Validator::make($input, ['title' => 'required|string'])->validated();

        $failed = Validator::make($input, ['title' => ['required', 'string']], ['title.required' => 'Add a title.'])->fails();

        $passed = validator($input, ['title' => 'required'], attributes: ['title' => 'heading'])->PASSES();

        $first = validator()->make($input, ['title' => 'required'])->errors()->first();

        $messages = $factory->make(rules: ['title' => 'required'], data: $input)->messages();

        $safe = Validator::make($input, ['title' => 'required'])->safe();

        $escape = Validator::make($input, ['title' => FluentRule::string()->rule($rule)->rule(['max', 120])])->passes();

        $conditional = Validator::make($input, ['code' => FluentRule::field()->required()->rule(Rule::unless($rule === null, ['alpha_dash', 'max:60']))])->fails();

        $known = Validator::make($input, ['title' => FluentRule::string()->rule($input === [] ? 'max:5' : 'min:2')])->passes();

        $several = Validator::make($input, ['title' => FluentRule::string()->required(), 'body' => 'string'])->fails();

        $ordered = Validator::make($input, ['title' => FluentRule::string()->required(), 'body' => 'string'])->validate();

        $direct = Validator::validate($input, ['title' => 'required'], ['title.required' => 'Add a title.'], ['title' => 'heading']);
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use SanderMuller\FluentValidation\RuleSet;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use SanderMuller\FluentValidation\FluentRule;

class ChainedCalls
{
    /** @param array<string, mixed> $input */
    public function run(array $input, Factory $factory, In $rule): void
    {
        $validated = RuleSet::from([
            'title' => FluentRule::string()->required()->max(120),
        ])->validate($input);

        $same = RuleSet::from(['title' => 'required|string'])->validate($input);

        $failed = RuleSet::from(['title' => ['required', 'string']])->check($input, ['title.required' => 'Add a title.'])->fails();

        $passed = RuleSet::from(['title' => 'required'])->check($input, [], ['title' => 'heading'])->passes();

        $first = RuleSet::from(['title' => 'required'])->check($input)->errors()->first();

        $messages = RuleSet::from(['title' => 'required'])->check($input)->errors();

        $safe = RuleSet::from(['title' => 'required'])->check($input)->safe();

        $escape = RuleSet::from(['title' => FluentRule::string()->rule($rule)->rule(['max', 120])])->check($input)->passes();

        $conditional = RuleSet::from(['code' => FluentRule::field()->required()->rule(Rule::unless($rule === null, ['alpha_dash', 'max:60']))])->check($input)->fails();

        $known = RuleSet::from(['title' => FluentRule::string()->rule($input === [] ? 'max:5' : 'min:2')])->check($input)->passes();

        $several = RuleSet::from(['title' => FluentRule::string()->required(), 'body' => 'string'])->check($input)->fails();

        $ordered = RuleSet::from(['title' => FluentRule::string()->required(), 'body' => 'string'])->validate($input);

        $direct = RuleSet::from(['title' => 'required'])->validate($input, ['title.required' => 'Add a title.'], ['title' => 'heading']);
    }
}

?>
