<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class ArrayDigitsWithoutInteger extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['numeric', 'digits:4'],
            'pin' => ['numeric', ['digits_between', 2, 4]],
            'serial' => ['string', ['digits', 4]],
            'count' => ['integer', 'digits:4'],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class ArrayDigitsWithoutInteger extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => FluentRule::numeric()
                ->rule('digits:4'),
            'pin' => FluentRule::numeric()
                ->rule(['digits_between', 2, 4]),
            'serial' => FluentRule::string()
                ->rule(['digits', 4]),
            'count' => FluentRule::integer()
                ->digits(4),
        ];
    }
}

?>
