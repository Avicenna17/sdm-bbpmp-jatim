<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

/** Internal snapshot observation only; not a posting authorization or public API contract. */
final readonly class LedgerDerivedAssessmentResult
{
    /** @param list<string> $issue_codes */
    public function __construct(
        public int $pak_case_id,
        public int $ledger_revision_id,
        public int $ledger_revision_number,
        public int $ledger_leaf_id,
        public int $ledger_leaf_revision_number,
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
        public bool $is_latest_revision,
        public bool $source_eligible_now,
        public bool $usable_for_current_draft,
        public array $issue_codes,
    ) {}
}
