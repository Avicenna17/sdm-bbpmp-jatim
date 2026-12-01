<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

final readonly class LedgerRevisionDetail
{
    public function __construct(
        public int $id,
        public int $pak_case_id,
        public int $revision_number,
        public ?int $predecessor_revision_id,
        public string $created_at,
        public int $snapshot_schema_version,
        public int $ledger_contract_version,
        public LedgerEntrySnapshot $entry,
    ) {}

    public function summary(): LedgerRevisionSummary
    {
        return new LedgerRevisionSummary($this->id, $this->pak_case_id, $this->revision_number,
            $this->predecessor_revision_id, $this->created_at);
    }
}
