<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaRowsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array(),
            'meta.rows.*.name' => FluentRule::string()->required(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaRowsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array()
                ->children([
                    'rows' => FluentRule::array()
                        ->each([
                            'name' => FluentRule::string()->required(),
                        ]),
                ]),
        ];
    }
}

?>
