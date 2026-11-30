<?php

namespace Tests\Feature\Pak;

use App\Models\PakCase;
use App\Models\PakConversionRun;
use App\Models\PakCreditEntry;
use App\Models\PakLedgerRevision;
use App\Models\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerModelTest extends TestCase
{
    use LedgerFixtures, RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertLedgerTestDatabaseIsDisposable();
    }

    public function test_exact_roundtrip_relations_and_no_case_or_source_mutations(): void
    {
        foreach ([['25', '6'], ['125', '6'], ['75', '1'], ['0', '1'], [str_repeat('9', 100), '2']] as [$n, $d]) {
            $run = PakConversionRun::create($this->runData(['total_numerator' => $n, 'total_denominator' => $d]));
            $caseBefore = $this->persistedLedgerTestSnapshot($run->pakCase);
            $runBefore = $this->persistedLedgerTestSnapshot($run);
            $this->travelTo(now()->startOfSecond());
            $revision = PakLedgerRevision::create($this->revisionData($run, ['created_at' => '2000-01-01 00:00:00']))->fresh();
            $entry = PakCreditEntry::create($this->entryData($revision, $run))->fresh();
            $this->assertSame($n, $entry->exactValue()->numerator);
            $this->assertSame($d, $entry->exactValue()->denominator);
            $this->assertSame(now()->format('Y-m-d H:i:s'), $revision->created_at->format('Y-m-d H:i:s'));
            $this->assertTrue($entry->ledgerRevision->is($revision));
            $this->assertTrue($entry->conversionRun->is($run));
            $this->assertTrue($entry->sourceRuleSet->is($run->ruleSet));
            $this->assertTrue($revision->entries->sole()->is($entry));
            $this->assertTrue($revision->pakCase->ledgerRevisions->sole()->is($revision));
            $this->assertTrue($revision->person->is($run->person));
            $this->assertTrue($revision->creator->is($run->creator));
            $this->assertNull($revision->predecessor);
            $this->assertNull($revision->successor);
            $this->assertSame($caseBefore, $this->persistedLedgerTestSnapshot($run->pakCase));
            $this->assertSame($runBefore, $this->persistedLedgerTestSnapshot($run));
            $this->travelBack();
        }
    }

    #[DataProviderExternal(LedgerRequestTest::class, 'validTextReasons')]
    public function test_normalized_reason_byte_boundary_roundtrips(string $input, string $expected): void
    {
        $run = PakConversionRun::create($this->runData());
        $first = PakLedgerRevision::create($this->revisionData($run));
        $before = $this->persistedLedgerTestSnapshot($first);
        $successor = PakLedgerRevision::create($this->revisionData($run, [
            'revision_number' => 2, 'predecessor_revision_id' => $first->id, 'revision_reason' => $input,
        ]));
        $this->assertSame($expected, $successor->fresh()->revision_reason);
        $this->assertSame($before, $this->persistedLedgerTestSnapshot($first));
        $this->assertDatabaseCount('pak_ledger_revisions', 2);
    }

    #[DataProviderExternal(LedgerRequestTest::class, 'oversizedTextReasons')]
    public function test_oversized_reason_rejected_before_write(string $reason): void
    {
        $run = PakConversionRun::create($this->runData());
        $first = PakLedgerRevision::create($this->revisionData($run));
        $before = $this->persistedLedgerTestSnapshot($first);
        $input = $this->revisionData($run, [
            'revision_number' => 2, 'predecessor_revision_id' => $first->id, 'revision_reason' => $reason,
        ]);
        $this->assertTextCapacityRejectedWithoutWrites(fn () => PakLedgerRevision::create($input), 'revision_reason');
        $this->assertSame($before, $this->persistedLedgerTestSnapshot($first));
        $this->assertDatabaseCount('pak_ledger_revisions', 1);
        $this->assertDatabaseCount('pak_credit_entries', 0);
    }

    #[DataProviderExternal(LedgerExactValueTest::class, 'boundaryOperands')]
    public function test_exact_text_byte_boundary_roundtrips(string $n, string $d): void
    {
        $run = PakConversionRun::create($this->runData(['total_numerator' => $n, 'total_denominator' => $d]));
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $entry = PakCreditEntry::create($this->entryData($revision, $run))->fresh();
        $this->assertSame($n, $entry->exactValue()->numerator);
        $this->assertSame($d, $entry->exactValue()->denominator);
    }

    #[DataProviderExternal(LedgerExactValueTest::class, 'oversizedOperands')]
    public function test_oversized_operands_rejected_before_write(string $n, string $d): void
    {
        $run = PakConversionRun::create($this->runData());
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $before = $this->persistedLedgerTestSnapshot($run);
        $input = $this->entryData($revision, $run, ['amount_numerator' => $n, 'amount_denominator' => $d]);
        $this->assertTextCapacityRejectedWithoutWrites(fn () => PakCreditEntry::create($input), 'amount');
        $this->assertSame($before, $this->persistedLedgerTestSnapshot($run));
        $this->assertDatabaseCount('pak_ledger_revisions', 1);
        $this->assertDatabaseCount('pak_credit_entries', 0);
    }

    private function assertTextCapacityRejectedWithoutWrites(callable $action, string $field): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $action();
            $this->fail('Expected TEXT capacity rejection before persistence.');
        } catch (ValidationException $e) {
            $this->assertSame([$field => ['INVALID_LEDGER_PERSISTENCE']], $e->errors());
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $writes = array_filter($queries, fn ($query) => preg_match('/^\s*(insert|update|delete|replace)\b/i', $query['query']));
        $this->assertSame([], array_values($writes));
    }

    public function test_contiguous_successor_keeps_parent_history_immutable(): void
    {
        $run = PakConversionRun::create($this->runData());
        $first = PakLedgerRevision::create($this->revisionData($run));
        $entry = PakCreditEntry::create($this->entryData($first, $run));
        $before = $this->persistedLedgerTestSnapshot($first);
        $second = PakLedgerRevision::create($this->revisionData($run, ['revision_number' => 2, 'predecessor_revision_id' => $first->id, 'revision_reason' => '  Rebuild fixture  ']));
        $this->assertSame('Rebuild fixture', $second->revision_reason);
        $this->assertTrue($second->predecessor->is($first));
        $this->assertTrue($first->fresh()->successor->is($second));
        $this->assertSame($before, $this->persistedLedgerTestSnapshot($first));
        // A structural container is not a successful business posting; child cardinality is writer-owned.
        $this->assertCount(0, $second->entries);
        foreach ([$first, $second, $entry] as $model) {
            foreach (['update', 'delete'] as $operation) {
                try {
                    $operation === 'delete' ? $model->delete() : $model->update($model instanceof PakCreditEntry ? ['amount_numerator' => '100'] : ['revision_reason' => 'changed']);
                    $this->fail('Expected immutable model rejection.');
                } catch (ValidationException $e) {
                    $this->assertNotEmpty($e->errors());
                    $model->refresh();
                }
            }
        }
    }

    public static function invalidRevisions(): array
    {
        return [[['revision_number' => 0]], [['revision_number' => 2]], [['revision_number' => 4294967296]],
            [['revision_reason' => 'not initial']], [['captured_case_lock_version' => -1]], [['captured_case_lock_version' => 123]],
            [['snapshot_schema_version' => 2]], [['snapshot_schema_version' => null]], [['ledger_contract_version' => 2]],
            [['created_by' => true]], [['predecessor_revision_id' => 999999]], [['revision_number' => 1.5]]];
    }

    #[DataProvider('invalidRevisions')]
    public function test_revision_model_validation(array $changes): void
    {
        $run = PakConversionRun::create($this->runData());
        $this->expectException(ValidationException::class);
        PakLedgerRevision::create($this->revisionData($run, $changes));
    }

    public function test_same_case_person_and_contiguous_chain_validation(): void
    {
        $run = PakConversionRun::create($this->runData());
        $other = PakConversionRun::create($this->runData());
        $first = PakLedgerRevision::create($this->revisionData($run));
        $foreign = PakLedgerRevision::create($this->revisionData($other));
        foreach ([['person_id' => Person::factory()->create()->id], ['revision_number' => 1],
            ['revision_number' => 2, 'predecessor_revision_id' => $foreign->id, 'revision_reason' => 'Wrong case'],
            ['revision_number' => 3, 'predecessor_revision_id' => $first->id, 'revision_reason' => 'Gap'],
            ['revision_number' => 2, 'predecessor_revision_id' => $first->id, 'revision_reason' => '  ']] as $changes) {
            try {
                PakLedgerRevision::create($this->revisionData($run, $changes));
                $this->fail('Expected ownership/chain rejection.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertDatabaseCount('pak_ledger_revisions', 2);
        $this->expectException(ValidationException::class);
        PakCreditEntry::create($this->entryData($first, $other));
    }

    public static function invalidEntries(): array
    {
        return [[['component_type' => 'BASIC']], [['component_type' => 'INTEGRATION']], [['component_type' => null]],
            [['amount_numerator' => null, 'amount_denominator' => null]], [['amount_numerator' => 75]], [['amount_numerator' => 75.0]],
            [['amount_numerator' => '150', 'amount_denominator' => '2']], [['amount_denominator' => '0']], [['amount_numerator' => '76']],
            [['source_revision_number' => 2]], [['source_rule_set_id' => 999999]], [['source_snapshot_schema_version' => 2]],
            [['source_calculation_contract_version' => null]], [['source_rounding_profile' => 'OTHER']], [['source_rounding_version' => 2]],
            [['source_dependency_fingerprint' => str_repeat('d', 64)]], [['source_snapshot_fingerprint' => str_repeat('d', 64)]],
            [['source_assessment_fingerprint' => str_repeat('A', 64)]], [['source_assessment_sequence' => -1]],
            [['source_assessment_sequence' => '9223372036854775808']], [['source_assessment_sequence' => true]],
            [['coverage_start' => '2023-11-02']], [['coverage_start' => '2026-02-30']], [['coverage_start' => '2023-12-01']],
            [['coverage_end' => '2026-09-30']], [['coverage_end' => '2023-10-31']], [['coverage_end' => null]],
            [['pak_conversion_run_id' => 999999]], [['pak_ledger_revision_id' => 999999]]];
    }

    #[DataProvider('invalidEntries')]
    public function test_entry_model_validation(array $changes): void
    {
        $run = PakConversionRun::create($this->runData());
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $this->expectException(ValidationException::class);
        PakCreditEntry::create($this->entryData($revision, $run, $changes));
    }

    public static function ineligibleSources(): array
    {
        return [[['status' => 'REQUIRES_REVIEW']], [['status' => 'SUPERSEDED', 'active_case_id' => null]],
            [['active_case_id' => null]], [['superseded_at' => '2026-11-29 00:00:00']], [[], true],
            [['original_issues' => '[{"issue_code":"INCOMPLETE"}]']], [['total_numerator' => null, 'total_denominator' => null]],
            [['snapshot_schema_version' => 2]], [['rounding_profile' => 'UNSUPPORTED']]];
    }

    #[DataProvider('ineligibleSources')]
    public function test_ineligible_or_corrupt_source_not_silently_accepted(array $changes, bool $withSupersedingActor = false): void
    {
        $run = PakConversionRun::create($this->runData());
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $input = $this->entryData($revision, $run);
        if ($withSupersedingActor) {
            // Keep the lifecycle metadata invalid while referencing a real fixture actor.
            $changes['superseded_by_user_id'] = $run->created_by;
        }
        // Raw corruption/lifecycle fixtures distinguish model validation from DB constraints.
        DB::table('pak_conversion_runs')->where('id', $run->id)->update($changes);
        $this->expectException(ValidationException::class);
        PakCreditEntry::create($input);
    }

    public function test_source_changes_do_not_rewrite_historical_ledger(): void
    {
        $run = PakConversionRun::create($this->runData());
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $entry = PakCreditEntry::create($this->entryData($revision, $run));
        $before = $this->persistedLedgerTestSnapshot($entry);
        DB::table('pak_conversion_runs')->where('id', $run->id)->update(['status' => 'SUPERSEDED', 'active_case_id' => null]);
        DB::table('pak_cases')->where('id', $run->pak_case_id)->update(['lock_version' => 19]);
        $this->assertSame($before, $this->persistedLedgerTestSnapshot($entry));
        $this->assertSame('75', $entry->fresh()->exactValue()->numerator);
        $this->assertTrue($entry->fresh()->save()); // A no-change save does not revalidate historical eligibility.
        $this->assertTrue($revision->fresh()->save());
        $this->assertSame(19, PakCase::find($run->pak_case_id)->lock_version);
    }
}
