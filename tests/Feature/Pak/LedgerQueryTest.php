<?php

namespace Tests\Feature\Pak;

use App\Domain\Pak\DTOs\LedgerEntrySnapshot;
use App\Domain\Pak\DTOs\LedgerExactValue;
use App\Domain\Pak\DTOs\LedgerRevisionDetail;
use App\Domain\Pak\DTOs\LedgerRevisionSummary;
use App\Domain\Pak\Queries\LedgerQuery;
use App\Domain\Pak\Rules\LedgerHistoryIntegrity;
use App\Models\PakConversionRun;
use App\Models\PakCreditEntry;
use App\Models\PakLedgerRevision;
use App\Models\User;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerQueryTest extends TestCase
{
    use LedgerFixtures, RefreshDatabase;

    private const READ = ['pak.access', 'pak.case.view', 'pak.ledger.view', 'pak.conversion.view'];

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertLedgerTestDatabaseIsDisposable();
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([...self::READ, 'pak.ledger.calculate', 'pak.conversion.calculate'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }

    private function reader(): User
    {
        return User::factory()->create()->givePermissionTo(self::READ);
    }

    private function query(): LedgerQuery
    {
        return app(LedgerQuery::class);
    }

    private function history(): array
    {
        $run = PakConversionRun::create($this->runData(['total_numerator' => '25', 'total_denominator' => '6']));
        $first = PakLedgerRevision::create($this->revisionData($run));
        $entry = PakCreditEntry::create($this->entryData($first, $run));
        $second = PakLedgerRevision::create($this->revisionData($run, [
            'revision_number' => 2, 'predecessor_revision_id' => $first->id, 'revision_reason' => 'Fixture history',
        ]));
        $secondEntry = PakCreditEntry::create($this->entryData($second, $run));

        // Structural history fixture, not a writer/no-op eligibility claim.
        return [$run, $first, $entry, $second, $secondEntry];
    }

    private function assertHttp(int $status, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected a safe boundary failure.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
            if ($status === 404) {
                $this->assertSame('LEDGER_TARGET_NOT_FOUND', $error->getMessage());
            }
        }
    }

    private function assertIntegrity(callable $call): void
    {
        try {
            $call();
            $this->fail('Corrupt history must never succeed.');
        } catch (ValidationException $error) {
            $this->assertSame(['ledger' => ['LEDGER_INTEGRITY_FAILURE']], $error->errors());
        }
    }

    private function captureReads(callable $call): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $call();
        } finally {
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $materialized = false;
        foreach ($queries as $query) {
            $this->assertFalse($materialized, 'No SQL may follow the historical integrity statement.');
            $this->assertMatchesRegularExpression('/\Aselect\s/i', $query['query']);
            $this->assertDoesNotMatchRegularExpression('/\b(for update|lock in share|begin|commit|rollback|savepoint)\b/i', $query['query']);
            $materialized = str_contains($query['query'], 'pak_ledger_revisions');
        }

        return array_values(array_filter($queries, fn ($query) => str_contains($query['query'], 'pak_ledger_revisions')));
    }

    public static function readPermissions(): iterable
    {
        foreach (self::READ as $permission) {
            yield $permission => [$permission];
        }
    }

    #[DataProvider('readPermissions')]
    public function test_each_missing_permission_denies_before_identifiers_or_history(string $missing): void
    {
        $actor = User::factory()->create()->givePermissionTo([...array_diff(self::READ, [$missing]), 'pak.ledger.calculate']);
        $history = $this->captureReads(function () use ($actor) {
            $this->assertHttp(403, fn () => $this->query()->revisions($actor, 'malformed'));
            $this->assertHttp(403, fn () => $this->query()->find($actor, null, null));
        });
        $this->assertSame([], $history);
    }

    public function test_null_unsaved_inactive_deleted_and_role_name_only_actors_are_denied(): void
    {
        $inactive = $this->reader();
        User::whereKey($inactive->id)->update(['is_active' => false]);
        $deleted = $this->reader();
        $deleted->delete();
        $named = User::factory()->create()->assignRole(Role::findOrCreate('Super Admin', 'web'));
        foreach ([null, new User, $inactive, $deleted, $named] as $actor) {
            $this->assertSame([], $this->captureReads(function () use ($actor) {
                $this->assertHttp(403, fn () => $this->query()->revisions($actor, 1));
                $this->assertHttp(403, fn () => $this->query()->find($actor, 1, 1));
            }));
        }
    }

    public static function revokedGrants(): array
    {
        return [['direct'], ['role permission'], ['role membership']];
    }

    #[DataProvider('revokedGrants')]
    public function test_revoked_grants_with_stale_loaded_relationships_fail_closed(string $kind): void
    {
        $actor = User::factory()->create();
        $role = Role::findOrCreate('Custom historical reader', 'web')->givePermissionTo(self::READ);
        $kind === 'direct' ? $actor->givePermissionTo(self::READ) : $actor->assignRole($role);
        $run = PakConversionRun::create($this->runData());
        $actor->load(['permissions', 'roles.permissions']);
        $this->assertSame([], $this->query()->revisions($actor, $run->pak_case_id));
        if ($kind === 'direct') {
            $actor->fresh()->revokePermissionTo('pak.ledger.view');
        } elseif ($kind === 'role permission') {
            $role->fresh()->revokePermissionTo('pak.ledger.view');
        } else {
            $actor->fresh()->removeRole($role);
        }
        $this->assertSame([], $this->captureReads(function () use ($actor, $run) {
            $this->assertHttp(403, fn () => $this->query()->revisions($actor, $run->pak_case_id));
            $this->assertHttp(403, fn () => $this->query()->find($actor, $run->pak_case_id, 1));
        }));
    }

    public static function malformedIds(): array
    {
        return [[null], [0], [-1], ['1'], ['01'], ['1e0'], [true], [1.0], [[]], ['9223372036854775808']];
    }

    #[DataProvider('malformedIds')]
    public function test_malformed_ids_fail_before_case_lookup(mixed $id): void
    {
        $actor = $this->reader();
        $history = $this->captureReads(function () use ($actor, $id) {
            foreach ([['pak_case_id', fn () => $this->query()->revisions($actor, $id)],
                ['pak_case_id', fn () => $this->query()->find($actor, $id, 1)],
                ['ledger_revision_id', fn () => $this->query()->find($actor, PHP_INT_MAX, $id)]] as [$field, $call]) {
                try {
                    $call();
                    $this->fail('Malformed identifier accepted.');
                } catch (ValidationException $error) {
                    $this->assertSame([$field => ['INVALID_LEDGER_TARGET']], $error->errors());
                }
            }
        });
        $this->assertSame([], $history);
    }

    public function test_missing_case_empty_history_and_exact_target_precedence(): void
    {
        $actor = $this->reader();
        $run = PakConversionRun::create($this->runData());
        $this->assertHttp(404, fn () => $this->query()->revisions($actor, PHP_INT_MAX));
        $this->assertHttp(404, fn () => $this->query()->find($actor, PHP_INT_MAX, PHP_INT_MAX));
        $this->assertSame([], $this->query()->revisions($actor, $run->pak_case_id));
        $this->assertHttp(404, fn () => $this->query()->find($actor, $run->pak_case_id, PHP_INT_MAX));
        $broken = PakLedgerRevision::create($this->revisionData($run)); // no entry
        [, $foreign] = $this->history();
        $this->assertHttp(404, fn () => $this->query()->find($actor, $run->pak_case_id, $foreign->id));
        $this->assertHttp(404, fn () => $this->query()->find($actor, $run->pak_case_id, PHP_INT_MAX));
        $this->assertIntegrity(fn () => $this->query()->find($actor, $run->pak_case_id, $broken->id));
        $this->assertIntegrity(fn () => $this->query()->revisions($actor, $run->pak_case_id));
    }

    public function test_exact_old_revision_ordering_whitelist_and_no_lazy_reads_or_writes(): void
    {
        [$run, $first, $entry, $second] = $this->history();
        $actor = $this->reader();
        $this->assertFalse($actor->hasPermissionTo('pak.ledger.calculate'));
        $this->assertFalse($actor->hasPermissionTo('pak.conversion.calculate'));
        $before = array_map(fn ($model) => $this->persistedLedgerTestSnapshot($model), [$run, $run->pakCase, $first, $entry, $second]);
        $events = DB::table('pak_events')->count();
        $createdAt = $first->fresh()->getRawOriginal('created_at');
        $listSql = $this->captureReads(function () use ($actor, $run, $first, $second) {
            $list = $this->query()->revisions($actor, $run->pak_case_id);
            $this->assertSame([$second->id, $first->id], array_column($list, 'id'));
            $this->assertSame(['id', 'pak_case_id', 'revision_number', 'predecessor_revision_id', 'created_at'], array_keys(get_object_vars($list[0])));
        });
        $detailSql = $this->captureReads(function () use ($actor, $run, $first, $entry, $createdAt) {
            $detail = $this->query()->find($actor, $run->pak_case_id, $first->id);
            $this->assertSame($first->id, $detail->id);
            $this->assertNull($detail->predecessor_revision_id);
            $this->assertSame($entry->id, $detail->entry->id);
            $this->assertSame('25', $detail->entry->amount->numerator);
            $this->assertSame('6', $detail->entry->amount->denominator);
            $this->assertSame($createdAt, $detail->created_at);
            $this->assertSame(['id', 'pak_case_id', 'revision_number', 'predecessor_revision_id', 'created_at',
                'snapshot_schema_version', 'ledger_contract_version', 'entry'], array_keys(get_object_vars($detail)));
            $this->assertSame(['id', 'component_type', 'pak_conversion_run_id', 'source_revision_number', 'source_rule_set_id',
                'amount', 'coverage_start', 'coverage_end'], array_keys(get_object_vars($detail->entry)));
            $this->assertMatchesRegularExpression('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $detail->created_at);
            $this->assertSame('2023-11-01', $detail->entry->coverage_start);
            $this->assertSame('2026-10-31', $detail->entry->coverage_end);
            $count = count(DB::getQueryLog());
            $serialized = json_decode(json_encode($detail, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(['numerator' => '25', 'denominator' => '6'], $serialized['entry']['amount']);
            $this->assertSame($count, count(DB::getQueryLog()));
        });
        $this->assertCount(1, $listSql);
        $this->assertCount(1, $detailSql);
        foreach ([$listSql[0], $detailSql[0]] as $sql) {
            $this->assertStringContainsString('left join', strtolower($sql['query']));
            $this->assertDoesNotMatchRegularExpression('/\b(distinct|limit|offset|group by)\b/i', $sql['query']);
            $this->assertSame([$run->pak_case_id], $sql['bindings']);
        }
        foreach ([LedgerRevisionSummary::class, LedgerRevisionDetail::class, LedgerEntrySnapshot::class, LedgerExactValue::class] as $class) {
            $this->assertTrue((new ReflectionClass($class))->isReadOnly());
        }
        $this->assertSame($before, array_map(fn ($model) => $this->persistedLedgerTestSnapshot($model), [$run, $run->pakCase, $first, $entry, $second]));
        $this->assertSame($events, DB::table('pak_events')->count());
    }

    public static function persistedCorruptions(): array
    {
        return [['missing entry'], ['multiple entries'], ['unsupported component'], ['gap'], ['root reason'], ['wrong source'], ['provenance']];
    }

    #[DataProvider('persistedCorruptions')]
    public function test_full_case_corruption_blocks_old_find_but_not_other_cases(string $kind): void
    {
        [$run, $first, , $second, $entry] = $this->history();
        [$otherRun, $otherRevision] = $this->history();
        if ($kind === 'missing entry') {
            DB::table('pak_credit_entries')->where('id', $entry->id)->delete();
        } elseif ($kind === 'multiple entries') {
            DB::table('pak_credit_entries')->insert($this->entryData($second, $run, ['component_type' => 'BASIC']));
        } elseif ($kind === 'unsupported component') {
            DB::table('pak_credit_entries')->where('id', $entry->id)->update(['component_type' => 'INTEGRASI']);
        } elseif ($kind === 'gap') {
            DB::table('pak_ledger_revisions')->where('id', $second->id)->update(['revision_number' => 3]);
        } elseif ($kind === 'root reason') {
            DB::table('pak_ledger_revisions')->where('id', $first->id)->update(['revision_reason' => 'invalid root']);
        } elseif ($kind === 'wrong source') {
            DB::table('pak_credit_entries')->where('id', $entry->id)->update(['pak_conversion_run_id' => $otherRun->id]);
        } else {
            DB::table('pak_credit_entries')->where('id', $entry->id)->update(['source_snapshot_fingerprint' => str_repeat('d', 64)]);
        }
        $actor = $this->reader();
        $this->assertCount(1, $this->captureReads(fn () => $this->assertIntegrity(fn () => $this->query()->find($actor, $run->pak_case_id, $first->id))));
        $this->assertCount(1, $this->captureReads(fn () => $this->assertIntegrity(fn () => $this->query()->revisions($actor, $run->pak_case_id))));
        $this->assertSame($otherRevision->id, $this->query()->find($actor, $otherRun->pak_case_id, $otherRevision->id)->id);
        $this->assertCount(2, $this->query()->revisions($actor, $otherRun->pak_case_id));
    }

    public function test_foreign_predecessor_fails_only_owning_case_without_following_incoming_links(): void
    {
        [$run, $first, , $second] = $this->history();
        $otherRun = PakConversionRun::create($this->runData());
        $other = PakLedgerRevision::create($this->revisionData($otherRun));
        PakCreditEntry::create($this->entryData($other, $otherRun));
        DB::table('pak_ledger_revisions')->where('id', $second->id)->update(['predecessor_revision_id' => $other->id]);
        $actor = $this->reader();
        $this->assertIntegrity(fn () => $this->query()->find($actor, $run->pak_case_id, $first->id));
        $this->assertSame($other->id, $this->query()->find($actor, $otherRun->pak_case_id, $other->id)->id);
    }

    public function test_lifecycle_and_current_context_changes_do_not_rewrite_or_invalidate_history(): void
    {
        [$run, $first] = $this->history();
        $actor = $this->reader();
        $before = $this->query()->find($actor, $run->pak_case_id, $first->id);
        $other = PakConversionRun::create($this->runData());
        DB::table('pak_cases')->where('id', $run->pak_case_id)->update(['status' => 'FINALIZED',
            'finalized_at' => '2026-12-01 12:00:00', 'lock_version' => 99, 'pak_rule_set_id' => $other->pak_rule_set_id,
            'period_start' => '2026-01-01', 'period_end' => '2026-12-31']);
        foreach (['REQUIRES_REVIEW', 'SUPERSEDED'] as $status) {
            DB::table('pak_conversion_runs')->where('id', $run->id)->update(['status' => $status, 'active_case_id' => null,
                'superseded_at' => '2026-12-01 12:00:00', 'superseded_by_user_id' => $run->created_by,
                'review_assessment' => json_encode(['sequence' => 99, 'comparison' => 'CHANGED']),
                'review_assessed_by' => $run->created_by, 'review_assessed_at' => '2026-12-01 12:00:00']);
            $this->assertEquals($before, $this->query()->find($actor, $run->pak_case_id, $first->id));
            $this->assertCount(2, $this->query()->revisions($actor, $run->pak_case_id));
        }
    }

    public function test_queries_preserve_caller_transaction_and_never_dispatch_transaction_events(): void
    {
        [$run, $first, , , $entry] = $this->history();
        $actor = $this->reader();
        $connection = DB::connection();
        $connection->beginTransaction(); // caller-owned nested scope in RefreshDatabase
        try {
            $level = $connection->transactionLevel();
            $pdo = $connection->getPdo();
            $events = [];
            foreach ([TransactionBeginning::class, TransactionCommitted::class, TransactionRolledBack::class] as $event) {
                Event::listen($event, function ($event) use (&$events) { $events[] = $event::class; });
            }
            $this->assertCount(1, $this->captureReads(fn () => $this->query()->find($actor, $run->pak_case_id, $first->id)));
            $this->assertSame($level, $connection->transactionLevel());
            $this->assertTrue($pdo->inTransaction());
            // Caller-local incomplete/corrupt state must be visible, without committing or repairing it.
            DB::table('pak_credit_entries')->where('id', $entry->id)->update(['component_type' => 'BASIC']);
            $this->assertIntegrity(fn () => $this->query()->find($actor, $run->pak_case_id, $first->id));
            $this->assertHttp(404, fn () => $this->query()->find($actor, $run->pak_case_id, PHP_INT_MAX));
            $this->assertSame($level, $connection->transactionLevel());
            $this->assertTrue($pdo->inTransaction());
            $this->assertSame([], $events);
        } finally {
            $connection->rollBack();
        }
        $this->assertSame($first->id, $this->query()->find($actor, $run->pak_case_id, $first->id)->id);
    }

    public function test_database_failure_is_sanitized_technical_failure_not_empty_or_integrity(): void
    {
        $actor = $this->reader();
        $armed = true;
        DB::connection()->beforeExecuting(function (string $sql) use (&$armed) {
            if ($armed && str_contains($sql, 'pak_ledger_revisions')) {
                $armed = false;
                throw new QueryException('fixture', 'private SQL', [], new \PDOException('private credential'));
            }
        });
        try {
            $this->query()->revisions($actor, PHP_INT_MAX);
            $this->fail('Infrastructure error was swallowed.');
        } catch (RuntimeException $error) {
            $this->assertSame('LEDGER_QUERY_FAILED', $error->getMessage());
            $this->assertNull($error->getPrevious());
            $this->assertFalse($error instanceof ValidationException);
        } finally {
            $armed = false;
        }
    }

    /** Independent pure input fixture for corruption protected by physical FK/unique constraints. */
    private function evidence(int $number = 1): array
    {
        $revision = ['id' => $number, 'pak_case_id' => 10, 'person_id' => 20, 'revision_number' => $number,
            'predecessor_revision_id' => $number === 1 ? null : $number - 1, 'revision_reason' => $number === 1 ? null : 'Historical rebuild',
            'captured_case_lock_version' => 2, 'snapshot_schema_version' => 1, 'ledger_contract_version' => 1,
            'created_by' => 30, 'created_at' => '2026-12-01 12:30:45'];
        $entry = ['id' => 100 + $number, 'pak_ledger_revision_id' => $number, 'component_type' => 'CONVERSION', 'pak_conversion_run_id' => 40,
            'source_revision_number' => 1, 'source_rule_set_id' => 50, 'source_dependency_fingerprint' => str_repeat('a', 64),
            'source_snapshot_fingerprint' => str_repeat('b', 64), 'source_snapshot_schema_version' => 1, 'source_calculation_contract_version' => 1,
            'source_rounding_profile' => 'PREVIEW_ONLY', 'source_rounding_version' => 1, 'amount_numerator' => '25', 'amount_denominator' => '6',
            'coverage_start' => '2026-01-01', 'coverage_end' => '2026-01-31', 'source_assessment_sequence' => 0,
            'source_assessment_fingerprint' => str_repeat('c', 64)];
        $source = ['id' => 40, 'pak_case_id' => 10, 'person_id' => 20, 'revision_number' => 1, 'pak_rule_set_id' => 50,
            'dependency_fingerprint' => str_repeat('a', 64), 'snapshot_fingerprint' => str_repeat('b', 64), 'snapshot_schema_version' => 1,
            'calculation_contract_version' => 1, 'rounding_profile' => 'PREVIEW_ONLY', 'rounding_version' => 1,
            'total_numerator' => '25', 'total_denominator' => '6', 'requested_start' => '2026-01-01', 'requested_end' => '2026-01-31'];
        $row = ['case_id' => 10, 'case_person_id' => 20, 'person_id' => 20, 'creator_id' => 30,
            'predecessor_id' => $number === 1 ? null : $number - 1, 'predecessor_case_id' => $number === 1 ? null : 10,
            'predecessor_number' => $number === 1 ? null : $number - 1, 'rule_id' => 50];
        foreach (['r_' => $revision, 'e_' => $entry, 's_' => $source] as $prefix => $values) {
            foreach ($values as $key => $value) {
                $row[$prefix.$key] = $value;
            }
        }

        return $row;
    }

    public static function corruptEvidence(): iterable
    {
        foreach (['person_id', 'creator_id', 'rule_id', 's_id'] as $key) {
            yield 'missing '.$key => [$key, null];
        }
        foreach (['case_id', 'case_person_id', 'r_pak_case_id', 'r_person_id', 'r_created_by', 'e_pak_ledger_revision_id',
            'e_pak_conversion_run_id', 'e_source_rule_set_id', 's_pak_case_id', 's_person_id', 's_pak_rule_set_id'] as $key) {
            yield 'ownership '.$key => [$key, 999];
        }
        foreach (['r_snapshot_schema_version', 'r_ledger_contract_version', 'e_source_snapshot_schema_version',
            'e_source_calculation_contract_version', 'e_source_rounding_version', 's_snapshot_schema_version',
            's_calculation_contract_version', 's_rounding_version', 's_revision_number'] as $key) {
            yield 'version '.$key => [$key, 2];
        }
        foreach (['r_id', 'e_id', 'e_source_revision_number', 'r_revision_number'] as $key) {
            yield 'invalid integer '.$key => [$key, '01'];
        }
        yield 'root number' => ['r_revision_number', 2];
        yield 'root predecessor' => ['r_predecessor_revision_id', 1];
        yield 'root reason' => ['r_revision_reason', 'not null'];
        yield 'negative captured version' => ['r_captured_case_lock_version', -1];
        yield 'version overflow' => ['r_captured_case_lock_version', '4294967296'];
        yield 'unsupported component' => ['e_component_type', 'BASIC'];
        yield 'negative assessment sequence' => ['e_source_assessment_sequence', -1];
        yield 'assessment overflow' => ['e_source_assessment_sequence', '9223372036854775808'];
        foreach (['e_source_dependency_fingerprint', 'e_source_snapshot_fingerprint', 'e_source_assessment_fingerprint'] as $key) {
            yield 'bad fingerprint '.$key => [$key, 'private invalid data'];
        }
        yield 'source fingerprint mismatch' => ['s_snapshot_fingerprint', str_repeat('d', 64)];
        yield 'source rounding mismatch' => ['s_rounding_profile', 'OTHER'];
        yield 'source amount mismatch' => ['s_total_numerator', '26'];
        yield 'source coverage mismatch' => ['s_requested_start', '2025-12-01'];
        yield 'invalid timestamp' => ['r_created_at', '2026-02-30 12:30:45'];
        yield 'invented zone' => ['r_created_at', '2026-12-01T12:30:45Z'];
    }

    #[DataProvider('corruptEvidence')]
    public function test_pure_integrity_rejects_corruption_without_constraint_bypasses(string $key, mixed $value): void
    {
        $row = array_replace($this->evidence(), [$key => $value]);
        $this->assertSame([], $this->captureReads(fn () => $this->assertIntegrity(fn () => (new LedgerHistoryIntegrity)->validate([$row], 10))));
    }

    public static function invalidExactPairs(): array
    {
        return [['01', '1'], ['2', '4'], ['0', '2'], ['1', '0'], ['-1', '1'], ['1.5', '1'],
            [null, null], [1, '1'], [str_repeat('9', 65536), '1'], ['1', str_repeat('9', 65536)]];
    }

    #[DataProvider('invalidExactPairs')]
    public function test_equal_but_noncanonical_or_oversized_saved_operands_are_rejected(mixed $n, mixed $d): void
    {
        $row = array_replace($this->evidence(), ['e_amount_numerator' => $n, 's_total_numerator' => $n,
            'e_amount_denominator' => $d, 's_total_denominator' => $d]);
        $this->assertIntegrity(fn () => (new LedgerHistoryIntegrity)->validate([$row], 10));
    }

    public function test_canonical_values_and_database_integer_strings_preserve_exact_dto_values(): void
    {
        foreach ([['0', '1'], ['25', '6'], [str_repeat('9', 65535), '1'], ['1', str_repeat('9', 65535)]] as [$n, $d]) {
            $row = array_replace($this->evidence(), ['e_amount_numerator' => $n, 's_total_numerator' => $n,
                'e_amount_denominator' => $d, 's_total_denominator' => $d]);
            $row = array_map(fn ($value) => is_int($value) ? (string) $value : $value, $row);
            $this->assertSame([], $this->captureReads(function () use ($row, $n, $d) {
                $detail = (new LedgerHistoryIntegrity)->validate([$row], 10)[0];
                $this->assertSame(1, $detail->id);
                $this->assertSame(10, $detail->pak_case_id);
                $this->assertSame($n, $detail->entry->amount->numerator);
                $this->assertSame($d, $detail->entry->amount->denominator);
            }));
        }
    }

    public function test_pure_join_grouping_rejects_conflicts_distinct_children_and_invalid_chains(): void
    {
        $validator = new LedgerHistoryIntegrity;
        $first = $this->evidence();
        $second = $this->evidence(2);
        $third = $this->evidence(3);
        $this->assertSame([2, 1], array_column($validator->validate([$second, $first, $first], 10), 'id'));
        $cases = [
            [$first, $third], // gap
            [$first, array_replace($second, ['r_revision_number' => 1])], // duplicate number
            [$first, array_replace($second, ['r_predecessor_revision_id' => null])], // disconnected
            [$first, array_replace($second, ['r_predecessor_revision_id' => 2])], // self/cycle
            [$first, array_replace($second, ['predecessor_id' => null])], // missing predecessor evidence
            [$first, array_replace($second, ['predecessor_case_id' => 999])], // cross-case
            [$first, $second, array_replace($third, ['r_predecessor_revision_id' => 1, 'predecessor_id' => 1, 'predecessor_number' => 1])], // branch
            [array_replace($first, ['r_predecessor_revision_id' => 2]), $second], // cycle through root
            [$first, array_replace($first, ['r_created_at' => '2026-12-01 12:30:46'])], // conflicting parent
            [$first, array_replace($first, ['s_total_numerator' => '99'])], // conflicting same entry
            [$first, array_replace($first, ['e_id' => 999])], // distinct second CONVERSION child
            [$first, array_replace($second, ['e_id' => 101])], // reused entry identity
            [$first, array_replace($second, ['e_amount_numerator' => '99', 's_total_numerator' => '99'])], // conflicting same source
        ];
        foreach ($cases as $rows) {
            $this->assertIntegrity(fn () => $validator->validate($rows, 10));
        }
        unset($first['rule_id']);
        $this->assertIntegrity(fn () => $validator->validate([$first], 10));
    }

    public function test_historical_reason_capacity_coverage_and_assessment_metadata(): void
    {
        $validator = new LedgerHistoryIntegrity;
        foreach (['Historical reason', str_repeat('a', 65535), str_repeat('é', 32767).'a'] as $reason) {
            $second = array_replace($this->evidence(2), ['r_revision_reason' => $reason,
                'e_source_assessment_sequence' => 987, 'e_source_assessment_fingerprint' => str_repeat('f', 64)]);
            $this->assertCount(2, $validator->validate([$this->evidence(), $second], 10));
        }
        foreach ([null, '', ' trim required ', str_repeat('a', 65536), str_repeat('é', 32768)] as $reason) {
            $this->assertIntegrity(fn () => $validator->validate([$this->evidence(), array_replace($this->evidence(2), ['r_revision_reason' => $reason])], 10));
        }
        foreach ([['2026-01-02', '2026-01-31'], ['2026-01-01', '2026-01-30'], ['2026-02-01', '2026-01-31'], ['2026-02-30', '2026-03-31']] as [$start, $end]) {
            $row = array_replace($this->evidence(), ['e_coverage_start' => $start, 's_requested_start' => $start,
                'e_coverage_end' => $end, 's_requested_end' => $end]);
            $this->assertIntegrity(fn () => $validator->validate([$row], 10));
        }
    }
}
