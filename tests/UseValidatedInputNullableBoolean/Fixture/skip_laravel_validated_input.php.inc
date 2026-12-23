<?php

namespace SanderMuller\FluentValidationRector\Tests\UseValidatedInputNullableBoolean\Fixture;

use Illuminate\Support\ValidatedInput;

final class SkipLaravelValidatedInput
{
    public function handle(ValidatedInput $safe): mixed
    {
        return $safe->filled('is_featured') ? $safe->boolean('is_featured') : null;
    }
}

?>
