<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use Illuminate\Contracts\View\Factory as ViewFactory;

// make() on a factory that is not a validation factory stays as it is.
class SkipMakeOnNonValidationFactory
{
    public function render(ViewFactory $views, array $input): void
    {
        $views->make('welcome', ['email' => 'required|email']);
    }
}

?>
