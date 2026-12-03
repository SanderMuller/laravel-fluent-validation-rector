<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreEmptyKeysRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => FluentRule::array([]),
            'items.*' => FluentRule::string(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreEmptyKeysRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'items' => FluentRule::array([])
                ->each(FluentRule::string()),
        ];
    }
}

?>
