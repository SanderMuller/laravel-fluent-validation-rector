<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreExistingEachRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => FluentRule::array()->each(['code' => FluentRule::string()]),
            'items.*' => FluentRule::array()->required(),
            'meta' => FluentRule::array(),
            'meta.tags' => FluentRule::array()->each(FluentRule::string()),
            'meta.tags.*.label' => FluentRule::string(),
        ];
    }
}

?>
