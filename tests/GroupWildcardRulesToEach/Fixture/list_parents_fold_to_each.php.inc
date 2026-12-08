<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreListsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => FluentRule::list()->max(5),
            'tags.*' => FluentRule::string(),
            'meta' => FluentRule::array(),
            'meta.rows' => FluentRule::list()->max(5),
            'meta.rows.*.name' => FluentRule::string(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreListsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => FluentRule::list()->max(5)
                ->each(FluentRule::string()),
            'meta' => FluentRule::array()
                ->children([
                    'rows' => FluentRule::list()->max(5)
                        ->each([
                            'name' => FluentRule::string(),
                        ]),
                ]),
        ];
    }
}

?>
