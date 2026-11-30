<?php

namespace Tests\Feature\Pak;

use App\Models\PakConversionRun;
use App\Models\PakCreditEntry;
use App\Models\PakLedgerRevision;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerSchemaTest extends TestCase
{
    use LedgerFixtures, RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertLedgerTestDatabaseIsDisposable();
    }

    private function violates(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected database constraint rejection.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->errorInfo[0]);
        }
    }

    public function test_exact_columns_nullability_types_scoped_indexes_and_restrict_foreign_keys(): void
    {
        $expected = [
            'pak_ledger_revisions' => ['id', 'pak_case_id', 'person_id', 'revision_number', 'predecessor_revision_id', 'revision_reason',
                'captured_case_lock_version', 'snapshot_schema_version', 'ledger_contract_version', 'created_by', 'created_at'],
            'pak_credit_entries' => ['id', 'pak_ledger_revision_id', 'component_type', 'pak_conversion_run_id', 'source_revision_number',
                'source_rule_set_id', 'source_dependency_fingerprint', 'source_snapshot_fingerprint', 'source_snapshot_schema_version',
                'source_calculation_contract_version', 'source_rounding_profile', 'source_rounding_version', 'amount_numerator', 'amount_denominator',
                'coverage_start', 'coverage_end', 'source_assessment_sequence', 'source_assessment_fingerprint'],
        ];
        $references = [
            'pak_ledger_revisions' => ['pak_case_id' => 'pak_cases', 'person_id' => 'people', 'predecessor_revision_id' => 'pak_ledger_revisions', 'created_by' => 'users'],
            'pak_credit_entries' => ['pak_ledger_revision_id' => 'pak_ledger_revisions', 'pak_conversion_run_id' => 'pak_conversion_runs', 'source_rule_set_id' => 'pak_rule_sets'],
        ];
        foreach ($expected as $table => $fields) {
            $this->assertEqualsCanonicalizing($fields, Schema::getColumnListing($table));
            foreach (Schema::getColumns($table) as $column) {
                $this->assertSame(in_array($column['name'], ['predecessor_revision_id', 'revision_reason'], true), $column['nullable'], $column['name']);
                if (str_starts_with($column['name'], 'amount_')) {
                    $this->assertSame('text', $column['type_name']);
                }
            }
            $foreignKeys = Schema::getForeignKeys($table);
            $this->assertCount(count($references[$table]), $foreignKeys);
            foreach ($foreignKeys as $fk) {
                $this->assertSame('restrict', strtolower($fk['on_delete']));
                $this->assertSame($references[$table][$fk['columns'][0]], $fk['foreign_table']);
                $this->assertSame(['id'], $fk['foreign_columns']);
            }
        }
        foreach ([['pak_ledger_revisions', 'plr_case_revision_uq', ['pak_case_id', 'revision_number']],
            ['pak_ledger_revisions', 'plr_predecessor_uq', ['predecessor_revision_id']],
            ['pak_credit_entries', 'pce_revision_component_uq', ['pak_ledger_revision_id', 'component_type']]] as [$table, $name, $fields]) {
            $index = collect(Schema::getIndexes($table))->firstWhere('name', $name);
            $this->assertTrue($index['unique']);
            $this->assertSame($fields, $index['columns']);
        }
        $entryUnique = collect(Schema::getIndexes('pak_credit_entries'))->filter(fn ($index) => $index['unique'] && ! $index['primary'])->values();
        $this->assertCount(1, $entryUnique);
        $runIndex = collect(Schema::getIndexes('pak_credit_entries'))->firstWhere('name', 'pce_run_idx');
        $this->assertFalse($runIndex['unique']);
        $this->assertSame(['pak_conversion_run_id'], $runIndex['columns']);
        foreach (['plr_person_idx', 'plr_creator_idx', 'plr_case_created_idx'] as $name) {
            $this->assertNotNull(collect(Schema::getIndexes('pak_ledger_revisions'))->firstWhere('name', $name));
        }
    }

    public function test_created_at_defaults_to_server_time_without_automatic_update(): void
    {
        $column = collect(Schema::getColumns('pak_ledger_revisions'))->firstWhere('name', 'created_at');
        $this->assertNotNull($column);
        $this->assertFalse($column['nullable']);
        $this->assertMatchesRegularExpression('/\ACURRENT_TIMESTAMP(?:\(\))?\z/i', $column['default'] ?? '');
        // SQLite maps Laravel timestamp to datetime; only MySQL/MariaDB proves TIMESTAMP and EXTRA.
        $this->assertSame(DB::getDriverName() === 'sqlite' ? 'datetime' : 'timestamp', $column['type_name']);
        if (DB::getDriverName() === 'mysql') {
            $metadata = DB::selectOne(
                'SELECT EXTRA AS extra FROM information_schema.COLUMNS '
                .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['pak_ledger_revisions', 'created_at'],
            );
            $this->assertNotNull($metadata);
            $this->assertStringNotContainsString('on update', strtolower($metadata->extra));
        }
    }

    public function test_raw_scoped_uniqueness_and_history_retention_without_model_guards(): void
    {
        $run = PakConversionRun::create($this->runData());
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $entry = PakCreditEntry::create($this->entryData($revision, $run));
        $rawRevision = $revision->getAttributes();
        $rawEntry = $entry->getAttributes();
        unset($rawRevision['id'], $rawEntry['id']);
        $this->violates(fn () => DB::table('pak_ledger_revisions')->insert($rawRevision));
        $this->violates(fn () => DB::table('pak_credit_entries')->insert($rawEntry));
        $successor = DB::table('pak_ledger_revisions')->insertGetId(array_replace($rawRevision, [
            'revision_number' => 2, 'predecessor_revision_id' => $revision->id, 'revision_reason' => 'Raw constraint fixture',
        ]));
        $this->violates(fn () => DB::table('pak_ledger_revisions')->insert(array_replace($rawRevision, [
            'revision_number' => 3, 'predecessor_revision_id' => $revision->id,
        ])));
        // No global source/hash uniqueness; semantic no-op rejection belongs to the future writer.
        DB::table('pak_credit_entries')->insert(array_replace($rawEntry, ['pak_ledger_revision_id' => $successor]));
        $this->assertDatabaseCount('pak_credit_entries', 2);
        foreach ([['pak_ledger_revisions', $revision->id], ['pak_conversion_runs', $run->id], ['pak_cases', $run->pak_case_id],
            ['people', $run->person_id], ['users', $run->created_by], ['pak_rule_sets', $run->pak_rule_set_id]] as [$table, $id]) {
            $this->violates(fn () => DB::table($table)->where('id', $id)->delete());
        }
        $other = PakConversionRun::create($this->runData());
        PakLedgerRevision::create($this->revisionData($other));
        $this->assertDatabaseCount('pak_ledger_revisions', 3); // Multiple NULL predecessors across cases.
    }

    public function test_raw_fk_and_not_null_constraints_are_not_model_validation(): void
    {
        $run = PakConversionRun::create($this->runData());
        $revision = PakLedgerRevision::create($this->revisionData($run));
        $rawRevision = $revision->getAttributes();
        unset($rawRevision['id']);
        $rawRevision['revision_number'] = 2;
        foreach (['pak_case_id', 'person_id', 'predecessor_revision_id', 'created_by'] as $field) {
            $this->violates(fn () => DB::table('pak_ledger_revisions')->insert(array_replace($rawRevision, [$field => 999999])));
        }
        foreach (array_diff(array_keys($rawRevision), ['predecessor_revision_id', 'revision_reason']) as $field) {
            $nullInput = array_replace($rawRevision, [$field => null]);
            if ($field === 'created_at' && DB::getDriverName() === 'mysql'
                && (int) DB::selectOne('SELECT @@GLOBAL.explicit_defaults_for_timestamp AS enabled')->enabled === 0) {
                // Legacy TIMESTAMP NULL input means server time, not a stored NULL or an ON UPDATE clause.
                $before = DB::selectOne('SELECT CURRENT_TIMESTAMP AS server_now')->server_now;
                $id = DB::table('pak_ledger_revisions')->insertGetId($nullInput);
                $after = DB::selectOne('SELECT CURRENT_TIMESTAMP AS server_now')->server_now;
                $stored = DB::table('pak_ledger_revisions')->where('id', $id)->value('created_at');
                $this->assertNotNull($stored);
                $this->assertGreaterThanOrEqual($before, $stored);
                $this->assertLessThanOrEqual($after, $stored);
            } else {
                $this->violates(fn () => DB::table('pak_ledger_revisions')->insert($nullInput));
            }
        }
        $rawEntry = $this->entryData($revision, $run);
        foreach (['pak_ledger_revision_id', 'pak_conversion_run_id', 'source_rule_set_id'] as $field) {
            $this->violates(fn () => DB::table('pak_credit_entries')->insert(array_replace($rawEntry, [$field => 999999])));
        }
        foreach (array_keys($rawEntry) as $field) {
            $this->violates(fn () => DB::table('pak_credit_entries')->insert(array_replace($rawEntry, [$field => null])));
        }
        // DB does not assert CONVERSION or canonical arithmetic; those are model/service guards.
        DB::table('pak_credit_entries')->insert(array_replace($rawEntry, ['amount_numerator' => '2', 'amount_denominator' => '4']));
        DB::table('pak_credit_entries')->insert(array_replace($rawEntry, ['component_type' => 'UNSUPPORTED_TEST']));
        $this->assertDatabaseCount('pak_credit_entries', 2);
    }

    public function test_additive_upgrade_and_reverse_rollback_preserve_existing_sources_without_backfill(): void
    {
        $run = PakConversionRun::create($this->runData());
        $beforeRun = $this->persistedLedgerTestSnapshot($run);
        $beforeCase = $this->persistedLedgerTestSnapshot($run->pakCase);
        $paths = [database_path('migrations/2026_11_29_000100_create_pak_ledger_revisions.php'),
            database_path('migrations/2026_11_29_000200_create_pak_credit_entries.php')];
        foreach (array_reverse($paths) as $path) {
            (require $path)->down();
        }
        $this->assertFalse(Schema::hasTable('pak_ledger_revisions'));
        $this->assertFalse(Schema::hasTable('pak_credit_entries'));
        foreach ($paths as $path) {
            (require $path)->up();
        }
        $this->assertSame($beforeRun, $this->persistedLedgerTestSnapshot($run));
        $this->assertSame($beforeCase, $this->persistedLedgerTestSnapshot($run->pakCase));
        $this->assertDatabaseCount('pak_ledger_revisions', 0);
        $this->assertDatabaseCount('pak_credit_entries', 0);
    }
}
