<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class NullableVariableFallback
{
    public function handle(StorePostRequest $request, ?bool $default): mixed
    {
        $safe = $request->safe();

        return $safe->filled('is_featured') ? $safe->boolean('is_featured') : $default;
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class NullableVariableFallback
{
    public function handle(StorePostRequest $request, ?bool $default): mixed
    {
        $safe = $request->safe();

        return $safe->nullableBoolean('is_featured', $default);
    }
}

?>
