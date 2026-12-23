<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class NegatedFilled
{
    public function handle(StorePostRequest $request): mixed
    {
        $safe = $request->safe();

        return ! $safe->filled('is_featured') ? false : $safe->boolean('is_featured');
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class NegatedFilled
{
    public function handle(StorePostRequest $request): mixed
    {
        $safe = $request->safe();

        return $safe->nullableBoolean('is_featured', false);
    }
}

?>
