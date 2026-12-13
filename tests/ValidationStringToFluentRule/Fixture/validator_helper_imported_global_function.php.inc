<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use function validator;

class ValidatorHelperImportedGlobalFunction
{
    public function handle(array $input): void
    {
        validator(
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
use function validator;

class ValidatorHelperImportedGlobalFunction
{
    public function handle(array $input): void
    {
        validator(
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
