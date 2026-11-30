<?php

declare(strict_types=1);

namespace App\Domain\Pak\DTOs;

use App\Domain\Pak\Rules\ConversionPersistenceValues;
use App\Domain\Pak\Rules\LedgerPersistenceValues;

final readonly class LedgerExactValue
{
    private function __construct(public string $numerator, public string $denominator) {}

    public static function from(mixed $numerator, mixed $denominator): self
    {
        // Reject NULL/non-string/oversized operands before Phase 02 canonical checks and Brick Math.
        LedgerPersistenceValues::textBytes($numerator, 'amount');
        LedgerPersistenceValues::textBytes($denominator, 'amount');
        ConversionPersistenceValues::rational($numerator, $denominator, 'amount');

        return new self($numerator, $denominator);
    }
}
