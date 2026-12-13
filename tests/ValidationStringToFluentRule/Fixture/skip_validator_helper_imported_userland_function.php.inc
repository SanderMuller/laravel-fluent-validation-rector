<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture\ImportedShadow;

use function SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture\ImportedShadowSource\validator;

// `use function` imports a userland `validator()`. The call resolves to
// that function, not to Laravel's helper, so it stays as it is.
class SkipValidatorHelperImportedUserlandFunction
{
    public function handle(array $input): array
    {
        return validator(
            $input,
            [
                'email' => 'required|email|max:255',
            ],
        );
    }
}

?>
