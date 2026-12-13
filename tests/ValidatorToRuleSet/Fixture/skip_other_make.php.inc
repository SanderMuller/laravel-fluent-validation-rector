<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Illuminate\Contracts\View\Factory;

class SkipOtherMake
{
    public function run(Factory $view, Builder $builder): void
    {
        $view->make('validator(', ['title' => 'required'])->render();
        $builder->make(['title' => 'x'], ['title' => 'required'])->validate();
        Builder::make(['title' => 'x'], ['title' => 'required'])->fails();
        Builder::validate(['title' => 'x'], ['title' => 'required']);
    }
}

class Builder
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     */
    public static function make(array $data, array $rules): self
    {
        return $data === $rules ? new self() : new self();
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $rules
     */
    public static function validate(array $data = [], array $rules = []): bool
    {
        return $data === $rules;
    }

    public function fails(): bool
    {
        return false;
    }
}

?>
