<?php

namespace SanderMuller\FluentValidationRector\Tests\ConvertToFluentSchema\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

trait BuildsTitleRule
{
    public function titleRule(): mixed
    {
        return FluentRule::string()->required();
    }
}

class KeepsImportUsedOutsideAClass extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['name' => FluentRule::string()->required()];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\ConvertToFluentSchema\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\FluentSchema;
use SanderMuller\FluentValidation\HasFluentRules;

trait BuildsTitleRule
{
    public function titleRule(): mixed
    {
        return FluentRule::string()->required();
    }
}

class KeepsImportUsedOutsideAClass extends FormRequest
{
    use HasFluentRules;

    public function schema(FluentSchema $rules): array
    {
        return ['name' => $rules->string()->required()];
    }
}

?>
