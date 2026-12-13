<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Factory as ConcreteFactory;

// `validator()` without arguments returns the Factory contract; a contract-
// or concrete-typed factory converts the same way as Validator::make().
class ValidatorFactoryMake
{
    public function viaHelper(array $input): void
    {
        validator()->make($input, ['email' => 'required|email']);
    }

    public function viaContract(Factory $factory, array $input): void
    {
        $factory->make($input, ['name' => 'required|string|max:50']);
    }

    public function viaConcrete(ConcreteFactory $factory, array $input): void
    {
        $factory->make($input, ['age' => 'nullable|integer']);
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Validation\Factory as ConcreteFactory;

// `validator()` without arguments returns the Factory contract; a contract-
// or concrete-typed factory converts the same way as Validator::make().
class ValidatorFactoryMake
{
    public function viaHelper(array $input): void
    {
        validator()->make($input, ['email' => FluentRule::email(defaults: false)
            ->required()]);
    }

    public function viaContract(Factory $factory, array $input): void
    {
        $factory->make($input, ['name' => FluentRule::string()
            ->required()
            ->max(50)]);
    }

    public function viaConcrete(ConcreteFactory $factory, array $input): void
    {
        $factory->make($input, ['age' => FluentRule::integer()
            ->nullable()]);
    }
}

?>
