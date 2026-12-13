<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArrayChainedDatabaseRuleNotOnRuleClass extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => ['array', Rule::exists('tags')->where('active', 1)],
            'slug' => ['string', Rule::unique('posts')->ignore(1)],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ArrayChainedDatabaseRuleNotOnRuleClass extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => FluentRule::array()
                ->rule(Rule::exists('tags')->where('active', 1)),
            'slug' => FluentRule::string()
                ->unique('posts', null, fn($rule) => $rule->ignore(1)),
        ];
    }
}

?>
