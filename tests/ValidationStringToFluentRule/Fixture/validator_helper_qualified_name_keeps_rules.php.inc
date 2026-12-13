<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

// A qualified name reaches the rule fully qualified
// (`...\Fixture\Support\validator`), not the global helper, so the rules
// stay as strings. The `use function` line in the
// output comes from the test config's withImportNames(), not this rule.
class SkipValidatorHelperQualifiedName
{
    public function handle(array $input): void
    {
        Support\validator(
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

use function SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture\Support\validator;

// A qualified name reaches the rule fully qualified
// (`...\Fixture\Support\validator`), not the global helper, so the rules
// stay as strings. The `use function` line in the
// output comes from the test config's withImportNames(), not this rule.
class SkipValidatorHelperQualifiedName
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
