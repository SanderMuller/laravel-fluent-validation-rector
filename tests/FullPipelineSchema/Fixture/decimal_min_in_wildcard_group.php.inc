<?php

namespace SanderMuller\FluentValidationRector\Tests\FullPipelineSchema\Fixture;

use Illuminate\Foundation\Http\FormRequest;

final class StoreOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'total' => ['required', 'numeric', 'min:0.01'],
            'items' => ['required', 'array'],
            'items.*.price' => ['required', 'numeric', 'min:0.01'],
            'items.*.ordered_at' => ['required', 'date'],
        ];
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\FullPipelineSchema\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\FluentSchema;

final class StoreOrderRequest extends FormRequest
{
    use HasFluentRules;

    public function schema(FluentSchema $rules): array
    {
        return [
            'total' => $rules->numeric()
                ->required()
                ->min(0.01),
            'items' => $rules->array()
                ->required()
                ->each([
                    'price' => $rules->numeric()
                        ->required()
                        ->min(0.01),
                    'ordered_at' => $rules->date()
                        ->required(),
                ]),
        ];
    }
}

?>
