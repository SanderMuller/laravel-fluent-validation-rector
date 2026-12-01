<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblockPipeline\Fixture;

use Illuminate\Foundation\Http\FormRequest;

final class NarrowsStringListReturnAfterArrayConversion extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string'],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblockPipeline\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use Illuminate\Foundation\Http\FormRequest;

final class NarrowsStringListReturnAfterArrayConversion extends FormRequest
{
    /**
     * @return array<string, FluentRuleContract>
     */
    public function rules(): array
    {
        return [
            'title' => FluentRule::string()
                ->required(),
        ];
    }
}

?>
