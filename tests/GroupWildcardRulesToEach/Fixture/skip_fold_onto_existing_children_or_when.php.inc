<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\ArrayRule;

class StoreChildrenAndWhenRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => FluentRule::list()->max(5)->children(['*' => FluentRule::integer()]),
            'items.*' => FluentRule::email(),
            'tags' => FluentRule::array()->max(5)->when(true, fn (ArrayRule $rule) => $rule->each(['code' => FluentRule::string()->required()])),
            'tags.*.label' => FluentRule::string(),
        ];
    }
}

?>
