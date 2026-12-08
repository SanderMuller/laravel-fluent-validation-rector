<?php

namespace SanderMuller\FluentValidationRector\Tests\SimplifyFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentSchema;

class MinMaxToBetweenKeepsEachArrayLayout
{
    public function schema(FluentSchema $rules): array
    {
        return [
            'items' => $rules->array()
                ->required()
                ->min(1)
                ->max(100)
                ->each([
                    'price' => $rules->numeric()
                        ->required()
                        ->min(0.01),
                    'ordered_at' => $rules->date()
                        ->required(),
                ]),
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\SimplifyFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentSchema;

class MinMaxToBetweenKeepsEachArrayLayout
{
    public function schema(FluentSchema $rules): array
    {
        return [
            'items' => $rules->array()
                ->required()
                ->between(1, 100)
                ->each([
                    'price' => $rules->numeric()
                        ->required()
                        ->min(0.01),
                    'ordered_at' => $rules->date()
                        ->required(),
                ]),
        ];
    }
}

?>
