<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;

class ReturnTagNotProseMentionFormRequest extends FormRequest
{
    /**
     * Older versions declared @return array<string, string> for this method.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string'],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Contracts\Validation\ValidationRule;
use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;

class ReturnTagNotProseMentionFormRequest extends FormRequest
{
    /**
     * Older versions declared @return array<string, string> for this method.
     *
     * @return array<string, ValidationRule|string|array<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => FluentRule::string()
                ->required(),
        ];
    }
}

?>
