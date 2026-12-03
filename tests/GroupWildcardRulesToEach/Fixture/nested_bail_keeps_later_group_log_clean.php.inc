<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaLabelRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array(),
            'meta.rows' => FluentRule::array(),
            'meta.rows.*.name' => FluentRule::string(),
            'meta.label' => FluentRule::string(),
            'meta.label.*.code' => FluentRule::string(),
            'tags' => FluentRule::array()->max(3),
            'tags.*' => FluentRule::string(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaLabelRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array(),
            'meta.rows' => FluentRule::array(),
            'meta.rows.*.name' => FluentRule::string(),
            'meta.label' => FluentRule::string(),
            'meta.label.*.code' => FluentRule::string(),
            'tags' => FluentRule::array()->max(3)
                ->each(FluentRule::string()),
        ];
    }
}

?>
