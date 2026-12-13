<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Validation\Rule;

// `validator()` without a leading `\` in a namespaced file. No namespaced
// `validator()` exists, so PHP falls back to the global helper.
class ValidatorHelperUnqualifiedInNamespaceArray
{
    public function handle(array $input): void
    {
        validator(
            $input,
            [
                'email' => ['required', 'email', Rule::unique('users', 'email')],
            ],
        );
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;

// `validator()` without a leading `\` in a namespaced file. No namespaced
// `validator()` exists, so PHP falls back to the global helper.
class ValidatorHelperUnqualifiedInNamespaceArray
{
    public function handle(array $input): void
    {
        validator(
            $input,
            [
                'email' => FluentRule::email(defaults: false)
                    ->required()
                    ->unique('users', 'email'),
            ],
        );
    }
}

?>
