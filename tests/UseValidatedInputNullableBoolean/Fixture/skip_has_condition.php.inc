<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class SkipHasCondition
{
    public function handle(StorePostRequest $request): mixed
    {
        $safe = $request->safe();

        return $safe->has('is_featured') ? $safe->boolean('is_featured') : null;
    }
}

?>
