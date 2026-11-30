<?php

namespace Tests\Feature\Pak;

use App\Domain\Pak\DTOs\LedgerInitialRequest;
use App\Domain\Pak\DTOs\LedgerRebuildRequest;
use App\Domain\Pak\Rules\LedgerPersistenceValues;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LedgerRequestTest extends TestCase
{
    private static function initial(): array
    {
        return ['pak_case_id' => 1, 'source_run_id' => 2, 'expected_case_lock_version' => 0,
            'expected_source_assessment_sequence' => 0, 'expected_source_assessment_fingerprint' => str_repeat('a', 64),
            'expected_ledger_revision_id' => null, 'expected_ledger_revision_number' => 0];
    }

    private static function rebuild(): array
    {
        $input = self::initial();
        unset($input['expected_ledger_revision_id'], $input['expected_ledger_revision_number']);

        return $input + ['expected_predecessor_revision_id' => 3, 'expected_predecessor_revision_number' => 1, 'revision_reason' => '  Source replaced  '];
    }

    public function test_exact_shapes_private_factories_readonly_and_trimmed_reason(): void
    {
        foreach ([LedgerInitialRequest::class => self::initial(), LedgerRebuildRequest::class => self::rebuild()] as $class => $input) {
            $request = $class::from(array_reverse($input, true));
            $reflection = new \ReflectionClass($request);
            $this->assertTrue($reflection->isReadOnly());
            $this->assertTrue($reflection->getConstructor()->isPrivate());
            $this->assertEqualsCanonicalizing(array_keys($input), array_keys(get_object_vars($request)));
            $this->assertSame(0, $request->expected_case_lock_version);
            $this->assertSame(0, $request->expected_source_assessment_sequence);
        }
        $this->assertNull(LedgerInitialRequest::from(self::initial())->expected_ledger_revision_id);
        $this->assertSame('Source replaced', LedgerRebuildRequest::from(self::rebuild())->revision_reason);
        $input = self::rebuild();
        $input['expected_source_assessment_sequence'] = PHP_INT_MAX;
        $input['expected_predecessor_revision_number'] = LedgerPersistenceValues::UNSIGNED_INTEGER_MAX - 1;
        $this->assertSame(PHP_INT_MAX, LedgerRebuildRequest::from($input)->expected_source_assessment_sequence);
    }

    public static function validTextReasons(): array
    {
        $ascii = str_repeat('a', 65535);
        $utf8 = str_repeat("\u{1F600}", 16383).'abc'; // 65535 UTF-8 bytes.

        return [
            'normal' => ['  Source replaced  ', 'Source replaced'],
            'ascii boundary' => [$ascii, $ascii],
            'trim before byte limit' => [" \t".$ascii."\r\n", $ascii],
            'utf8 boundary' => [$utf8, $utf8],
            'utf8 trimmed boundary' => [" \t".$utf8."\n", $utf8],
        ];
    }

    public static function oversizedTextReasons(): array
    {
        $ascii = str_repeat('a', 65536);
        $utf8 = str_repeat("\u{1F600}", 16384); // Fewer characters, still 65536 bytes.

        return [
            'ascii overflow' => [$ascii],
            'ascii overflow after trim' => [' '.$ascii.' '],
            'utf8 overflow' => [$utf8],
            'utf8 overflow after trim' => ["\t".$utf8."\n"],
        ];
    }

    #[DataProvider('validTextReasons')]
    public function test_reason_byte_limit_applies_to_normalized_value(string $input, string $expected): void
    {
        $request = LedgerRebuildRequest::from(array_replace(self::rebuild(), ['revision_reason' => $input]));
        $this->assertSame($expected, $request->revision_reason);
        $this->assertLessThanOrEqual(65535, strlen($request->revision_reason));
    }

    #[DataProvider('oversizedTextReasons')]
    public function test_oversized_reason_uses_ledger_validation_exception(string $reason): void
    {
        try {
            LedgerRebuildRequest::from(array_replace(self::rebuild(), ['revision_reason' => $reason]));
            $this->fail('Expected TEXT capacity rejection.');
        } catch (ValidationException $e) {
            $this->assertSame(['revision_reason' => ['INVALID_LEDGER_PERSISTENCE']], $e->errors());
        }
    }

    public static function invalidRequests(): iterable
    {
        foreach ([LedgerInitialRequest::class => self::initial(), LedgerRebuildRequest::class => self::rebuild()] as $class => $input) {
            foreach (array_keys($input) as $key) {
                $missing = $input;
                unset($missing[$key]);
                yield [$class, $missing];
            }
            foreach (['amount_numerator', 'amount_denominator', 'amount', 'source_snapshot', 'status', 'component_type', 'coverage_start', 'coverage_end',
                'created_by', 'created_at', 'person_id', 'source_type', 'source_id', 'period_id', 'expected_dependency_fingerprint'] as $key) {
                yield [$class, $input + [$key => 'untrusted']];
            }
            foreach (['pak_case_id', 'source_run_id', 'expected_case_lock_version', 'expected_source_assessment_sequence'] as $key) {
                foreach (['1', 1.0, true, false, null, -1, (float) PHP_INT_MAX + 1] as $value) {
                    yield [$class, array_replace($input, [$key => $value])];
                }
            }
            foreach ([null, true, str_repeat('A', 64), str_repeat('a', 63), str_repeat('g', 64), str_repeat('a', 64)."\n"] as $value) {
                yield [$class, array_replace($input, ['expected_source_assessment_fingerprint' => $value])];
            }
            yield [$class, array_replace($input, ['pak_case_id' => 0])];
            yield [$class, array_replace($input, ['source_run_id' => 0])];
            yield [$class, array_replace($input, ['expected_case_lock_version' => LedgerPersistenceValues::UNSIGNED_INTEGER_MAX + 1])];
        }
        foreach (['expected_ledger_revision_id' => [0, 1, '0', false], 'expected_ledger_revision_number' => [null, '0', 0.0, false, 1]] as $key => $values) {
            foreach ($values as $value) {
                yield [LedgerInitialRequest::class, array_replace(self::initial(), [$key => $value])];
            }
        }
        foreach (['expected_predecessor_revision_id' => [0, -1, '1', true, 1.0],
            'expected_predecessor_revision_number' => [0, -1, '1', true, 1.0, LedgerPersistenceValues::UNSIGNED_INTEGER_MAX],
            'revision_reason' => [null, 123, false, '', " \t\n"]] as $key => $values) {
            foreach ($values as $value) {
                yield [LedgerRebuildRequest::class, array_replace(self::rebuild(), [$key => $value])];
            }
        }
    }

    #[DataProvider('invalidRequests')]
    public function test_missing_unknown_coercible_or_overflow_input_rejected(string $class, array $input): void
    {
        // Deliberately a weakly typed caller: factories must not coerce authority/preconditions.
        $this->expectException(ValidationException::class);
        $class::from($input);
    }
}
