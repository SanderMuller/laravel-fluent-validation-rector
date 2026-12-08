<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreArticleBlocksRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => FluentRule::array()->required(),
            'content.blocks' => FluentRule::array()->required(),
            'content.blocks.*.type' => FluentRule::string()->required(),
            'content.links' => FluentRule::array()->max(5),
            'content.links.*.url' => FluentRule::string()->url(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreArticleBlocksRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'content' => FluentRule::array()->required()
                ->children([
                    'blocks' => FluentRule::array()->required()
                        ->each([
                            'type' => FluentRule::string()->required(),
                        ]),
                    'links' => FluentRule::array()->max(5)
                        ->each([
                            'url' => FluentRule::string()->url(),
                        ]),
                ]),
        ];
    }
}

?>
