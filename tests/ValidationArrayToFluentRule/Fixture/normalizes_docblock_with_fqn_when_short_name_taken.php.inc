<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use App\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShortNameTakenDocblockFormRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
        ];
    }

    public function customRule(): ValidationRule
    {
        return new ValidationRule();
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use App\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShortNameTakenDocblockFormRequest extends FormRequest
{
    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|string|array<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => FluentRule::string()
                ->required(),
        ];
    }

    public function customRule(): ValidationRule
    {
        return new ValidationRule();
    }
}

?>
