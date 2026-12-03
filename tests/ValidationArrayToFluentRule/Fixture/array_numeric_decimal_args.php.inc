<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class NumericDecimalArgsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'price' => ['required', 'numeric', 'min:0.01'],
            'discount' => ['nullable', 'numeric', 'max:99.5'],
            'weight' => ['required', 'numeric', 'between:0.5,10.25'],
            'step' => ['required', 'numeric', 'multiple_of:0.25'],
            'offset' => ['required', 'numeric', 'min:-1.5'],
            'quantity' => ['required', 'integer', 'max:2.5'],
            'digit_count' => ['required', 'numeric', 'digits:1.5'],
            'attachment' => ['required', 'file', 'max:0.5'],
            'rate' => ['required', 'numeric', 'max:1e3'],
            'limit' => ['required', 'numeric', 'max:12345678901234.5'],
            'ceiling' => ['required', 'numeric', 'max:1234567890123.5'],
            'count' => ['required', 'integer', 'max:99999999999999999999'],
            'big' => ['required', 'integer', 'max:1000000000000000000'],
            'tiny' => ['required', 'numeric', 'min:0.00000000000000000000001'],
            'fee' => ['required', 'numeric', ['min', '0.01']],
            'code' => ['required', 'string', ['max', '255']],
            'label' => ['required', 'string', ['max', 1.5]],
            'note' => ['required', 'string', ['min', -1.5]],
            'span' => ['required', 'string', ['between', 1, 1.5]],
            'band' => ['required', 'numeric', ['between', '0.5', '10']],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class NumericDecimalArgsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'price' => FluentRule::numeric()
                ->required()
                ->min(0.01),
            'discount' => FluentRule::numeric()
                ->nullable()
                ->max(99.5),
            'weight' => FluentRule::numeric()
                ->required()
                ->between(0.5, 10.25),
            'step' => FluentRule::numeric()
                ->required()
                ->multipleOf(0.25),
            'offset' => FluentRule::numeric()
                ->required()
                ->min(-1.5),
            'quantity' => FluentRule::integer()
                ->required()
                ->max(2.5),
            'digit_count' => FluentRule::numeric()
                ->required()
                ->rule('digits:1.5'),
            'attachment' => FluentRule::file()
                ->required()
                ->rule('max:0.5'),
            'rate' => FluentRule::numeric()
                ->required()
                ->rule('max:1e3'),
            'limit' => FluentRule::numeric()
                ->required()
                ->rule('max:12345678901234.5'),
            'ceiling' => FluentRule::numeric()
                ->required()
                ->max(1234567890123.5),
            'count' => FluentRule::integer()
                ->required()
                ->rule('max:99999999999999999999'),
            'big' => FluentRule::integer()
                ->required()
                ->max(1000000000000000000),
            'tiny' => FluentRule::numeric()
                ->required()
                ->rule('min:0.00000000000000000000001'),
            'fee' => FluentRule::numeric()
                ->required()
                ->min(0.01),
            'code' => FluentRule::string()
                ->required()
                ->max(255),
            'label' => FluentRule::string()
                ->required()
                ->rule(['max', 1.5]),
            'note' => FluentRule::string()
                ->required()
                ->rule(['min', -1.5]),
            'span' => FluentRule::string()
                ->required()
                ->rule(['between', 1, 1.5]),
            'band' => FluentRule::numeric()
                ->required()
                ->between(0.5, 10),
        ];
    }
}

?>
