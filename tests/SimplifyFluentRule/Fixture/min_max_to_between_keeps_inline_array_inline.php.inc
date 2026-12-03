<?php

namespace SanderMuller\FluentValidationRector\Tests\SimplifyFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;

$rules = [
    'status' => FluentRule::string()->required()->min(2)->max(20)->in(['draft', 'published']),
];

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\SimplifyFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;

$rules = [
    'status' => FluentRule::string()
        ->required()
        ->between(2, 20)
        ->in(['draft', 'published']),
];

?>
