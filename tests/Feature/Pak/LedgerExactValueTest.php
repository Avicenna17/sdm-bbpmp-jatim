<?php

namespace Tests\Feature\Pak;

use App\Domain\Pak\DTOs\LedgerExactValue;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LedgerExactValueTest extends TestCase
{
    public function test_canonical_exact_values_are_immutable_and_never_rounded(): void
    {
        foreach ([['25', '6'], ['125', '6'], ['75', '1'], ['0', '1'], [str_repeat('9', 100), '2']] as [$n, $d]) {
            $value = LedgerExactValue::from($n, $d);
            $this->assertSame($n, $value->numerator);
            $this->assertSame($d, $value->denominator);
            $this->assertTrue((new \ReflectionClass($value))->isReadOnly());
            $this->assertTrue((new \ReflectionClass($value))->getConstructor()->isPrivate());
        }
    }

    public static function boundaryOperands(): array
    {
        $boundary = str_repeat('9', 65535);

        // A unit counterpart keeps GCD work cheap; neither boundary is an arbitrary digit cap.
        return ['numerator boundary' => [$boundary, '1'], 'denominator boundary' => ['1', $boundary]];
    }

    #[DataProvider('boundaryOperands')]
    public function test_text_boundary_preserves_canonical_operands(string $n, string $d): void
    {
        $value = LedgerExactValue::from($n, $d);
        $this->assertSame($n, $value->numerator);
        $this->assertSame($d, $value->denominator);
    }

    public static function oversizedOperands(): array
    {
        $oversized = str_repeat('9', 65536);

        return [
            'numerator overflow' => [$oversized, '1'],
            'denominator overflow' => ['1', $oversized],
            // The ledger error (not the Phase 02 canonical error) proves byte checks run first.
            'overflow before invalid denominator' => [$oversized, '0'],
            'overflow before invalid numerator' => ['invalid', $oversized],
        ];
    }

    #[DataProvider('oversizedOperands')]
    public function test_oversized_operands_rejected_before_canonical_math(string $n, string $d): void
    {
        try {
            LedgerExactValue::from($n, $d);
            $this->fail('Expected TEXT capacity rejection.');
        } catch (ValidationException $e) {
            $this->assertSame(['amount' => ['INVALID_LEDGER_PERSISTENCE']], $e->errors());
        }
    }

    public static function invalidValues(): array
    {
        return [[null, null], [null, '1'], ['1', null], [75, 1], [75.0, '1'], [true, '1'],
            ['1', '0'], ['1', '-1'], ['-1', '1'], ['+1', '1'], ['01', '1'], ['1', '01'], ['0', '2'], ['2', '4'],
            ['4.167', '1'], ['4,167', '1'], ['1e3', '1'], [' 1', '1'], ['1', "1\n"], [INF, '1'], [NAN, '1']];
    }

    #[DataProvider('invalidValues')]
    public function test_noncanonical_nullable_or_display_operands_are_rejected(mixed $n, mixed $d): void
    {
        $this->expectException(ValidationException::class);
        LedgerExactValue::from($n, $d);
    }
}
