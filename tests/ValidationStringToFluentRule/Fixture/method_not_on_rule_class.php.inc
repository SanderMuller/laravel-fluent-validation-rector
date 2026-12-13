<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class MethodNotOnRuleClass extends FormRequest
{
    public function rules(): array
    {
        return [
            'published' => 'boolean|max:3',
            'archived' => 'declined|max:3',
            'starts_at' => 'required|date|regex:/^\d{4}/',
            'title' => 'string|after:today',
            'score' => 'numeric|alpha',
            'cover' => 'image|lowercase',
            'count' => 'integer|min:1|max:10',
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class MethodNotOnRuleClass extends FormRequest
{
    public function rules(): array
    {
        return [
            'published' => FluentRule::boolean()
                ->rule('max:3'),
            'archived' => FluentRule::declined()
                ->rule('max:3'),
            'starts_at' => FluentRule::date()
                ->required()
                ->rule('regex:/^\d{4}/'),
            'title' => FluentRule::string()
                ->rule('after:today'),
            'score' => FluentRule::numeric()
                ->rule('alpha'),
            'cover' => FluentRule::image()
                ->rule('lowercase'),
            'count' => FluentRule::integer()
                ->min(1)
                ->max(10),
        ];
    }
}

?>
