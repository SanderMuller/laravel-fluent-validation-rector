<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblock\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract as RuleContract;
use SanderMuller\FluentValidation\FluentRule;

class FqnContractWhenImportedUnderAlias extends FormRequest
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

    public function titleRule(): RuleContract
    {
        return FluentRule::string();
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblock\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\Contracts\FluentRuleContract as RuleContract;
use SanderMuller\FluentValidation\FluentRule;

class FqnContractWhenImportedUnderAlias extends FormRequest
{
    /**
     * @return array<string, \SanderMuller\FluentValidation\Contracts\FluentRuleContract>
     */
    public function rules(): array
    {
        return [
            'title' => FluentRule::string()->required(),
        ];
    }

    public function titleRule(): RuleContract
    {
        return FluentRule::string();
    }
}

?>
