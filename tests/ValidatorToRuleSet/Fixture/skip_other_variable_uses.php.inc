<?php

namespace SanderMuller\FluentValidationRector\Tests\ValidatorToRuleSet\Fixture;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SkipOtherVariableUses
{
    /** @param array<string, mixed> $input */
    public function passedOn(array $input): void
    {
        $validator = Validator::make($input, ['title' => 'required']);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }

    /** @param array<string, mixed> $input */
    public function otherMethod(array $input): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);
        $validator->after(fn () => null);

        return $validator->fails();
    }

    /** @param array<string, mixed> $input */
    public function notAskedNext(array $input): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);
        $this->prepare();

        return $validator->fails();
    }

    /** @param array<string, mixed> $input */
    public function askedInBranch(array $input, bool $strict): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);

        if ($strict) {
            return $validator->fails();
        }

        return false;
    }

    /** @param array<string, mixed> $input */
    public function askedBehindCondition(array $input, bool $strict): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);

        return $strict && $validator->fails();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function validatedAgainAfterExclude(array $input): array
    {
        $validator = Validator::make($input, ['title' => 'required_without:draft', 'draft' => 'exclude']);

        if ($validator->fails()) {
            return [];
        }

        return $validator->validate();
    }

    /** @param array<string, mixed> $input */
    public function errorsThenAskedAgainAfterExclude(array $input): bool
    {
        $validator = Validator::make($input, ['title' => 'required_without:draft', 'draft' => 'exclude']);

        if ($validator->errors()->isEmpty()) {
            return true;
        }

        return $validator->fails();
    }

    /** @param array<string, mixed> $input */
    public function askedAgainWithUnknownRule(array $input, string $draftRule): bool
    {
        $validator = Validator::make($input, ['title' => 'required_without:draft', 'draft' => $draftRule]);

        if ($validator->fails()) {
            return true;
        }

        return $validator->passes();
    }

    /** @param array<string, mixed> $input */
    public function askedAgainWithRuleFromCall(array $input): bool
    {
        $validator = Validator::make($input, ['title' => 'required_without:draft', 'draft' => $this->draftRule()]);

        if ($validator->fails()) {
            return true;
        }

        return $validator->passes();
    }

    private string $kind = 'string';

    private function draftRule(): string
    {
        return trim($this->kind);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function errorBagChanged(array $input): array
    {
        $validator = Validator::make($input, ['title' => 'required']);

        if ($validator->fails()) {
            return [];
        }

        $validator->errors()->add('title', 'Taken.');

        return $validator->validated();
    }

    /** @param array<string, mixed> $input */
    public function neverAsked(array $input): void
    {
        $validator = Validator::make($input, ['title' => 'required']);
    }

    /** @param array<string, mixed> $input */
    public function captured(array $input): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);

        return $validator->fails() || array_filter([1], fn (): bool => $validator->passes()) !== [];
    }

    /** @param array<string, mixed> $input */
    public function assignedTwice(array $input, bool $strict): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);

        if ($validator->fails()) {
            return false;
        }

        $validator = Validator::make($input, ['title' => 'string']);

        return $validator->passes();
    }

    /** @param array<string, mixed> $input */
    public function readByName(array $input): array
    {
        $validator = Validator::make($input, ['title' => 'required']);

        return $validator->fails() ? [] : compact('validator');
    }

    /** @param array<string, mixed> $input */
    public function withArguments(array $input): bool
    {
        $validator = Validator::make($input, ['title' => 'required']);

        return $validator->safe(['title'])->has('title');
    }

    /** @param list<array<string, mixed>> $rows */
    public function askedBeforeAssignment(array $rows): int
    {
        $failures = 0;

        foreach ($rows as $index => $row) {
            if ($index > 0 && $validator->fails()) {
                $failures++;
            }

            $validator = Validator::make($row, ['title' => 'required']);
            $failures += $validator->passes() ? 0 : 1;
        }

        return $failures;
    }

    public function request(Request $request): void
    {
        $request->validate(['title' => 'required']);
    }

    private function prepare(): void {}
}

?>
