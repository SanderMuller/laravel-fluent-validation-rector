<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture\Shadow;

// A namespaced `validator()` shadows the global helper. The call resolves
// to this function, not to Laravel's helper, so it stays as it is.
function validator(array $data, array $rules): array
{
    return array_intersect_key($data, $rules);
}

class SkipValidatorHelperUserlandShadowArray
{
    public function handle(array $input): array
    {
        return validator(
            $input,
            [
                'email' => ['required', 'email', 'max:255'],
            ],
        );
    }
}

?>
