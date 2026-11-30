<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

use App\Domain\Pak\Rules\LedgerPersistenceValues as Values;

final readonly class LedgerInitialRequest
{
    private function __construct(
        public int $pak_case_id,
        public int $source_run_id,
        public int $expected_case_lock_version,
        public int $expected_source_assessment_sequence,
        public string $expected_source_assessment_fingerprint,
        public ?int $expected_ledger_revision_id,
        public int $expected_ledger_revision_number,
    ) {}

    public static function from(array $input): self
    {
        $keys = ['pak_case_id', 'source_run_id', 'expected_case_lock_version', 'expected_source_assessment_sequence',
            'expected_source_assessment_fingerprint', 'expected_ledger_revision_id', 'expected_ledger_revision_number'];
        if (array_diff(array_keys($input), $keys) || array_diff($keys, array_keys($input))) {
            Values::reject('request');
        }
        foreach (['pak_case_id' => 1, 'source_run_id' => 1, 'expected_case_lock_version' => 0, 'expected_source_assessment_sequence' => 0] as $field => $minimum) {
            if (! is_int($input[$field])) {
                Values::reject($field);
            }
            Values::integer($input[$field], $field, $minimum, $field === 'expected_case_lock_version' ? Values::UNSIGNED_INTEGER_MAX : PHP_INT_MAX);
        }
        Values::fingerprint($input['expected_source_assessment_fingerprint'], 'expected_source_assessment_fingerprint');
        if ($input['expected_ledger_revision_id'] !== null || $input['expected_ledger_revision_number'] !== 0) {
            Values::reject('expected_ledger_revision');
        }

        return new self(...$input);
    }
}
