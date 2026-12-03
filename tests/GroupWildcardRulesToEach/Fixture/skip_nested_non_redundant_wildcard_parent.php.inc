<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaLinksRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array(),
            'meta.links' => FluentRule::array(),
            'meta.links.*' => FluentRule::array()->max(3),
            'meta.links.*.url' => FluentRule::string()->url(),
        ];
    }
}

?>
