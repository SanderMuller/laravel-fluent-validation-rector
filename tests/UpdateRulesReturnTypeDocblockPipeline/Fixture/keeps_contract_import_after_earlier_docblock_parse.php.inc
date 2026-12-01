<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblockPipeline\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

final class KeepsContractImportAfterEarlierDocblockParse extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => FluentRule::string()->required(),
        ];
    }

    public function authorize(): bool
    {
        return $this->isAllowed();
    }

    private function isAllowed(): bool
    {
        return true;
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblockPipeline\Fixture;

use SanderMuller\FluentValidation\Contracts\FluentRuleContract;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;

final class KeepsContractImportAfterEarlierDocblockParse extends FormRequest
{
    /**
     * @return array<string, FluentRuleContract>
     */
    public function rules(): array
    {
        return [
            'title' => FluentRule::string()->required(),
        ];
    }

    public function authorize(): bool
    {
        return $this->isAllowed();
    }

    private function isAllowed(): bool
    {
        return true;
    }
}

?>
