<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\FixtureWithoutAccessor;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class SkipMissingAccessor
{
    public function handle(StorePostRequest $request): mixed
    {
        $safe = $request->safe();

        return $safe->filled('is_featured') ? $safe->boolean('is_featured') : null;
    }
}

?>
