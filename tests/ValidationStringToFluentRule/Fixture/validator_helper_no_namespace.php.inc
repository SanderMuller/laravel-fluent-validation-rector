<?php

// A file without a namespace: the call reaches the rule as the fully
// qualified global `validator`.
class ValidatorHelperNoNamespace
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

use SanderMuller\FluentValidation\FluentRule;

// A file without a namespace: the call reaches the rule as the fully
// qualified global `validator`.
class ValidatorHelperNoNamespace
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
