<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

// PHP function names are case-insensitive: `Validator(...)` still falls
// back to the global `validator()` helper.
class ValidatorHelperMixedCaseInNamespace
{
    public function handle(array $input): void
    {
        Validator(
            $input,
            [
                'email' => 'required|email|max:255',
            ],
        );
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;

// PHP function names are case-insensitive: `Validator(...)` still falls
// back to the global `validator()` helper.
class ValidatorHelperMixedCaseInNamespace
{
    public function handle(array $input): void
    {
        Validator(
            $input,
            [
                'email' => FluentRule::email(defaults: false)
                    ->required()
                    ->max(255),
            ],
        );
    }
}

?>
