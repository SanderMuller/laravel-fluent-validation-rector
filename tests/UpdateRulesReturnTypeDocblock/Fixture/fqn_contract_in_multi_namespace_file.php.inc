<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblock\Fixture\First {
    final class Placeholder
    {
    }
}

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblock\Fixture {
    use Illuminate\Foundation\Http\FormRequest;
    use SanderMuller\FluentValidation\FluentRule;

    class FqnContractInMultiNamespaceFile extends FormRequest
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
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblock\Fixture\First {
    final class Placeholder
    {
    }
}

namespace SanderMuller\FluentValidationRector\Tests\UpdateRulesReturnTypeDocblock\Fixture {
    use Illuminate\Foundation\Http\FormRequest;
    use SanderMuller\FluentValidation\FluentRule;

    class FqnContractInMultiNamespaceFile extends FormRequest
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
    }
}

?>
