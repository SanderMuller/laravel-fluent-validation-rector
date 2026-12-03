<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class StringNumericDecimalArgsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'price' => 'required|numeric|min:0.01|max:999.99',
            'ratio' => 'required|numeric|between:.5,1.5',
            'title' => 'required|string|max:1.5',
            'code' => 'required|numeric|digits_between:01,3',
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationStringToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class StringNumericDecimalArgsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'price' => FluentRule::numeric()
                ->required()
                ->min(0.01)
                ->max(999.99),
            'ratio' => FluentRule::numeric()
                ->required()
                ->rule('between:.5,1.5'),
            'title' => FluentRule::string()
                ->required()
                ->rule('max:1.5'),
            'code' => FluentRule::numeric()
                ->required()
                ->rule('digits_between:01,3'),
        ];
    }
}

?>
