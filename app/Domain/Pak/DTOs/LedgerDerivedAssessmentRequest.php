<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

use Illuminate\Validation\ValidationException;

final readonly class LedgerDerivedAssessmentRequest
{
    private function __construct(public int $pak_case_id, public int $ledger_revision_id) {}

    public static function from(array $input): self
    {
        $keys = ['pak_case_id', 'ledger_revision_id'];
        if (array_diff(array_keys($input), $keys) || array_diff($keys, array_keys($input))
            || ! is_int($input['pak_case_id']) || $input['pak_case_id'] < 1
            || ! is_int($input['ledger_revision_id']) || $input['ledger_revision_id'] < 1) {
            throw ValidationException::withMessages(['request' => 'Only positive integer case and ledger revision identities are accepted.']);
        }

        return new self(...$input);
    }
}
