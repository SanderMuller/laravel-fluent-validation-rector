<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaItemsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array(),
            'meta.items' => FluentRule::array()->max(10),
            'meta.items.*' => FluentRule::array()->required(),
            'meta.items.*.sku' => FluentRule::string()->required(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaItemsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array()
                ->children([
                    'items' => FluentRule::array()->max(10)
                        ->each([
                            'sku' => FluentRule::string()->required(),
                        ]),
                ]),
        ];
    }
}

?>
