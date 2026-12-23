<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Source\StorePostRequest;

final class SkipDifferentKeys
{
    public function handle(StorePostRequest $request): mixed
    {
        $safe = $request->safe();

        return $safe->filled('is_featured') ? $safe->boolean('is_pinned') : null;
    }
}

?>
