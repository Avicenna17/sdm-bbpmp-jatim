<?php

namespace Tests\Feature\Pak;

use App\Domain\Pak\DTOs\ConversionPreviewRequest;
use App\Domain\Pak\DTOs\ConversionSaveRequest;
use App\Domain\Pak\DTOs\ConversionReplaceRequest;
use App\Domain\Pak\DTOs\LedgerPostingPreparationRequest as Request;
use App\Domain\Pak\DTOs\LedgerPostingPreparationResult;
use App\Domain\Pak\Services\ConversionService;
use App\Domain\Pak\Services\ConversionAssessmentBuilder;
use App\Domain\Pak\Services\ConversionOrchestrator;
use App\Domain\Pak\Services\ConversionPreviewDependencies;
use App\Domain\Pak\Services\LedgerPreparationDependencies;
use App\Domain\Pak\Services\LedgerPostingPreparationService;
use App\Domain\Pak\Services\RuleResolver;
use App\Domain\Pak\Rules\LedgerSourceIntegrityEvaluator;
use App\Domain\Pak\Exceptions\ConversionRuleException;
use App\Models\AkCoefficientRule;
use App\Models\EmployeePositionHistory;
use App\Models\FunctionalCategory;
use App\Models\FunctionalLevel;
use App\Models\FunctionalPosition;
use App\Models\FunctionalPositionLevel;
use App\Models\PakCase;
use App\Models\PakConversionRun;
use App\Models\PakLedgerRevision;
use App\Models\PakCreditEntry;
use App\Models\PakRuleSet;
use App\Models\PerformanceEvaluation;
use App\Models\PerformancePredicateRule;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerPostingPreparationTest extends TestCase
{
    use LedgerFixtures;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        // This focused execution is authorized for isolated SQLite only. MariaDB gate is separate.
        $connection = DB::connection();
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || $connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== ':memory:'
            || filled($connection->getConfig('url')) || app()->configurationIsCached()) {
            throw new \RuntimeException('ISOLATED_SQLITE_REQUIRED');
        }
        $this->assertLedgerTestDatabaseIsDisposable();
        $databases = $connection->select('PRAGMA database_list');
        foreach ($databases as $database) {
            $this->assertSame('', $database->file);
        }
        $this->artisan('migrate:fresh', ['--force' => true]);
        RefreshDatabaseState::$migrated = false;
        $this->actor = User::factory()->create(['is_active' => true]);
        foreach (array_unique(['pak.access', 'pak.ledger.view', 'pak.conversion.save', 'pak.conversion.replace', ...ConversionService::PERMISSIONS]) as $permission) {
            Permission::findOrCreate($permission, 'web');
            $this->actor->givePermissionTo($permission);
        }
    }

    /** Synthetic integration data only; no real employee/document/source identity. */
    private function fixture(int $months = 1, bool $varyKeys = false): array
    {
        $person = Person::factory()->create();
        $suffix = (string) $person->id;
        $category = FunctionalCategory::create(['code' => 'C'.$suffix, 'name' => 'Fixture']);
        $position = FunctionalPosition::create(['code' => 'P'.$suffix, 'name' => 'Fixture']);
        $rule = PakRuleSet::create(['code' => 'R'.$suffix, 'version' => '1', 'name' => 'Fixture',
            'valid_from' => '2023-01-01', 'valid_until' => '2026-12-31', 'created_by' => $this->actor->id, 'updated_by' => $this->actor->id]);
        $case = PakCase::create(['person_id' => $person->id, 'pak_rule_set_id' => $rule->id, 'purpose_type' => 'KP',
            'period_start' => '2023-01-01', 'period_end' => '2026-12-31', 'employee_data_as_of' => '2026-01-01',
            'created_by' => $this->actor->id, 'updated_by' => $this->actor->id]);
        $levels = [];
        // Distinct, nonoverlapping quarterly sources make multi-key fixtures
        // comparable (the old fixture created several ANNUAL records per year).
        $segments = $varyKeys ? (int) ceil($months / 3) : 1;
        for ($i = 0; $i < $segments; $i++) {
            $date = (new \DateTimeImmutable('2023-01-01'))->modify('+'.($i * 3).' months');
            $level = FunctionalLevel::create(['functional_category_id' => $category->id, 'code' => 'L'.$suffix.'_'.$i, 'name' => 'Fixture']);
            $levels[] = $level->id;
            FunctionalPositionLevel::create(['functional_position_id' => $position->id, 'functional_level_id' => $level->id]);
            PerformancePredicateRule::create(['pak_rule_set_id' => $rule->id, 'predicate_code' => 'P'.$i,
                'predicate_name' => 'Fixture', 'predicate_factor' => '1']);
            AkCoefficientRule::create(['pak_rule_set_id' => $rule->id, 'functional_level_id' => $level->id, 'annual_coefficient' => '25']);
            $history = EmployeePositionHistory::create(['person_id' => $person->id, 'position_name' => 'Fixture', 'position_type' => 'JF',
                'functional_position_id' => $position->id, 'functional_level_id' => $level->id, 'tmt_start' => $date->format('Y-m-d'),
                'tmt_end' => $varyKeys ? $date->modify('+2 months')->format('Y-m-t') : null,
                'sk_number' => 'FIXTURE-'.$i, 'sk_date' => '2022-12-01',
                'source' => 'FIXTURE', 'source_ref' => 'Fixture reference', 'verified_by' => $this->actor->id,
                'verified_at' => now(), 'created_by' => $this->actor->id]);
            if ($varyKeys) {
                $quarter = (int) ceil((int) $date->format('n') / 3);
                $configs = [[(int) $date->format('Y'), 'Q'.$quarter,
                    $date->format('Y-m-d'), $date->modify('+2 months')->format('Y-m-t')]];
            } else {
                $configs = array_map(fn ($year) => [$year, 'ANNUAL', $year.'-01-01', $year.'-12-31'], [2023, 2024, 2025, 2026]);
            }
            foreach ($configs as [$year, $type, $coverageStart, $coverageEnd]) {
                $hash = hash('sha256', 'fixture-'.$suffix.'-'.$i.'-'.$year.'-'.$type);
                PerformanceEvaluation::create(['person_id' => $person->id, 'created_by' => $this->actor->id,
                    'performance_year' => $year, 'evaluation_type' => $type, 'source_kind' => 'OFFICIAL',
                    'source_reference' => 'Fixture-'.$hash, 'source_record_identifier' => 'Fixture-'.$hash,
                    'predicate_code' => 'P'.$i, 'predicate_label_original' => 'Fixture',
                    'coverage_start' => $coverageStart, 'coverage_end' => $coverageEnd,
                    'source_identity_fingerprint' => $hash, 'content_fingerprint' => $hash,
                    'current_source_identity_fingerprint' => $hash,
                    'employee_position_history_id' => $varyKeys ? $history->id : null]);
            }
        }
        DB::table('pak_rule_sets')->where('id', $rule->id)->update(['first_used_at' => '2026-01-01 00:00:00']);
        $end = (new \DateTimeImmutable('2023-01-01'))->modify('+'.($months - 1).' months')->format('Y-m-t');

        return [$case->fresh(), $rule->fresh(), $end, $levels];
    }

    private function save(PakCase $case, string $end, string $start = '2023-01-01'): PakConversionRun
    {
        $service = app(ConversionService::class);
        $preview = $service->preview($this->actor, new ConversionPreviewRequest($case->id, $start, $end));

        return $service->saveInitial($this->actor, ConversionSaveRequest::from(['pak_case_id' => $case->id,
            'requested_start' => $start, 'requested_end' => $end, 'expected_case_lock_version' => $preview->expected_case_version,
            'expected_dependency_fingerprint' => $preview->dependency_fingerprint, 'expected_snapshot_fingerprint' => $preview->snapshot_fingerprint]));
    }

    private function prepare(PakConversionRun $run): LedgerPostingPreparationResult
    {
        return app(LedgerPostingPreparationService::class)->prepare($this->actor,
            Request::from(['pak_case_id' => $run->pak_case_id, 'source_run_id' => $run->id]));
    }

    private function state(): array
    {
        $state = [];
        foreach (['pak_cases', 'pak_rule_sets', 'pak_conversion_runs', 'pak_conversion_periods', 'pak_ledger_revisions',
            'pak_credit_entries', 'pak_events', 'performance_evaluations', 'employee_position_histories'] as $table) {
            $state[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $state;
    }

    private function clean(): void
    {
        $this->assertSame(0, DB::transactionLevel());
        $this->assertFalse(DB::connection()->getPdo()->inTransaction());
    }

    private function integrity(callable $call, string $field = 'source'): void
    {
        try {
            $call();
            $this->fail('Corruption accepted.');
        } catch (ValidationException $error) {
            $this->assertSame([$field => [$field === 'source' ? 'LEDGER_SOURCE_INTEGRITY_FAILURE' : 'LEDGER_INTEGRITY_FAILURE']], $error->errors());
        }
        $this->clean();
    }

    public function test_strict_request_and_readonly_result_contract(): void
    {
        $valid = ['pak_case_id' => 1, 'source_run_id' => 2];
        $this->assertSame($valid, get_object_vars(Request::from($valid)));
        $invalid = [[], ['pak_case_id' => 1], ['source_run_id' => 2], $valid + ['amount' => '1']];
        foreach (array_keys($valid) as $field) {
            foreach ([null, '1', 1.0, false, 0, -1, [], '9223372036854775808'] as $value) {
                $invalid[] = array_replace($valid, [$field => $value]);
            }
        }
        foreach ($invalid as $input) {
            try {
                Request::from($input);
                $this->fail('Invalid request accepted.');
            } catch (ValidationException $error) {
                $this->assertSame(['request'], array_keys($error->errors()));
            }
        }
        $this->assertTrue((new \ReflectionClass(Request::class))->isReadOnly());
        $this->assertTrue((new \ReflectionClass(LedgerPostingPreparationResult::class))->isReadOnly());
    }

    public static function missingPermissions(): array
    {
        return array_map(fn ($p) => [$p], array_unique(['pak.access', 'pak.ledger.view', ...ConversionService::PERMISSIONS, 'inactive']));
    }

    #[DataProvider('missingPermissions')]
    public function test_authorization_precedes_target_reads(string $permission): void
    {
        $this->actor->load(['permissions', 'roles.permissions']);
        $permission === 'inactive' ? User::whereKey($this->actor->id)->update(['is_active' => false]) : $this->actor->fresh()->revokePermissionTo($permission);
        DB::enableQueryLog();
        try {
            app(LedgerPostingPreparationService::class)->prepare($this->actor, Request::from(['pak_case_id' => PHP_INT_MAX, 'source_run_id' => PHP_INT_MAX]));
            $this->fail('Authorization bypass.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        } finally {
            foreach (DB::getQueryLog() as $query) {
                $this->assertStringNotContainsString('pak_cases', $query['query']);
                $this->assertStringNotContainsString('pak_conversion_runs', $query['query']);
            }
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->clean();
    }

    public function test_missing_and_foreign_targets_have_identical_safe_404(): void
    {
        [$case, , $end] = $this->fixture();
        $run = $this->save($case, $end);
        [$other] = $this->fixture();
        foreach ([[$case->id, PHP_INT_MAX], [$other->id, $run->id], [PHP_INT_MAX, $run->id]] as [$caseId, $runId]) {
            try {
                app(LedgerPostingPreparationService::class)->prepare($this->actor, Request::from(['pak_case_id' => $caseId, 'source_run_id' => $runId]));
                $this->fail('Invalid target accepted.');
            } catch (HttpException $error) {
                $this->assertSame(404, $error->getStatusCode());
                $this->assertSame('LEDGER_TARGET_NOT_FOUND', $error->getMessage());
            }
            $this->clean();
        }
    }

    public function test_empty_history_exact_candidate_privacy_and_noop(): void
    {
        [$case, , $end] = $this->fixture(2);
        $run = $this->save($case, $end);
        $before = $this->state();
        $result = $this->prepare($run);
        $this->assertSame($before, $this->state());
        $this->assertTrue($result->allowed_initial);
        $this->assertFalse($result->allowed_rebuild);
        $this->assertNull($result->ledger_leaf_id);
        $this->assertSame(0, $result->ledger_leaf_revision_number);
        $this->assertSame('25', $result->candidate_amount->numerator);
        $this->assertSame('6', $result->candidate_amount->denominator);
        $this->assertSame('UNCHANGED', $result->source_comparison);
        $this->assertSame([], $result->issue_codes);
        $this->assertCount(20, get_object_vars($result));
        $this->assertSame(['component_type', 'pak_case_id', 'person_id', 'pak_conversion_run_id', 'source_revision_number', 'source_rule_set_id',
            'source_dependency_fingerprint', 'source_snapshot_fingerprint', 'source_snapshot_schema_version', 'source_calculation_contract_version',
            'source_rounding_profile', 'source_rounding_version', 'coverage_start', 'coverage_end', 'amount_numerator', 'amount_denominator'], array_keys($result->candidate_semantic_tuple));
        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach (['source_snapshot', 'position_snapshot', 'dependency_manifest', 'canonical_name', 'source_reference', 'created_by'] as $private) {
            $this->assertStringNotContainsString('"'.$private.'":', $json);
        }
        // Internal tuple DOES retain person ID/fingerprints: a future presenter must redact explicitly.
        $this->assertStringContainsString('"person_id":', $json);
        $revision = PakLedgerRevision::create($this->revisionData($run));
        PakCreditEntry::create($this->entryData($revision, $run));
        $result = $this->prepare($run);
        $this->assertFalse($result->allowed_initial);
        $this->assertFalse($result->allowed_rebuild);
        $this->assertSame(['SEMANTIC_NOOP'], $result->issue_codes);
        $this->assertSame($revision->id, $result->ledger_leaf_id);
        $this->clean();
    }

    public function test_corruption_anywhere_in_ledger_rejects_and_unrelated_case_is_isolated(): void
    {
        [$case, , $end] = $this->fixture();
        $run = $this->save($case, $end);
        [$other, , $otherEnd] = $this->fixture();
        $otherRun = $this->save($other, $otherEnd);
        PakLedgerRevision::create($this->revisionData($otherRun)); // absent child, with all FK constraints enabled
        $this->assertTrue($this->prepare($run)->allowed_initial);
        $first = PakLedgerRevision::create($this->revisionData($run));
        PakCreditEntry::create($this->entryData($first, $run));
        PakLedgerRevision::create($this->revisionData($run, ['revision_number' => 2, 'predecessor_revision_id' => $first->id, 'revision_reason' => 'Fixture']));
        $this->integrity(fn () => $this->prepare($run), 'ledger');
    }

    public static function tampering(): array
    {
        return [['total'], ['period amount'], ['period snapshot'], ['period trace'], ['missing period'], ['fingerprint'], ['manifest'],
            ['version'], ['lifecycle'], ['review metadata']];
    }

    #[DataProvider('tampering')]
    public function test_saved_corruption_fails_closed_even_when_dependencies_changed(string $kind): void
    {
        [$case, , $end] = $this->fixture();
        $run = $this->save($case, $end);
        $table = in_array($kind, ['period amount', 'period snapshot', 'period trace', 'missing period'], true) ? 'pak_conversion_periods' : 'pak_conversion_runs';
        $query = DB::table($table)->where($table === 'pak_conversion_runs' ? 'id' : 'pak_conversion_run_id', $run->id);
        if ($kind === 'missing period') {
            $query->delete();
        } else {
            $query->update(match ($kind) {
                'total' => ['total_numerator' => '99'], 'period amount' => ['result_numerator' => '99'],
                'period snapshot' => ['source_snapshot' => json_encode(['evaluation_id' => 999])],
                'period trace' => ['calculation_trace' => '{}'], 'fingerprint' => ['snapshot_fingerprint' => str_repeat('a', 64)],
                'manifest' => ['dependency_manifest' => '{}'], 'version' => ['snapshot_schema_version' => 2],
                'lifecycle' => ['active_case_id' => null], 'review metadata' => ['review_assessment' => '{}'],
            });
        }
        DB::table('pak_cases')->where('id', $case->id)->update(['purpose_type' => 'KJ']);
        $before = $this->state();
        $this->integrity(fn () => $this->prepare($run));
        $this->assertSame($before, $this->state());
    }

    public function test_valid_diagnostic_review_changed_and_recognized_unassessable(): void
    {
        [$case, $rule, $end] = $this->fixture();
        $diagnostic = $this->save($case, $end, '2023-01-02');
        $result = $this->prepare($diagnostic);
        $this->assertSame('UNCHANGED', $result->source_comparison);
        $this->assertSame(['SOURCE_REQUIRES_REVIEW'], $result->issue_codes);
        $this->assertNull($result->candidate_amount);
        $this->assertNull($result->candidate_semantic_tuple);
        $this->assertFalse($result->allowed_initial);
        [$case, $rule, $end] = $this->fixture();
        $run = $this->save($case, $end);
        DB::table('pak_cases')->where('id', $case->id)->update(['purpose_type' => 'KJ']);
        $this->assertSame(['SOURCE_CHANGED'], $this->prepare($run)->issue_codes);
        DB::table('pak_rule_sets')->where('id', $rule->id)->update(['status' => 'RETIRED']);
        $this->assertSame(['SOURCE_UNASSESSABLE'], $this->prepare($run)->issue_codes);
        DB::table('pak_cases')->where('id', $case->id)->update(['pak_rule_set_id' => null]);
        $this->assertSame(['SOURCE_UNASSESSABLE'], $this->prepare($run)->issue_codes);
        $this->clean();
    }

    /** Valid review data with a partially populated line is the control fixture. */
    private function diagnosticWithEvidence(): array
    {
        [$case, $rule, $end] = $this->fixture();
        // Keep the saved source; make only its predicate rule unresolvable.
        DB::table('performance_predicate_rules')->where('pak_rule_set_id', $rule->id)
            ->where('predicate_code', 'P0')->update(['predicate_code' => 'UNUSED_FIXTURE']);
        $run = $this->save($case, $end);
        $this->assertSame('REQUIRES_REVIEW', $run->status->value);
        $period = DB::table('pak_conversion_periods')->where('pak_conversion_run_id', $run->id)->first();
        $this->assertNotNull($period);
        $this->assertNull($period->result_numerator);
        $this->assertNotNull($period->source_snapshot);
        $this->assertNotNull($period->position_snapshot);

        return [$case, $run, $period];
    }

    public function test_valid_diagnostic_partial_evidence_is_ineligible_not_corruption(): void
    {
        [, $run] = $this->diagnosticWithEvidence();
        $result = $this->prepare($run);
        $this->assertContains('SOURCE_REQUIRES_REVIEW', $result->issue_codes);
        $this->assertNull($result->candidate_amount);
        $this->assertFalse($result->allowed_initial);
        $this->assertFalse($result->allowed_rebuild);
        $this->clean();
    }

    public static function diagnosticTampering(): array
    {
        return [['source_snapshot', 'person_id'], ['position_snapshot', 'person_id'],
            ['rule_snapshot', 'predicate'], ['calculation_trace', 'source_reason']];
    }

    #[DataProvider('diagnosticTampering')]
    public function test_diagnostic_snapshot_tampering_fails_closed(string $column, string $field): void
    {
        [, $run, $period] = $this->diagnosticWithEvidence();
        $json = $period->{$column};
        $payload = $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($payload);
        $payload[$field] = $field === 'predicate' ? ['childRuleId' => PHP_INT_MAX] : 'TAMPERED';
        DB::table('pak_conversion_periods')->where('id', $period->id)
            ->update([$column => json_encode($payload, JSON_THROW_ON_ERROR)]);
        $this->integrity(fn () => $this->prepare($run));
    }

    public function test_source_position_fk_mismatch_is_integrity_even_when_case_changed(): void
    {
        [$case, , $end] = $this->fixture(1, true);
        $run = $this->save($case, $end);
        $period = DB::table('pak_conversion_periods')->where('pak_conversion_run_id', $run->id)->first();
        $this->assertNotNull($period->source_position_history_id);
        $sourceHistory = EmployeePositionHistory::findOrFail($period->source_position_history_id);
        $other = $sourceHistory->replicate();
        $other->tmt_start = '2025-01-01';
        $other->tmt_end = null;
        $other->sk_number = 'FIXTURE-OTHER-HISTORY';
        $other->save();
        DB::table('pak_conversion_periods')->where('id', $period->id)
            ->update(['source_position_history_id' => $other->id]);
        DB::table('pak_cases')->where('id', $case->id)->update(['purpose_type' => 'KJ']);
        $this->integrity(fn () => $this->prepare($run));
    }

    public function test_case_lifecycle_draft_finalized_and_unknown_status(): void
    {
        [$case, , $end] = $this->fixture();
        $run = $this->save($case, $end);
        $this->assertTrue($this->prepare($run)->allowed_initial);
        DB::table('pak_cases')->where('id', $case->id)->update([
            'status' => 'FINALIZED', 'finalized_at' => '2026-01-01 12:00:00',
        ]);
        $finalized = $this->prepare($run);
        $this->assertContains('CASE_NOT_DRAFT', $finalized->issue_codes);
        $this->assertContains('CASE_FINALIZED', $finalized->issue_codes);
        $this->assertFalse($finalized->allowed_initial);
        DB::table('pak_cases')->where('id', $case->id)->update([
            'status' => 'DRAFT', 'finalized_at' => '2026-01-01 12:00:00',
        ]);
        $marked = $this->prepare($run);
        $this->assertContains('CASE_FINALIZED', $marked->issue_codes);
        $this->assertFalse($marked->allowed_initial);
        DB::table('pak_cases')->where('id', $case->id)->update([
            'status' => 'INVALID_STATUS', 'finalized_at' => null,
        ]);
        $this->integrity(fn () => $this->prepare($run));
    }

    public function test_same_amount_new_provenance_is_rebuild_and_old_superseded_stays_exact_target(): void
    {
        [$case, , $end] = $this->fixture();
        $run = $this->save($case, $end);
        $revision = PakLedgerRevision::create($this->revisionData($run));
        PakCreditEntry::create($this->entryData($revision, $run));
        DB::table('performance_evaluations')->where('person_id', $case->person_id)->update(['content_fingerprint' => str_repeat('e', 64)]);
        $preview = app(ConversionService::class)->preview($this->actor, new ConversionPreviewRequest($case->id, '2023-01-01', $end));
        $next = app(ConversionService::class)->replace($this->actor, ConversionReplaceRequest::from([
            'pak_case_id' => $case->id, 'expected_predecessor_run_id' => $run->id, 'requested_start' => '2023-01-01', 'requested_end' => $end,
            'expected_case_lock_version' => $preview->expected_case_version, 'expected_dependency_fingerprint' => $preview->dependency_fingerprint,
            'expected_snapshot_fingerprint' => $preview->snapshot_fingerprint, 'revision_reason' => 'Fixture provenance change']));
        $this->assertSame($run->total_numerator, $next->total_numerator);
        $this->assertTrue($this->prepare($next)->allowed_rebuild);
        $old = $this->prepare($run);
        $this->assertSame($run->id, $old->source_run_id);
        $this->assertContains('SOURCE_SUPERSEDED', $old->issue_codes);
        $this->assertContains('SOURCE_NOT_ACTIVE', $old->issue_codes);
        $this->assertNull($old->candidate_amount);
        $this->assertFalse($old->allowed_rebuild);
    }

    public function test_outer_laravel_and_raw_pdo_transactions_are_preserved_before_authorization(): void
    {
        $request = Request::from(['pak_case_id' => PHP_INT_MAX, 'source_run_id' => PHP_INT_MAX]);
        $this->actor->revokePermissionTo('pak.ledger.view');
        foreach ([false, true] as $raw) {
            $raw ? DB::connection()->getPdo()->beginTransaction() : DB::beginTransaction();
            try {
                app(LedgerPostingPreparationService::class)->prepare($this->actor, $request);
                $this->fail('Outer transaction accepted.');
            } catch (\LogicException $error) {
                $this->assertSame('LEDGER_PREPARATION_REQUIRES_TOP_LEVEL', $error->getMessage());
                $this->assertSame($raw ? 0 : 1, DB::transactionLevel());
                $this->assertTrue(DB::connection()->getPdo()->inTransaction());
            } finally {
                $raw ? DB::connection()->getPdo()->rollBack() : DB::rollBack();
            }
        }
    }

    public function test_owned_snapshot_has_no_writes_locks_or_audit_and_one_begin(): void
    {
        [$case, , $end] = $this->fixture(6);
        $run = $this->save($case, $end);
        $before = $this->state();
        $connection = DB::connection();
        $grammar = $connection->getQueryGrammar();
        $spy = new class($connection) extends SQLiteGrammar {
            public array $locks = [];
            public function compileSelect(Builder $query) { if ($query->lock !== null) { $this->locks[] = $query->lock; } return parent::compileSelect($query); }
        };
        $connection->setQueryGrammar($spy);
        $begins = 0;
        $observing = true;
        $connection->beforeStartingTransaction(function () use (&$begins, &$observing) { if ($observing) { $begins++; } });
        DB::enableQueryLog();
        try {
            $this->prepare($run);
        } finally {
            $observing = false;
            $connection->setQueryGrammar($grammar);
            foreach (DB::getQueryLog() as $query) {
                $this->assertMatchesRegularExpression('/\Aselect\s/i', $query['query']);
                $this->assertDoesNotMatchRegularExpression('/\b(for update|lock in share mode)\b/i', $query['query']);
            }
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame(1, $begins);
        $this->assertSame([], $spy->locks);
        $this->assertSame($before, $this->state());
        $this->clean();
    }

    public static function faults(): array { return [['begin'], ['query'], ['commit']]; }

    #[DataProvider('faults')]
    public function test_owned_failure_cleanup_is_sanitized_and_not_retried(string $kind): void
    {
        [$case, , $end] = $this->fixture();
        $run = $this->save($case, $end);
        $before = $this->state();
        $armed = true;
        $throws = 0;
        $fail = function () use (&$armed, &$throws) { if ($armed) { $armed = false; $throws++; throw new \RuntimeException('Private fixture failure'); } };
        if ($kind === 'begin') {
            DB::connection()->beforeStartingTransaction($fail);
        } elseif ($kind === 'commit') {
            Event::listen(TransactionCommitted::class, $fail);
        } else {
            DB::connection()->beforeExecuting(function ($sql) use ($fail) { if (str_contains($sql, 'pak_conversion_periods')) { $fail(); } });
        }
        try {
            $this->prepare($run);
            $this->fail('Injected failure ignored.');
        } catch (\RuntimeException $error) {
            $this->assertSame($kind === 'commit' ? 'LEDGER_PREPARATION_COMMIT_OUTCOME_UNCERTAIN' : 'LEDGER_PREPARATION_TECHNICAL_FAILURE', $error->getMessage());
            $this->assertNull($error->getPrevious());
        } finally { $armed = false; }
        $this->assertSame(1, $throws);
        $this->clean();
        $this->assertSame($before, $this->state());
    }

    public function test_rule_lookup_parity_and_duplicate_witnesses_without_changing_main_constraints(): void
    {
        [$case, $rule, , $levels] = $this->fixture();
        DB::beginTransaction();
        try {
            $existing = new ConversionPreviewDependencies;
            $reader = new LedgerPreparationDependencies;
            foreach ([[$rule->id, 'P0'], [$rule->id, 'missing'], [PHP_INT_MAX, 'P0']] as [$id, $code]) {
                $this->assertSame($existing->predicateRules($id, $code)->map->getRawOriginal()->all(), $reader->predicateRules($id, $code)->map->getRawOriginal()->all());
            }
            foreach ([[$rule->id, $levels[0]], [$rule->id, PHP_INT_MAX], [PHP_INT_MAX, $levels[0]]] as [$id, $level]) {
                $this->assertSame($existing->coefficientRules($id, $level)->map->getRawOriginal()->all(), $reader->coefficientRules($id, $level)->map->getRawOriginal()->all());
            }
            foreach (['performance_predicate_rules' => 'predicate', 'ak_coefficient_rules' => 'coefficient'] as $table => $kind) {
                // SQLite connection-local shadow fixture: main FK/UNIQUE constraints stay intact.
                DB::statement('CREATE TEMP TABLE '.$table.' AS SELECT * FROM main.'.$table);
                try {
                    $row = (array) DB::table($table)->first();
                    $row['id'] += 1000;
                    DB::table($table)->insert($row);
                    $reader = new LedgerPreparationDependencies;
                    foreach ([$existing, $reader] as $dependency) {
                        $rows = $kind === 'predicate' ? $dependency->predicateRules($rule->id, 'P0') : $dependency->coefficientRules($rule->id, $levels[0]);
                        $this->assertCount(2, $rows);
                        try {
                            $kind === 'predicate' ? app(RuleResolver::class)->resolvePredicate($rule->id, 'P0', $dependency)
                                : app(RuleResolver::class)->resolveCoefficient($rule->id, $levels[0], $dependency);
                            $this->fail('Duplicate hidden.');
                        } catch (ConversionRuleException $error) {
                            $this->assertSame('RULE_INTEGRITY_ERROR', $error->issue_code);
                        }
                    }
                } finally { DB::statement('DROP TABLE temp.'.$table); }
                $this->assertCount(1, DB::table($table)->get());
            }
        } finally { DB::rollBack(); }
    }

    public function test_candidate_a_parity_and_measured_rule_query_scaling(): void
    {
        $helperCounts = [];
        foreach ([1, 6, 12, 24] as $months) {
            [$case, , $end] = $this->fixture($months, true);
            $run = $this->save($case, $end);
            $results = [];
            foreach (['existing' => new ConversionPreviewDependencies, 'bounded' => new LedgerPreparationDependencies] as $name => $reader) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $started = hrtime(true);
                DB::beginTransaction();
                try {
                    $assessment = app(ConversionAssessmentBuilder::class)->build($case->fresh(), $run, $reader);
                    $preview = app(ConversionOrchestrator::class)->build(new ConversionPreviewRequest($case->id, '2023-01-01', $end), $reader);
                    $this->assertSame('UNCHANGED', $assessment->comparison);
                    $this->assertSame($assessment->current_snapshot_fingerprint, $preview->snapshot_fingerprint);
                    $results[$name] = [$preview->snapshot_fingerprint, $preview->dependency_fingerprint, (string) $preview->exact_total, $preview->issues];
                } finally { DB::rollBack(); }
                $elapsed = (hrtime(true) - $started) / 1e6;
                $queries = DB::getQueryLog();
                DB::disableQueryLog();
                DB::flushQueryLog();
                $selects = array_filter($queries, fn ($q) => preg_match('/\A\s*(select|with)\b/i', $q['query']));
                $ruleQueries = array_filter($selects, fn ($q) => preg_match('/\b(pak_rule_sets|performance_predicate_rules|ak_coefficient_rules)\b/i', $q['query']));
                if ($name === 'bounded') { $helperCounts[] = count($ruleQueries); }
                fwrite(STDOUT, 'LEDGER_2C_A01_COST '.json_encode(['engine' => 'sqlite', 'months' => $months, 'keys' => (int) ceil($months / 3),
                    'reader' => $name, 'rule_selects' => count($ruleQueries), 'total_selects' => count($selects), 'elapsed_ms' => round($elapsed, 3)]).PHP_EOL);
            }
            $this->assertSame($results['existing'], $results['bounded']);
            // Measure the actual public preparation call, not only its two builders.
            DB::flushQueryLog();
            DB::enableQueryLog();
            $started = hrtime(true);
            try {
                $this->assertTrue($this->prepare($run)->allowed_initial);
            } finally {
                $elapsed = (hrtime(true) - $started) / 1e6;
                $queries = DB::getQueryLog();
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $selects = array_filter($queries, fn ($q) => preg_match('/\A\s*(select|with)\b/i', $q['query']));
            $ruleQueries = array_filter($selects, fn ($q) => preg_match('/\b(pak_rule_sets|performance_predicate_rules|ak_coefficient_rules)\b/i', $q['query']));
            fwrite(STDOUT, 'LEDGER_2C_A01_PREPARE_COST '.json_encode(['engine' => 'sqlite', 'months' => $months,
                'rule_selects' => count($ruleQueries), 'total_selects' => count($selects), 'elapsed_ms' => round($elapsed, 3)]).PHP_EOL);
        }
        $this->assertCount(1, array_unique($helperCounts), 'Rule SQL must not grow with months/keys in these bounded fixtures.');
    }
}
