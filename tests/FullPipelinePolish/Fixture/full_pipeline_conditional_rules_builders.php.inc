<?php

namespace SanderMuller\FluentValidationRector\Tests\FullPipelinePolish\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArticleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'slug' => [Rule::requiredIf(fn (): bool => $this->isPublished()), Rule::when($this->isPublished(), ['alpha_dash', 'max:60'])],
            'title' => ['required', 'string', Rule::unless($this->isPublished(), 'max:200', ['max:120'])],
            'tags' => ['nullable', 'array', Rule::when($this->isPublished(), [['max', 5]])],
            'tags.*' => ['string', Rule::when($this->isPublished(), ['min:2'])],
        ];
    }

    private function isPublished(): bool
    {
        return $this->boolean('published');
    }
}

?>
-----
<?php

namespace SanderMuller\FluentValidationRector\Tests\FullPipelinePolish\Fixture;

use SanderMuller\FluentValidation\FluentRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\HasFluentRules;

class StoreArticleRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'slug' => FluentRule::field()
                ->requiredIf(fn(): bool => $this->isPublished())
                ->rule(Rule::when($this->isPublished(), ['alpha_dash', 'max:60'])),
            'title' => FluentRule::string()
                ->required()
                ->rule(Rule::unless($this->isPublished(), 'max:200', ['max:120'])),
            'tags' => FluentRule::array()
                ->nullable()
                ->rule(Rule::when($this->isPublished(), [['max', 5]])),
            'tags.*' => ['string', Rule::when($this->isPublished(), ['min:2'])],
        ];
    }

    private function isPublished(): bool
    {
        return $this->boolean('published');
    }
}

?>
