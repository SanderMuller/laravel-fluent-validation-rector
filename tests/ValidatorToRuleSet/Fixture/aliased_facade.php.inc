<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Illuminate\Support\Facades\Validator as Checker;

final class AliasedFacade
{
    /** @param array<string, mixed> $input */
    public function run(array $input): bool
    {
        return Checker::make($input, ['title' => 'required|string'])->passes();
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use SanderMuller\FluentValidation\RuleSet;

final class AliasedFacade
{
    /** @param array<string, mixed> $input */
    public function run(array $input): bool
    {
        return RuleSet::from(['title' => 'required|string'])->check($input)->passes();
    }
}

?>
