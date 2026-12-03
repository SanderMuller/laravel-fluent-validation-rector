<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreBoundedListsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => FluentRule::array()->max(10),
            'tags.*' => FluentRule::string(),
            'scores' => FluentRule::array()->between(1, 5),
            'scores.*' => FluentRule::integer(),
            'pair' => FluentRule::array()->exactly(2),
            'pair.*' => FluentRule::string(),
            'codes' => FluentRule::array()->rule('size:3'),
            'codes.*' => FluentRule::string(),
            'notes' => FluentRule::array()->rule(['max', 4]),
            'notes.*' => FluentRule::string(),
            'meta' => FluentRule::array(['title', 'body']),
            'meta.*' => FluentRule::string(),
            'links' => FluentRule::array()->rule(message: 'Too many links.', rule: 'max:3'),
            'links.*' => FluentRule::string(),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\GroupWildcardRulesToEach\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

class StoreBoundedListsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tags' => FluentRule::array()->max(10)
                ->each(FluentRule::string()),
            'scores' => FluentRule::array()->between(1, 5)
                ->each(FluentRule::integer()),
            'pair' => FluentRule::array()->exactly(2)
                ->each(FluentRule::string()),
            'codes' => FluentRule::array()->rule('size:3')
                ->each(FluentRule::string()),
            'notes' => FluentRule::array()->rule(['max', 4])
                ->each(FluentRule::string()),
            'meta' => FluentRule::array(['title', 'body'])
                ->each(FluentRule::string()),
            'links' => FluentRule::array()->rule(message: 'Too many links.', rule: 'max:3')
                ->each(FluentRule::string()),
        ];
    }
}

?>
