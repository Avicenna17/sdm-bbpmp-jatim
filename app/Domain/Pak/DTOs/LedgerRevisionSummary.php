<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

/** Internal historical metadata; created_at has no inferred timezone. */
final readonly class LedgerRevisionSummary
{
    public function __construct(
        public int $id,
        public int $pak_case_id,
        public int $revision_number,
        public ?int $predecessor_revision_id,
        public string $created_at,
    ) {}
}
