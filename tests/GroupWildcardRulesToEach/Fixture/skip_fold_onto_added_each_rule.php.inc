<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreAddedEachRuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => FluentRule::array()->max(5)->addEachRule('code', FluentRule::string()),
            'items.*.name' => FluentRule::string(),
        ];
    }
}

?>
