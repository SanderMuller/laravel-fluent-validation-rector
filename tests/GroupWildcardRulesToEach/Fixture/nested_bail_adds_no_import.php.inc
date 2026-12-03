<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class StoreUnimportedRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => \SanderMuller\FluentValidation\FluentRule::array(),
            'meta.rows.*.name' => \SanderMuller\FluentValidation\FluentRule::string(),
            'meta.label' => \SanderMuller\FluentValidation\FluentRule::string(),
            'meta.label.*.code' => \SanderMuller\FluentValidation\FluentRule::string(),
            'tags' => \SanderMuller\FluentValidation\FluentRule::array()->max(3),
            'tags.*' => \SanderMuller\FluentValidation\FluentRule::string(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class StoreUnimportedRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => \SanderMuller\FluentValidation\FluentRule::array(),
            'meta.rows.*.name' => \SanderMuller\FluentValidation\FluentRule::string(),
            'meta.label' => \SanderMuller\FluentValidation\FluentRule::string(),
            'meta.label.*.code' => \SanderMuller\FluentValidation\FluentRule::string(),
            'tags' => \SanderMuller\FluentValidation\FluentRule::array()->max(3)
                ->each(\SanderMuller\FluentValidation\FluentRule::string()),
        ];
    }
}

?>
