<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaTagsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array(),
            'meta.tags' => FluentRule::array()->nullable()->max(5),
            'meta.tags.*' => FluentRule::string()->max(30),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreMetaTagsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'meta' => FluentRule::array()
                ->children([
                    'tags' => FluentRule::array()->nullable()->max(5)
                        ->each(FluentRule::string()->max(30)),
                ]),
        ];
    }
}

?>
