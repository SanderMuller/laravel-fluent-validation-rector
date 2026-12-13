<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Illuminate\Contracts\Validation\Factory;

class InjectedFactory
{
    public function __construct(private readonly Factory $factory) {}

    /** @param array<string, mixed> $input */
    public function run(array $input): bool
    {
        return $this->factory->make($input, ['title' => 'required|string'])->passes();
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use SanderMuller\FluentValidation\RuleSet;
use Illuminate\Contracts\Validation\Factory;

class InjectedFactory
{
    public function __construct(private readonly Factory $factory) {}

    /** @param array<string, mixed> $input */
    public function run(array $input): bool
    {
        return RuleSet::from(['title' => 'required|string'])->check($input)->passes();
    }
}

?>
