<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

// `validator()` without a leading `\` in a namespaced file. No namespaced
// `validator()` exists, so PHP falls back to the global helper.
class ValidatorHelperUnqualifiedInNamespace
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

// `validator()` without a leading `\` in a namespaced file. No namespaced
// `validator()` exists, so PHP falls back to the global helper.
class ValidatorHelperUnqualifiedInNamespace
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
