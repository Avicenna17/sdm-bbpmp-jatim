<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

/** Authorized internal data, including provenance: NOT a public/API serialization contract. */
final readonly class LedgerPostingPreparationResult
{
    public function __construct(
        public int $pak_case_id,
        public int $observed_case_lock_version,
        public string $observed_case_status,
        public bool $case_is_finalized,
        public int $source_run_id,
        public int $source_revision_number,
        public string $source_status,
        public string $source_comparison,
        public bool $source_is_current_active,
        public int $source_assessment_sequence,
        public string $source_assessment_fingerprint,
        public ?int $ledger_leaf_id,
        public int $ledger_leaf_revision_number,
        public ?LedgerExactValue $candidate_amount,
        public ?string $coverage_start,
        public ?string $coverage_end,
        public ?array $candidate_semantic_tuple,
        public bool $allowed_initial,
        public bool $allowed_rebuild,
        public array $issue_codes,
    ) {}
}
