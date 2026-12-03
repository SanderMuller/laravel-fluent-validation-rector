<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreTypedWildcardRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => FluentRule::array(),
            'items.*' => FluentRule::string()->required(),
            'items.*.name' => FluentRule::string(),
            'meta' => FluentRule::array(),
            'meta.rows' => FluentRule::array(),
            'meta.rows.*' => FluentRule::string()->required(),
            'meta.rows.*.name' => FluentRule::string(),
        ];
    }
}

?>
