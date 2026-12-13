<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class ArrayMethodNotOnRuleClass extends FormRequest
{
    public function rules(): array
    {
        return [
            'published' => ['boolean', 'max:3'],
            'archived' => ['declined', ['max', 3]],
            'starts_at' => ['required', 'date', ['regex', '/^\d{4}/']],
            'title' => ['string', 'after:today'],
            'tags' => ['array', ['in', 'a', 'b']],
            'count' => ['integer', 'min:1', ['max', 10]],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class ArrayMethodNotOnRuleClass extends FormRequest
{
    public function rules(): array
    {
        return [
            'published' => FluentRule::boolean()
                ->rule('max:3'),
            'archived' => FluentRule::declined()
                ->rule(['max', 3]),
            'starts_at' => FluentRule::date()
                ->required()
                ->rule(['regex', '/^\d{4}/']),
            'title' => FluentRule::string()
                ->rule('after:today'),
            'tags' => FluentRule::array()
                ->rule(['in', 'a', 'b']),
            'count' => FluentRule::integer()
                ->min(1)
                ->max(10),
        ];
    }
}

?>
