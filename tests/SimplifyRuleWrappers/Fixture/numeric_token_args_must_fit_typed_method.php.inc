<?php

namespace SanderMuller\FluentValidationRector\Tests\SimplifyRuleWrappers\Fixture;

use SanderMuller\FluentValidation\FluentRule;

class NumericTokenArgsMustFitTypedMethod
{
    public function rules(): array
    {
        return [
            'price' => FluentRule::numeric()->rule('min:0.01'),
            'rate' => FluentRule::numeric()->rule('max:1e3'),
            'limit' => FluentRule::numeric()->rule('max:12345678901234.5'),
            'total' => FluentRule::numeric()->rule('max:99999999999999999999'),
            'range' => FluentRule::numeric()->rule('between:0.5,abc'),
            'note' => FluentRule::string()->rule(['min', -1.5]),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\SimplifyRuleWrappers\Fixture;

use SanderMuller\FluentValidation\FluentRule;

class NumericTokenArgsMustFitTypedMethod
{
    public function rules(): array
    {
        return [
            'price' => FluentRule::numeric()
                ->min(0.01),
            'rate' => FluentRule::numeric()->rule('max:1e3'),
            'limit' => FluentRule::numeric()->rule('max:12345678901234.5'),
            'total' => FluentRule::numeric()->rule('max:99999999999999999999'),
            'range' => FluentRule::numeric()->rule('between:0.5,abc'),
            'note' => FluentRule::string()->rule(['min', -1.5]),
        ];
    }
}

?>
