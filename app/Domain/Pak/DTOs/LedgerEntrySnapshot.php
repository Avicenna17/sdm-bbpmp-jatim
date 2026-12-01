<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

/** Explicit internal response projection, never a source model/manifest. */
final readonly class LedgerEntrySnapshot
{
    public function __construct(
        public int $id,
        public string $component_type,
        public int $pak_conversion_run_id,
        public int $source_revision_number,
        public int $source_rule_set_id,
        public LedgerExactValue $amount,
        public string $coverage_start,
        public string $coverage_end,
    ) {}
}
