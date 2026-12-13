<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class DigitsWithoutInteger extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => 'numeric|digits:4',
            'pin' => 'required|numeric|digits_between:2,4',
            'serial' => 'string|digits:4',
            'count' => 'integer|digits:4',
            'total' => 'integer|digits_between:2,4',
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class DigitsWithoutInteger extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => FluentRule::numeric()
                ->rule('digits:4'),
            'pin' => FluentRule::numeric()
                ->required()
                ->rule('digits_between:2,4'),
            'serial' => FluentRule::string()
                ->rule('digits:4'),
            'count' => FluentRule::integer()
                ->digits(4),
            'total' => FluentRule::integer()
                ->digitsBetween(2, 4),
        ];
    }
}

?>
