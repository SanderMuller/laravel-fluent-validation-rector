<?php

namespace SanderMuller\FluentValidationRector\Tests\FullPipelineSchema\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use SanderMuller\FluentValidation\FluentRule as Rule;
use SanderMuller\FluentValidation\HasFluentRules;

class KeepsImportForRulesConvertedLaterAliased extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['name' => Rule::string()->required()];
    }

    public function check(array $input): array
    {
        return Validator::make($input, ['title' => 'required|string'])->validate();
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\FullPipelineSchema\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

class KeepsImportForRulesConvertedLaterAliased extends FormRequest
{
    use HasFluentRules;

    public function schema(FluentSchema $rules): array
    {
        return ['name' => $rules->string()->required()];
    }

    public function check(array $input): array
    {
        return Validator::make($input, ['title' => FluentRule::string()
            ->required()])->validate();
    }
}

?>
