<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Validation\Rule;

// Rule::when / Rule::unless whose branches hold no implicit or flow rule are
// wrapped in ->rule(); ConditionalRules then validates the same way.
class ConditionalRulesBuilders
{
    public bool $published = false;

    public function check(array $input, bool $isDraft): void
    {
        validator(
            data: $input,
            rules: [
                'slug' => [
                    Rule::requiredIf(fn (): bool => $this->published),
                    Rule::when($this->published, ['alpha_dash', 'max:60']),
                ],
                'status' => ['string', Rule::unless($isDraft, [Rule::IN(['live', 'archived'])], 'max:10')],
                'title' => ['string', Rule::when($isDraft === false, 'min:3|max:120')],
                'tags' => ['array', Rule::WHEN($isDraft, [['max', 5]])],
            ],
            messages: ['slug.required' => 'A slug is required.'],
        );
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Validation\Rule;

// Rule::when / Rule::unless whose branches hold no implicit or flow rule are
// wrapped in ->rule(); ConditionalRules then validates the same way.
class ConditionalRulesBuilders
{
    public bool $published = false;

    public function check(array $input, bool $isDraft): void
    {
        validator(
            data: $input,
            rules: [
                'slug' => FluentRule::field()
                    ->requiredIf(fn(): bool => $this->published)
                    ->rule(Rule::when($this->published, ['alpha_dash', 'max:60'])),
                'status' => FluentRule::string()
                    ->rule(Rule::unless($isDraft, [Rule::IN(['live', 'archived'])], 'max:10')),
                'title' => FluentRule::string()
                    ->rule(Rule::when($isDraft === false, 'min:3|max:120')),
                'tags' => FluentRule::array()
                    ->rule(Rule::WHEN($isDraft, [['max', 5]])),
            ],
            messages: ['slug.required' => 'A slug is required.'],
        );
    }
}

?>
