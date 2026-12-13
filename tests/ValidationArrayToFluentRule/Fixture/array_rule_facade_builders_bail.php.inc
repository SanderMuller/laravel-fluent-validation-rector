<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidationArrayToFluentRule\Fixture;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuleFacadeBuildersBailFormRequest extends FormRequest
{
    private const string NOTES_KEY = 'notes';

    public function rules(): array
    {
        // None of these convert: forEach builds NestedRules (no fluent
        // equivalent); a when/unless with a callable condition, a branch with
        // an implicit, flow, array or list rule, a non-literal branch or
        // tuple, a named argument, a wildcard or non-literal key, or a field
        // with bail or exclude* is not provably equivalent; and a presence
        // conditional only converts for the unambiguous closure/bool-literal
        // argument form. Each bails its whole field → native array left
        // untouched.
        return [
            'when_closure_condition' => ['string', Rule::when(fn ($input) => $input->kind === 'a', 'min:3')],
            'when_underscore_required' => ['string', Rule::when(true, '_required')],
            'when_keyed_tuple' => ['string', Rule::when(true, [['min', 0 => 'required']])],
            'when_array_branch' => ['nullable', Rule::when(true, ['array'])],
            'when_bail_field' => ['bail', 'string', Rule::when(true, 'min:3')],
            'when_exclude_field' => ['string', 'exclude_if:kind,a', Rule::when(true, 'min:3')],
            'when_exclude_object_field' => ['string', Rule::when(true, 'min:3'), Rule::excludeIf(true)],
            'when_bail_tuple_field' => [['bail'], 'string', Rule::when(true, 'min:3')],
            'when_concat_exclude_field' => ['string', Rule::when(true, 'min:3'), 'exclude_if:kind,' . $this->kind()],
            'when_dynamic_branch_method' => ['string', Rule::when(true, [Rule::$in(['a'])])],
            'items.*' => ['string', Rule::when(true, 'min:3')],
            self::NOTES_KEY => ['string', Rule::when(true, 'min:3')],
            'when_required' => ['string', Rule::when(true, 'required')],
            'when_nullable_in_array' => ['string', Rule::when(true, ['nullable', 'min:3'])],
            'unless_sometimes_default' => ['string', Rule::unless(true, 'min:3', 'sometimes|max:2')],
            'unless_piped_exclude' => ['string', Rule::unless(true, 'min:3|exclude')],
            'when_closure_branch' => ['string', Rule::when(true, fn () => ['min:3'])],
            'when_variable_branch' => ['string', Rule::when(true, $this->extraRules())],
            'when_object_branch' => ['string', Rule::when(true, [Rule::requiredIf(true)])],
            'when_named_arg' => ['string', Rule::when(condition: true, rules: 'min:3')],
            'when_no_branch' => ['string', Rule::when(true)],
            'foreach' => ['nullable', Rule::forEach(fn () => ['min:1'])],
            'foreach_lc' => ['nullable', Rule::foreach(fn () => ['min:1'])], // case-insensitive
            'ambiguous_var' => ['nullable', Rule::requiredIf($this->condition())],
            'ambiguous_const' => ['nullable', Rule::requiredIf(ADMIN_MODE)],
            'no_args' => ['nullable', Rule::requiredIf()],
            'extra_args' => ['nullable', Rule::requiredIf(fn () => $this->isAdmin(), 'extra')],
            'spread' => ['nullable', Rule::requiredIf(...$this->conditions())],
        ];
    }
}

?>
