<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

use Illuminate\Validation\ValidationException;

final readonly class LedgerPostingPreparationRequest
{
    private function __construct(public int $pak_case_id, public int $source_run_id) {}

    public static function from(array $input): self
    {
        $keys = ['pak_case_id', 'source_run_id'];
        if (array_diff(array_keys($input), $keys) || array_diff($keys, array_keys($input))
            || ! is_int($input['pak_case_id']) || $input['pak_case_id'] < 1
            || ! is_int($input['source_run_id']) || $input['source_run_id'] < 1) {
            throw ValidationException::withMessages(['request' => 'Only positive integer case and source identities are accepted.']);
        }

        return new self(...$input);
    }
}
