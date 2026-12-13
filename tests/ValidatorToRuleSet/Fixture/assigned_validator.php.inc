<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

class AssignedValidator
{
    public const string SLUG = 'slug';

    public function store(string $slug, bool $isDraft): ?string
    {
        $validator = validator(
            data: [self::SLUG => $slug],
            rules: [
                self::SLUG => [
                    Rule::requiredIf(fn (): bool => ! $isDraft),
                    Rule::unless($isDraft, ['alpha_dash', 'max:60']),
                ],
            ],
            messages: [
                'slug.required' => 'Add a slug.',
            ]
        );

        if ($validator->fails()) {
            return $validator->messages()->first();
        }

        return $validator->validated()[self::SLUG];
    }

    /** @param array<string, mixed> $input */
    public function update(array $input): bool
    {
        if ($input !== []) {
            $check = Validator::make($input, ['title' => FluentRule::string()->required()->max(120)], ['title.*' => 'Fix the title.']);

            return $check->passes() && $check->errors()->isEmpty() && $check->validate() !== [];
        }

        return false;
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use SanderMuller\FluentValidation\RuleSet;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

class AssignedValidator
{
    public const string SLUG = 'slug';

    public function store(string $slug, bool $isDraft): ?string
    {
        $validator = RuleSet::from([
            self::SLUG => [
                Rule::requiredIf(fn (): bool => ! $isDraft),
                Rule::unless($isDraft, ['alpha_dash', 'max:60']),
            ],
        ])->check([self::SLUG => $slug], [
            'slug.required' => 'Add a slug.',
        ]);

        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        return $validator->validated()[self::SLUG];
    }

    /** @param array<string, mixed> $input */
    public function update(array $input): bool
    {
        if ($input !== []) {
            $check = RuleSet::from(['title' => FluentRule::string()->required()->max(120)])->check($input, ['title.*' => 'Fix the title.']);

            return $check->passes() && $check->errors()->isEmpty() && $check->validated() !== [];
        }

        return false;
    }
}

?>
