<?php

namespace Tests\Feature\Pak;

use App\Domain\Pak\DTOs\ConversionPreview;
use App\Domain\Pak\DTOs\ConversionPreviewLine;
use App\Domain\Pak\DTOs\ConversionPreviewRequest;
use App\Domain\Pak\DTOs\ConversionReplaceRequest;
use App\Domain\Pak\DTOs\ConversionSaveRequest;
use App\Domain\Pak\DTOs\LedgerDerivedAssessmentRequest as Request;
use App\Domain\Pak\DTOs\LedgerDerivedAssessmentResult as Result;
use App\Domain\Pak\DTOs\SkpSelectedSource;
use App\Domain\Pak\Exceptions\ConversionRuleException;
use App\Domain\Pak\Queries\ConversionDependencyReader;
use App\Domain\Pak\Rules\LedgerSourceIntegrityEvaluator;
use App\Domain\Pak\Services\ConversionAssessmentBuilder;
use App\Domain\Pak\Services\ConversionOrchestrator;
use App\Domain\Pak\Services\ConversionPreviewDependencies;
use App\Domain\Pak\Services\ConversionService;
use App\Domain\Pak\Services\LedgerDerivedAssessmentService as Service;
use App\Domain\Pak\Services\LedgerPreparationDependencies;
use App\Models\AkCoefficientRule;
use App\Models\EmployeePositionHistory;
use App\Models\FunctionalCategory;
use App\Models\FunctionalLevel;
use App\Models\FunctionalPosition;
use App\Models\FunctionalPositionLevel;
use App\Models\PakCase;
use App\Models\PakConversionRun;
use App\Models\PakCreditEntry;
use App\Models\PakLedgerRevision;
use App\Models\PakRuleSet;
use App\Models\PerformanceEvaluation;
use App\Models\PerformancePredicateRule;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\MySqlGrammar;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Pak\LedgerFixtures;
use Tests\TestCase;

class LedgerDerivedAssessmentTest extends TestCase
{
    use LedgerFixtures;

    private User $actor;

    private const FIELDS = ['pak_case_id', 'ledger_revision_id', 'ledger_revision_number', 'ledger_leaf_id',
        'ledger_leaf_revision_number', 'observed_case_lock_version', 'observed_case_status', 'case_is_finalized',
        'source_run_id', 'source_revision_number', 'source_status', 'source_comparison', 'source_is_current_active',
        'source_assessment_sequence', 'source_assessment_fingerprint', 'is_latest_revision', 'source_eligible_now',
        'usable_for_current_draft', 'issue_codes'];

    protected function setUp(): void
    {
        parent::setUp();
        // No RefreshDatabase outer transaction: the service must own its root snapshot.
        // A future test run must pass these checks BEFORE any schema lifecycle.
        $connection = DB::connection();
        if (! app()->environment('testing') || app()->configurationIsCached()
            || file_exists(base_path('bootstrap/cache/config.php')) || filled($connection->getConfig('url'))) {
            throw new \RuntimeException('LEDGER_ASSESSMENT_TEST_DATABASE_UNSAFE');
        }
        $this->assertLedgerTestDatabaseIsDisposable();
        if ($connection->getDriverName() === 'sqlite') {
            if (config('database.default') !== 'sqlite' || $connection->getDatabaseName() !== ':memory:') {
                throw new \RuntimeException('ISOLATED_SQLITE_REQUIRED');
            }
            foreach ($connection->select('PRAGMA database_list') as $database) {
                $this->assertSame('', $database->file);
            }
        }
        // MySQL is admitted only by the unchanged dedicated Phase03aMariaDbSafety guard above.
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        RefreshDatabaseState::$migrated = false;
        foreach ($this->permissions() as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->actor = User::factory()->create(['is_active' => true])->givePermissionTo($this->permissions());
    }

    private function permissions(): array
    {
        return array_values(array_unique(['pak.access', 'pak.ledger.view', ...ConversionService::PERMISSIONS]));
    }

    /** Test-only documentary fixture; it does not define a production source identity. */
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
        $segments = $varyKeys ? (int) ceil($months / 3) : 1;
        for ($i = 0; $i < $segments; $i++) {
            $date = (new \DateTimeImmutable('2023-01-01'))->modify('+'.($i * 3).' months');
            $level = FunctionalLevel::create(['functional_category_id' => $category->id, 'code' => 'L'.$suffix.'_'.$i, 'name' => 'Fixture']);
            FunctionalPositionLevel::create(['functional_position_id' => $position->id, 'functional_level_id' => $level->id]);
            PerformancePredicateRule::create(['pak_rule_set_id' => $rule->id, 'predicate_code' => 'P'.$i,
                'predicate_name' => 'Fixture', 'predicate_factor' => '1']);
            AkCoefficientRule::create(['pak_rule_set_id' => $rule->id, 'functional_level_id' => $level->id, 'annual_coefficient' => '25']);
            $history = EmployeePositionHistory::create(['person_id' => $person->id, 'position_name' => 'Fixture', 'position_type' => 'JF',
                'functional_position_id' => $position->id, 'functional_level_id' => $level->id, 'tmt_start' => $date->format('Y-m-d'),
                'tmt_end' => $varyKeys ? $date->modify('+2 months')->format('Y-m-t') : null,
                'sk_number' => 'FIXTURE-'.$i, 'sk_date' => '2022-12-01', 'source' => 'FIXTURE', 'source_ref' => 'Fixture',
                'verified_by' => $this->actor->id, 'verified_at' => now(), 'created_by' => $this->actor->id]);
            $configs = $varyKeys
                ? [[(int) $date->format('Y'), 'Q'.(int) ceil((int) $date->format('n') / 3), $date->format('Y-m-d'), $date->modify('+2 months')->format('Y-m-t')]]
                : array_map(fn ($year) => [$year, 'ANNUAL', $year.'-01-01', $year.'-12-31'], [2023, 2024, 2025, 2026]);
            foreach ($configs as [$year, $type, $start, $end]) {
                $hash = hash('sha256', 'derived-fixture-'.$suffix.'-'.$i.'-'.$year.'-'.$type);
                PerformanceEvaluation::create(['person_id' => $person->id, 'created_by' => $this->actor->id,
                    'performance_year' => $year, 'evaluation_type' => $type, 'source_kind' => 'OFFICIAL',
                    'source_reference' => 'Fixture-'.$hash, 'source_record_identifier' => 'Fixture-'.$hash,
                    'predicate_code' => 'P'.$i, 'predicate_label_original' => 'Fixture', 'coverage_start' => $start, 'coverage_end' => $end,
                    'source_identity_fingerprint' => $hash, 'content_fingerprint' => $hash, 'current_source_identity_fingerprint' => $hash,
                    'employee_position_history_id' => $varyKeys ? $history->id : null]);
            }
        }
        DB::table('pak_rule_sets')->where('id', $rule->id)->update(['first_used_at' => '2026-01-01 00:00:00']);
        $end = (new \DateTimeImmutable('2023-01-01'))->modify('+'.($months - 1).' months')->format('Y-m-t');
        $preview = app(ConversionService::class)->preview($this->actor, new ConversionPreviewRequest($case->id, '2023-01-01', $end));
        $run = app(ConversionService::class)->saveInitial($this->actor, ConversionSaveRequest::from([
            'pak_case_id' => $case->id, 'requested_start' => '2023-01-01', 'requested_end' => $end,
            'expected_case_lock_version' => $preview->expected_case_version, 'expected_dependency_fingerprint' => $preview->dependency_fingerprint,
            'expected_snapshot_fingerprint' => $preview->snapshot_fingerprint,
        ]));
        $revision = $this->revision($run);

        return [$case->fresh(), $run, $revision, $rule->fresh()];
    }

    private function revision(PakConversionRun $run, ?PakLedgerRevision $previous = null): PakLedgerRevision
    {
        // Structural fixture only: repeated source revisions do not authorize a semantic no-op writer.
        $data = $previous === null ? [] : ['revision_number' => (int) $previous->revision_number + 1,
            'predecessor_revision_id' => $previous->id, 'revision_reason' => 'Synthetic history'];
        $revision = PakLedgerRevision::create($this->revisionData($run->fresh(), $data));
        PakCreditEntry::create($this->entryData($revision, $run));

        return $revision;
    }

    private function assess(PakLedgerRevision $revision, ?User $actor = null): Result
    {
        return app(Service::class)->assess($actor ?? $this->actor,
            Request::from(['pak_case_id' => (int) $revision->pak_case_id, 'ledger_revision_id' => $revision->id]));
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

    private function integrity(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail('Corruption was accepted.');
        } catch (ValidationException $error) {
            $this->assertSame([$field => [$field === 'ledger' ? 'LEDGER_INTEGRITY_FAILURE' : 'LEDGER_SOURCE_INTEGRITY_FAILURE']], $error->errors());
        }
        $this->clean();
    }

    private function http(int $status, callable $call): void
    {
        try {
            $call();
            $this->fail('Expected safe HTTP boundary.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
            if ($status === 404) {
                $this->assertSame('LEDGER_TARGET_NOT_FOUND', $error->getMessage());
            }
            $this->assertNull($error->getPrevious());
        }
        $this->clean();
    }

    public function test_strict_request_and_exact_readonly_contract(): void
    {
        $valid = ['pak_case_id' => 1, 'ledger_revision_id' => 2];
        $this->assertSame($valid, get_object_vars(Request::from($valid)));
        $invalid = [[], ['pak_case_id' => 1], ['ledger_revision_id' => 2], $valid + ['source_run_id' => 3]];
        foreach (array_keys($valid) as $field) {
            foreach ([null, '1', '01', 1.0, true, false, 0, -1, [], (float) PHP_INT_MAX, '9223372036854775808'] as $value) {
                $invalid[] = array_replace($valid, [$field => $value]);
            }
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            foreach ($invalid as $input) {
                try {
                    Request::from($input);
                    $this->fail('Coerced or unknown request accepted.');
                } catch (ValidationException $error) {
                    $this->assertSame(['request'], array_keys($error->errors()));
                }
            }
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        foreach ([Request::class, Result::class] as $class) {
            $reflection = new \ReflectionClass($class);
            $this->assertTrue($reflection->isFinal());
            $this->assertTrue($reflection->isReadOnly());
        }
    }

    public static function missingPermissions(): array
    {
        return array_map(fn ($p) => [$p], array_unique(['pak.access', 'pak.ledger.view', ...ConversionService::PERMISSIONS]));
    }

    #[DataProvider('missingPermissions')]
    public function test_each_missing_permission_fails_before_target_disclosure(string $permission): void
    {
        $this->actor->load(['permissions', 'roles.permissions']);
        $this->actor->fresh()->revokePermissionTo($permission);
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->http(403, fn () => app(Service::class)->assess($this->actor,
                Request::from(['pak_case_id' => PHP_INT_MAX, 'ledger_revision_id' => PHP_INT_MAX])));
            foreach (DB::getQueryLog() as $query) {
                $this->assertDoesNotMatchRegularExpression('/\b(pak_cases|pak_ledger_revisions|pak_credit_entries|pak_conversion_runs)\b/i', $query['query']);
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_inactive_deleted_unsaved_named_roles_and_revoked_role_grants_are_denied(): void
    {
        [, , $revision] = $this->fixture();
        $inactive = User::factory()->create(['is_active' => true])->givePermissionTo($this->permissions());
        $inactive->load('permissions');
        User::whereKey($inactive->id)->update(['is_active' => false]);
        $deleted = User::factory()->create(['is_active' => true])->givePermissionTo($this->permissions());
        $deleted->load('permissions');
        $deleted->delete();
        $named = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('Super Admin', 'web'));
        foreach ([$inactive, $deleted, new User, $named] as $actor) {
            $this->http(403, fn () => $this->assess($revision, $actor));
        }
        foreach (['permission', 'membership'] as $kind) {
            $role = Role::findOrCreate('Explicit '.$kind, 'web')->givePermissionTo($this->permissions());
            $actor = User::factory()->create(['is_active' => true])->assignRole($role);
            $actor->load(['permissions', 'roles.permissions']);
            $this->assertTrue($this->assess($revision, $actor)->source_eligible_now);
            $kind === 'permission' ? $role->fresh()->revokePermissionTo('pak.ledger.view') : $actor->fresh()->removeRole($role);
            $this->http(403, fn () => $this->assess($revision, $actor));
        }
    }

    public function test_missing_foreign_and_empty_targets_precede_corrupt_history(): void
    {
        [$case, $run, $revision] = $this->fixture();
        [$other, , $foreign] = $this->fixture();
        $empty = PakCase::create(['person_id' => $case->person_id, 'pak_rule_set_id' => $case->pak_rule_set_id,
            'purpose_type' => 'KP', 'period_start' => '2023-01-01', 'period_end' => '2026-12-31',
            'employee_data_as_of' => '2026-01-01',
            'created_by' => $this->actor->id, 'updated_by' => $this->actor->id]);
        DB::table('pak_credit_entries')->where('pak_ledger_revision_id', $revision->id)->delete();
        foreach ([[PHP_INT_MAX, $revision->id], [$case->id, PHP_INT_MAX], [$case->id, $foreign->id],
            [$other->id, $revision->id], [$empty->id, PHP_INT_MAX]] as [$caseId, $revisionId]) {
            $this->http(404, fn () => app(Service::class)->assess($this->actor,
                Request::from(['pak_case_id' => $caseId, 'ledger_revision_id' => $revisionId])));
        }
        $this->integrity(fn () => $this->assess($revision), 'ledger');
    }

    public function test_exact_history_independent_booleans_and_private_whitelist(): void
    {
        [$case, $run, $first] = $this->fixture(2);
        $second = $this->revision($run, $first);
        $before = $this->state();
        // The permission must exist to prove the actor does not need its grant.
        Permission::findOrCreate('pak.ledger.calculate', 'web');
        $this->assertFalse($this->actor->hasPermissionTo('pak.ledger.calculate'));
        $old = $this->assess($first);
        $latest = $this->assess($second);
        $this->assertSame($first->id, $old->ledger_revision_id);
        $this->assertSame($second->id, $old->ledger_leaf_id);
        $this->assertSame(1, $old->ledger_revision_number);
        $this->assertSame(2, $old->ledger_leaf_revision_number);
        $this->assertSame([false, true, false], [$old->is_latest_revision, $old->source_eligible_now, $old->usable_for_current_draft]);
        $this->assertSame(['NOT_LATEST_REVISION'], $old->issue_codes);
        $this->assertSame([true, true, true], [$latest->is_latest_revision, $latest->source_eligible_now, $latest->usable_for_current_draft]);
        $this->assertSame([], $latest->issue_codes);
        $this->assertSame($run->id, $old->source_run_id);
        $this->assertSame('25', $run->total_numerator);
        $this->assertSame('6', $run->total_denominator);
        $this->assertSame($before, $this->state());
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $serialized = json_decode(json_encode($old, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame(self::FIELDS, array_keys($serialized));
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $old->source_assessment_fingerprint);
        $this->assertSame(get_object_vars($old), get_object_vars($this->assess($first)));
        DB::table('pak_cases')->where('id', $case->id)->update(['lock_version' => 0]);
        $this->assertSame(0, $this->assess($second)->observed_case_lock_version);
        $this->assertTrue($this->assess($second)->source_eligible_now);
    }

    public function test_changed_unassessable_and_case_lifecycle_are_advisory_not_mutations(): void
    {
        [$case, , $revision, $rule] = $this->fixture();
        DB::table('pak_cases')->where('id', $case->id)->update(['purpose_type' => 'KJ']);
        $changed = $this->assess($revision);
        $this->assertSame('CHANGED', $changed->source_comparison);
        $this->assertSame(['SOURCE_CHANGED'], $changed->issue_codes);
        $this->assertSame([true, false, false], [$changed->is_latest_revision, $changed->source_eligible_now, $changed->usable_for_current_draft]);
        DB::table('pak_rule_sets')->where('id', $rule->id)->update(['status' => 'RETIRED']);
        $this->assertSame(['SOURCE_UNASSESSABLE'], $this->assess($revision)->issue_codes);
        DB::table('pak_cases')->where('id', $case->id)->update(['pak_rule_set_id' => null]);
        $this->assertSame('UNASSESSABLE', $this->assess($revision)->source_comparison);
        DB::table('pak_cases')->where('id', $case->id)->update(['status' => 'FINALIZED', 'finalized_at' => '2026-01-01 12:00:00']);
        $before = $this->state();
        $final = $this->assess($revision);
        $this->assertSame(['CASE_FINALIZED', 'CASE_NOT_DRAFT', 'SOURCE_UNASSESSABLE'], $final->issue_codes);
        $this->assertTrue($final->case_is_finalized);
        $this->assertFalse($final->usable_for_current_draft);
        $this->assertSame($before, $this->state());
        DB::table('pak_cases')->where('id', $case->id)->update(['status' => 'INVALID_STATUS']);
        $this->integrity(fn () => $this->assess($revision), 'source');
    }

    public function test_review_retains_exact_historical_value_without_implicit_clearing(): void
    {
        [, $run, $revision] = $this->fixture();
        $metadata = ['schema_version' => 1, 'assessment_sequence' => 3, 'comparison' => 'CHANGED',
            'assessment_fingerprint' => str_repeat('a', 64), 'current_dependency_fingerprint' => str_repeat('b', 64),
            'current_snapshot_fingerprint' => str_repeat('c', 64), 'changed_groups' => ['history_dependencies'],
            'current_issue_codes' => [], 'failure_code' => null, 'reason' => 'Synthetic historical review'];
        DB::table('pak_conversion_runs')->where('id', $run->id)->update(['status' => 'REQUIRES_REVIEW',
            'review_assessment' => json_encode($metadata), 'review_assessed_by' => $this->actor->id,
            'review_assessed_at' => '2026-01-01 12:00:00']);
        $before = $this->state();
        $result = $this->assess($revision);
        $this->assertSame('UNCHANGED', $result->source_comparison);
        $this->assertSame('REQUIRES_REVIEW', $result->source_status);
        $this->assertSame(3, $result->source_assessment_sequence);
        $this->assertSame(['SOURCE_REQUIRES_REVIEW'], $result->issue_codes);
        $this->assertTrue($result->source_is_current_active);
        $this->assertFalse($result->source_eligible_now);
        $this->assertSame($before, $this->state());
        // A NULL diagnostic total cannot replace the exact source pinned by a numeric ledger entry.
        DB::table('pak_conversion_runs')->where('id', $run->id)->update(['total_numerator' => null, 'total_denominator' => null]);
        $this->integrity(fn () => $this->assess($revision), 'ledger');
    }

    public function test_superseded_pinned_source_never_redirects_to_same_amount_successor(): void
    {
        [$case, $run, $revision] = $this->fixture();
        DB::table('performance_evaluations')->where('person_id', $case->person_id)->update(['content_fingerprint' => str_repeat('e', 64)]);
        $preview = app(ConversionService::class)->preview($this->actor, new ConversionPreviewRequest($case->id, '2023-01-01', '2023-01-31'));
        $next = app(ConversionService::class)->replace($this->actor, ConversionReplaceRequest::from([
            'pak_case_id' => $case->id, 'expected_predecessor_run_id' => $run->id, 'requested_start' => '2023-01-01', 'requested_end' => '2023-01-31',
            'expected_case_lock_version' => $preview->expected_case_version, 'expected_dependency_fingerprint' => $preview->dependency_fingerprint,
            'expected_snapshot_fingerprint' => $preview->snapshot_fingerprint, 'revision_reason' => 'Synthetic provenance change',
        ]));
        $this->assertSame($run->total_numerator, $next->total_numerator);
        $before = $this->state();
        $result = $this->assess($revision);
        $this->assertSame($run->id, $result->source_run_id);
        $this->assertNotSame($next->id, $result->source_run_id);
        $this->assertSame('SUPERSEDED', $result->source_status);
        $this->assertSame(['SOURCE_CHANGED', 'SOURCE_NOT_ACTIVE', 'SOURCE_SUPERSEDED'], $result->issue_codes);
        $this->assertTrue($result->is_latest_revision);
        $this->assertFalse($result->source_eligible_now);
        $this->assertSame($before, $this->state());
    }

    public static function brokenHistory(): array
    {
        return [['missing entry'], ['unsupported entry'], ['multiple entries'], ['gap'], ['cycle'], ['provenance'], ['foreign source'], ['root reason']];
    }

    #[DataProvider('brokenHistory')]
    public function test_full_case_corruption_blocks_older_target_but_not_other_case(string $kind): void
    {
        [, $run, $first] = $this->fixture();
        $second = $this->revision($run, $first);
        [, $otherRun, $other] = $this->fixture();
        $entries = DB::table('pak_credit_entries')->where('pak_ledger_revision_id', $second->id);
        match ($kind) {
            'missing entry' => $entries->delete(),
            'unsupported entry' => $entries->update(['component_type' => 'BASIC']),
            'multiple entries' => DB::table('pak_credit_entries')->insert($this->entryData($second, $run, ['component_type' => 'BASIC'])),
            'gap' => DB::table('pak_ledger_revisions')->where('id', $second->id)->update(['revision_number' => 3]),
            'cycle' => DB::table('pak_ledger_revisions')->where('id', $first->id)->update(['predecessor_revision_id' => $second->id]),
            'provenance' => $entries->update(['source_snapshot_fingerprint' => str_repeat('d', 64)]),
            'foreign source' => $entries->update(['pak_conversion_run_id' => $otherRun->id]),
            'root reason' => DB::table('pak_ledger_revisions')->where('id', $first->id)->update(['revision_reason' => 'Invalid root']),
        };
        $before = $this->state();
        $this->integrity(fn () => $this->assess($first), 'ledger');
        $this->assertTrue($this->assess($other)->usable_for_current_draft);
        $this->assertSame($before, $this->state());
    }

    public static function corruptSource(): array
    {
        return [['period amount'], ['period trace'], ['period snapshot'], ['missing period'], ['line gap'],
            ['manifest'], ['lifecycle'], ['issues'], ['review metadata'], ['source position']];
    }

    #[DataProvider('corruptSource')]
    public function test_saved_source_corruption_does_not_become_changed_or_unassessable(string $kind): void
    {
        [$case, $run, $revision] = $this->fixture(1, true);
        $period = DB::table('pak_conversion_periods')->where('pak_conversion_run_id', $run->id)->first();
        if ($kind === 'source position') {
            $other = EmployeePositionHistory::findOrFail($period->source_position_history_id)->replicate();
            $other->tmt_start = '2025-01-01';
            $other->tmt_end = null;
            $other->save();
            DB::table('pak_conversion_periods')->where('id', $period->id)->update(['source_position_history_id' => $other->id]);
        } elseif ($kind === 'missing period') {
            DB::table('pak_conversion_periods')->where('id', $period->id)->delete();
        } elseif (in_array($kind, ['period amount', 'period trace', 'period snapshot', 'line gap'], true)) {
            DB::table('pak_conversion_periods')->where('id', $period->id)->update(match ($kind) {
                'period amount' => ['result_numerator' => '99'],
                'period trace' => ['calculation_trace' => '{}'],
                'period snapshot' => ['source_snapshot' => '{"person_id":0}'],
                'line gap' => ['line_number' => 2],
            });
        } else {
            DB::table('pak_conversion_runs')->where('id', $run->id)->update(match ($kind) {
                'manifest' => ['dependency_manifest' => '{}'],
                'lifecycle' => ['active_case_id' => null],
                'issues' => ['original_issues' => '[{"issue_code":"UNKNOWN_PRIVATE_FAILURE"}]'],
                'review metadata' => ['review_assessment' => '{}'],
            });
        }
        DB::table('pak_cases')->where('id', $case->id)->update(['purpose_type' => 'KJ']);
        $before = $this->state();
        $this->integrity(fn () => $this->assess($revision), 'source');
        $this->assertSame($before, $this->state());
    }

    public static function noncanonicalAmounts(): array
    {
        return [['02', '1'], ['2', '2'], ['1', '0'], ['1e0', '1'], [str_repeat('9', 65536), '1']];
    }

    #[DataProvider('noncanonicalAmounts')]
    public function test_equal_but_invalid_entry_and_source_operands_still_fail(string $n, string $d): void
    {
        [, $run, $revision] = $this->fixture();
        if (strlen($n) > 65535) {
            // Physical TEXT capacity rejects this on MariaDB; pure accepted validator input
            // proves the same application boundary without trying an invalid database write.
            try {
                \App\Domain\Pak\DTOs\LedgerExactValue::from($n, $d);
                $this->fail('Oversized operand accepted.');
            } catch (ValidationException $error) {
                $this->assertNotEmpty($error->errors());
            }
            return;
        }
        DB::table('pak_conversion_runs')->where('id', $run->id)->update(['total_numerator' => $n, 'total_denominator' => $d]);
        DB::table('pak_credit_entries')->where('pak_ledger_revision_id', $revision->id)->update(['amount_numerator' => $n, 'amount_denominator' => $d]);
        $this->integrity(fn () => $this->assess($revision), 'ledger');
    }

    /** Container-local test observer, delegating all real calculations to the accepted final class. */
    private function observeBuilds(string $fault = ''): object
    {
        $observer = new class(new ConversionOrchestrator, $fault) {
            public array $readers = [];
            public array $projections = [];

            public function __construct(private ConversionOrchestrator $real, private string $fault) {}

            public function build(ConversionPreviewRequest $request, ConversionDependencyReader $reader): ConversionPreview
            {
                if (DB::transactionLevel() !== 1 || ! DB::connection()->getPdo()->inTransaction()) {
                    throw new \RuntimeException('Build escaped owned snapshot.');
                }
                $this->readers[] = $reader;
                if ($this->fault === 'unknown') {
                    throw new ConversionRuleException('UNEXPECTED_PRIVATE_CODE');
                }
                $preview = $this->real->build($request, $reader);
                $this->projections[] = get_object_vars($preview);
                if (count($this->readers) === 2 && $this->fault !== '') {
                    $values = get_object_vars($preview);
                    if ($this->fault === 'fingerprint') {
                        $values['snapshot_fingerprint'] = str_repeat('a', 64);
                    } elseif ($this->fault === 'projection') {
                        // Same hashes/amount, different full source projection: fingerprints alone are insufficient.
                        $line = get_object_vars($preview->lines[0]);
                        $line['source'] = new SkpSelectedSource(...array_replace(get_object_vars($line['source']), ['selection_reason' => 'ALTERED_FIXTURE']));
                        $values['lines'][0] = new ConversionPreviewLine(...$line);
                    }
                    return new ConversionPreview(...$values);
                }

                return $preview;
            }
        };
        app()->instance(ConversionOrchestrator::class, $observer);

        return $observer;
    }

    public function test_candidate_a_uses_one_reader_per_invocation_and_equal_complete_builds(): void
    {
        [$case, , $revision] = $this->fixture(6, true);
        $observer = $this->observeBuilds();
        $first = $this->assess($revision);
        $second = $this->assess($revision);
        $this->assertTrue($first->source_eligible_now);
        $this->assertSame(get_object_vars($first), get_object_vars($second));
        $this->assertCount(4, $observer->readers);
        $this->assertInstanceOf(LedgerPreparationDependencies::class, $observer->readers[0]);
        $this->assertSame($observer->readers[0], $observer->readers[1]);
        $this->assertSame($observer->readers[2], $observer->readers[3]);
        $this->assertNotSame($observer->readers[0], $observer->readers[2]);
        $this->assertEquals($observer->projections[0], $observer->projections[1]);
        $this->assertEquals($observer->projections[2], $observer->projections[3]);
        // A second request must not reuse the previous reader's cached rule-set state.
        DB::table('pak_rule_sets')->where('id', $case->pak_rule_set_id)->update(['status' => 'RETIRED']);
        $this->assertSame('UNASSESSABLE', $this->assess($revision)->source_comparison);
        $this->assertCount(5, $observer->readers);
        $this->assertNotSame($observer->readers[2], $observer->readers[4]);
    }

    public static function candidateFaults(): array
    {
        return [['fingerprint'], ['projection'], ['unknown']];
    }

    #[DataProvider('candidateFaults')]
    public function test_candidate_a_disagreement_and_unknown_errors_fail_closed(string $fault): void
    {
        [, , $revision] = $this->fixture();
        $before = $this->state();
        $observer = $this->observeBuilds($fault);
        if ($fault === 'projection') {
            $this->integrity(fn () => $this->assess($revision), 'source');
        } else {
            try {
                $this->assess($revision);
                $this->fail('Fault became an advisory result.');
            } catch (\RuntimeException $error) {
                $this->assertSame('LEDGER_ASSESSMENT_TECHNICAL_FAILURE', $error->getMessage());
                $this->assertNull($error->getPrevious());
            }
        }
        $this->assertCount($fault === 'unknown' ? 1 : 2, $observer->readers);
        $this->clean();
        $this->assertSame($before, $this->state());
    }

    public static function ineligibleCandidates(): array
    {
        return [['review'], ['changed'], ['unassessable'], ['superseded']];
    }

    #[DataProvider('ineligibleCandidates')]
    public function test_ineligible_source_never_gets_a_second_detailed_build(string $kind): void
    {
        [$case, $run, $revision, $rule] = $this->fixture();
        match ($kind) {
            'review' => DB::table('pak_conversion_runs')->where('id', $run->id)->update(['status' => 'REQUIRES_REVIEW']),
            'changed' => DB::table('pak_cases')->where('id', $case->id)->update(['purpose_type' => 'KJ']),
            'unassessable' => DB::table('pak_rule_sets')->where('id', $rule->id)->update(['status' => 'RETIRED']),
            'superseded' => DB::table('pak_conversion_runs')->where('id', $run->id)->update(['status' => 'SUPERSEDED',
                'active_case_id' => null, 'superseded_at' => '2026-01-01 12:00:00', 'superseded_by_user_id' => $this->actor->id]),
        };
        $observer = $this->observeBuilds();
        $result = $this->assess($revision);
        $this->assertFalse($result->source_eligible_now);
        $this->assertFalse($result->usable_for_current_draft);
        $this->assertCount(1, $observer->readers);
    }

    public function test_outer_laravel_and_raw_pdo_transactions_are_preserved_before_authorization(): void
    {
        $this->actor->revokePermissionTo('pak.ledger.view');
        $request = Request::from(['pak_case_id' => PHP_INT_MAX, 'ledger_revision_id' => PHP_INT_MAX]);
        foreach ([false, true] as $raw) {
            $raw ? DB::connection()->getPdo()->beginTransaction() : DB::beginTransaction();
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                try {
                    Request::from(['pak_case_id' => '1', 'ledger_revision_id' => 1]);
                    $this->fail('Request validation must precede the transaction guard.');
                } catch (ValidationException $error) {
                    $this->assertSame(['request'], array_keys($error->errors()));
                    $this->assertTrue(DB::connection()->getPdo()->inTransaction());
                }
                app(Service::class)->assess($this->actor, $request);
                $this->fail('Caller transaction accepted.');
            } catch (\LogicException $error) {
                $this->assertSame('LEDGER_ASSESSMENT_REQUIRES_TOP_LEVEL', $error->getMessage());
                $this->assertSame($raw ? 0 : 1, DB::transactionLevel());
                $this->assertTrue(DB::connection()->getPdo()->inTransaction());
                $this->assertSame([], DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
                $raw ? DB::connection()->getPdo()->rollBack() : DB::rollBack();
            }
        }
    }

    public static function isolationCases(): array
    {
        return [
            ['mysql', 'REPEATABLE-READ', null, null, 1],
            ['mariadb', 'REPEATABLE READ', 1193, null, 2],
            ['mysql', 'READ-COMMITTED', null, 'LEDGER_ASSESSMENT_REQUIRES_REPEATABLE_READ', 1],
            ['mysql', 'READ-COMMITTED', 1193, 'LEDGER_ASSESSMENT_REQUIRES_REPEATABLE_READ', 2],
            ['pgsql', 'REPEATABLE READ', null, 'LEDGER_ASSESSMENT_UNSUPPORTED_CONNECTION', 0],
            ['mysql', 'REPEATABLE READ', 2006, 'driver', 1],
        ];
    }

    #[DataProvider('isolationCases')]
    public function test_isolation_guard_only_falls_back_on_1193_without_setting_session_state(
        string $driver, string $value, ?int $vendorError, ?string $expected, int $calls,
    ): void {
        // No second database: these unconnected PDO/statement doubles exercise the exact private guard.
        $pdo = new class($value, $vendorError) extends \PDO {
            public array $queries = [];
            public function __construct(private string $value, private ?int $vendorError) {}
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
            {
                $this->queries[] = $query;
                if (count($this->queries) === 1 && $this->vendorError !== null) {
                    $error = new \PDOException('Synthetic driver failure');
                    $error->errorInfo = ['HY000', $this->vendorError, 'Synthetic driver failure'];
                    throw $error;
                }

                return new class($this->value) extends \PDOStatement {
                    public function __construct(private string $value) {}
                    public function fetchColumn(int $column = 0): mixed { return $this->value; }
                };
            }
        };
        $connection = new Connection($pdo, '', '', ['driver' => $driver]);
        try {
            (new \ReflectionMethod(Service::class, 'isolation'))->invoke(new Service, $connection);
            $this->assertNull($expected);
        } catch (\PDOException $error) {
            $this->assertSame('driver', $expected);
            $this->assertSame(2006, $error->errorInfo[1]);
        } catch (\LogicException $error) {
            $this->assertSame($expected, $error->getMessage());
        }
        $this->assertCount($calls, $pdo->queries);
        $this->assertSame(array_slice(['SELECT @@session.transaction_isolation', 'SELECT @@session.tx_isolation'], 0, $calls), $pdo->queries);
        $this->clean();
    }

    public function test_one_owned_snapshot_two_ordered_history_reads_no_locks_writes_or_lazy_queries(): void
    {
        [, $run, $first] = $this->fixture(6, true);
        $this->revision($run, $first);
        $before = $this->state();
        $connection = DB::connection();
        $grammar = $connection->getQueryGrammar();
        $spy = $connection->getDriverName() === 'sqlite'
            ? new class($connection) extends SQLiteGrammar {
                public array $locks = [];
                public function compileSelect(Builder $query) { if ($query->lock !== null) { $this->locks[] = $query->lock; } return parent::compileSelect($query); }
            }
            : new class($connection) extends MySqlGrammar {
                public array $locks = [];
                public function compileSelect(Builder $query) { if ($query->lock !== null) { $this->locks[] = $query->lock; } return parent::compileSelect($query); }
            };
        $connection->setQueryGrammar($spy);
        $events = [];
        $observing = true;
        foreach ([TransactionBeginning::class, TransactionCommitted::class, TransactionRolledBack::class] as $event) {
            Event::listen($event, function ($event) use (&$events, &$observing) { if ($observing) { $events[] = $event::class; } });
        }
        $observer = $this->observeBuilds();
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $result = $this->assess($first);
            $count = count(DB::getQueryLog());
            json_encode($result, JSON_THROW_ON_ERROR);
            $this->assertSame($count, count(DB::getQueryLog()));
            $queries = DB::getQueryLog();
            $history = array_values(array_filter($queries, fn ($q) => str_contains($q['query'], 'pak_ledger_revisions')));
            $this->assertCount(2, $history);
            $this->assertSame($history[0]['query'], $history[1]['query']);
            foreach ($history as $q) {
                $this->assertSame([(int) $first->pak_case_id], $q['bindings']);
                $this->assertDoesNotMatchRegularExpression('/\b(limit|distinct|offset)\b/i', $q['query']);
            }
            foreach ($queries as $q) {
                $this->assertMatchesRegularExpression('/\A\s*select\b/i', $q['query']);
                $this->assertDoesNotMatchRegularExpression('/\b(for update|lock in share mode|savepoint)\b/i', $q['query']);
            }
        } finally {
            $observing = false;
            $connection->setQueryGrammar($grammar);
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame([TransactionBeginning::class, TransactionCommitted::class], $events);
        $this->assertSame([], $spy->locks);
        $this->assertCount(2, $observer->readers);
        $this->assertSame($before, $this->state());
        $this->clean();
    }

    public static function failures(): array
    {
        return [['preflight'], ['before begin'], ['after begin'], ['query'], ['commit'], ['cleanup'], ['inner authorization']];
    }

    #[DataProvider('failures')]
    public function test_failures_are_sanitized_cleaned_and_never_retried(string $kind): void
    {
        [, , $revision] = $this->fixture();
        $before = $this->state();
        $armed = true;
        $throws = 0;
        $fault = function () use (&$armed, &$throws, $kind) {
            if ($armed) {
                $armed = false;
                $throws++;
                if ($kind === 'inner authorization') {
                    abort(403, 'Private fixture denial');
                }
                throw new \RuntimeException('Private fixture failure');
            }
        };
        if ($kind === 'before begin') {
            DB::connection()->beforeStartingTransaction($fault);
        } elseif ($kind === 'after begin') {
            Event::listen(TransactionBeginning::class, $fault);
        } elseif ($kind === 'commit') {
            Event::listen(TransactionCommitted::class, $fault);
        } else {
            $target = match ($kind) { 'preflight' => 'users', 'inner authorization' => 'pak_ledger_revisions', default => 'pak_conversion_periods' };
            DB::connection()->beforeExecuting(function ($sql) use ($target, $fault) {
                if (str_contains($sql, $target)) { $fault(); }
            });
        }
        $cleanupArmed = $kind === 'cleanup';
        if ($cleanupArmed) {
            Event::listen(TransactionRolledBack::class, function () use (&$cleanupArmed) {
                if ($cleanupArmed) { $cleanupArmed = false; throw new \RuntimeException('Private cleanup fault'); }
            });
        }
        try {
            $this->assess($revision);
            $this->fail('Injected failure ignored.');
        } catch (HttpException $error) {
            $this->assertSame('inner authorization', $kind);
            $this->assertSame(403, $error->getStatusCode());
            $this->assertStringNotContainsString('Private', $error->getMessage());
        } catch (\RuntimeException $error) {
            $this->assertSame(match ($kind) {
                'commit' => 'LEDGER_ASSESSMENT_COMMIT_OUTCOME_UNCERTAIN',
                'cleanup' => 'LEDGER_ASSESSMENT_CLEANUP_FAILURE',
                default => 'LEDGER_ASSESSMENT_TECHNICAL_FAILURE',
            }, $error->getMessage());
            $this->assertNull($error->getPrevious());
        } finally {
            $armed = $cleanupArmed = false;
        }
        $this->assertSame(1, $throws);
        $this->clean();
        $this->assertSame($before, $this->state());
    }

    public function test_candidate_a_and_actual_assessment_cost_for_one_six_twelve_twenty_four_months(): void
    {
        $boundedCounts = $assessmentCounts = [];
        foreach ([1, 6, 12, 24] as $months) {
            [$case, $run, $revision] = $this->fixture($months, true);
            $projections = [];
            foreach (['existing' => new ConversionPreviewDependencies, 'bounded' => new LedgerPreparationDependencies] as $name => $reader) {
                DB::enableQueryLog();
                DB::flushQueryLog();
                $start = hrtime(true);
                DB::beginTransaction();
                try {
                    $assessment = app(ConversionAssessmentBuilder::class)->build($case, $run, $reader);
                    $preview = app(ConversionOrchestrator::class)->build(new ConversionPreviewRequest($case->id,
                        $run->getRawOriginal('requested_start'), $run->getRawOriginal('requested_end')), $reader);
                    $saved = app(LedgerSourceIntegrityEvaluator::class)->validate($case, $run);
                    app(LedgerSourceIntegrityEvaluator::class)->matchPreview($run, $saved, $preview);
                    $this->assertSame('UNCHANGED', $assessment->comparison);
                    $this->assertSame($assessment->current_dependency_fingerprint, $preview->dependency_fingerprint);
                    $this->assertSame($assessment->current_snapshot_fingerprint, $preview->snapshot_fingerprint);
                    $projections[$name] = get_object_vars($preview);
                } finally {
                    DB::rollBack();
                    $cost = $this->cost($start, $months, $name);
                }
                if ($name === 'bounded') { $boundedCounts[] = $cost['rule_selects']; }
            }
            $this->assertEquals($projections['existing'], $projections['bounded']);
            DB::enableQueryLog();
            DB::flushQueryLog();
            $start = hrtime(true);
            try {
                $this->assertTrue($this->assess($revision)->usable_for_current_draft);
            } finally {
                $cost = $this->cost($start, $months, 'assess');
            }
            $this->assertSame(2, $cost['history_selects']);
            $assessmentCounts[] = $cost['rule_selects'];
        }
        $this->assertCount(1, array_unique($boundedCounts), 'Bounded rule SQL must not grow with the keys in these fixtures.');
        $this->assertCount(1, array_unique($assessmentCounts), 'Measure the actual service including both validated historical reads.');
    }

    public static function portableWitnessCases(): array
    {
        $cases = [];
        foreach (['predicate', 'coefficient'] as $kind) {
            foreach ([0, 1, 2, 5, 96] as $count) { $cases[] = [$kind, $count]; }
        }

        return $cases;
    }

    #[DataProvider('portableWitnessCases')]
    public function test_windowless_witness_bounds_order_ownership_and_resolver_parity(string $kind, int $count): void
    {
        $rule = $this->witnessRule();
        $key = $kind === 'predicate' ? 'P0' : 1;
        $model = $kind === 'predicate' ? PerformancePredicateRule::class : AkCoefficientRule::class;
        $rows = [$this->witnessRow($kind, 1, $rule->id + 1000, $key)];
        // Reverse insertion order and an earlier foreign-rule row must not affect witness selection.
        for ($i = $count; $i >= 1; $i--) { $rows[] = $this->witnessRow($kind, 10 + $i, $rule->id, $key); }
        $this->withWitnessRows($model, $rows, function () use ($kind, $count, $key, $model, $rule) {
            $reader = new LedgerPreparationDependencies;
            $existing = new ConversionPreviewDependencies;
            $expected = $model::where('pak_rule_set_id', $rule->id)
                ->where($kind === 'predicate' ? 'predicate_code' : 'functional_level_id', $key)->orderBy('id')->limit(2)->get();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $actual = $this->witnessLookup($reader, $kind, $rule->id, $key);
            $lookupQueries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertCount(1, $lookupQueries);
            $this->assertWindowlessReads($lookupQueries);
            $this->assertInstanceOf(\Illuminate\Database\Eloquent\Collection::class, $actual);
            $this->assertSame($expected->map->getRawOriginal()->all(), $actual->map->getRawOriginal()->all());
            $this->assertSame(array_slice(range(11, 11 + max(0, $count - 1)), 0, min(2, $count)), $actual->modelKeys());
            $this->assertCount(min(2, $count), $actual);
            $this->assertSame($this->witnessLookup($existing, $kind, $rule->id, $key)->count(), $actual->count());
            foreach ([$existing, $reader] as $dependency) {
                try {
                    $resolver = app(\App\Domain\Pak\Services\RuleResolver::class);
                    $resolved = $kind === 'predicate'
                        ? $resolver->resolvePredicate($rule->id, $key, $dependency)
                        : $resolver->resolveCoefficient($rule->id, $key, $dependency);
                    $this->assertSame(1, $count, 'Only a sole witness may be resolved.');
                    $this->assertNotNull($resolved);
                } catch (ConversionRuleException $error) {
                    $this->assertSame($count === 0
                        ? ($kind === 'predicate' ? 'PREDICATE_RULE_NOT_FOUND' : 'COEFFICIENT_RULE_NOT_FOUND')
                        : 'RULE_INTEGRITY_ERROR', $error->issue_code);
                    $this->assertNotSame(1, $count);
                }
            }
            $snapshot = $actual->map->getRawOriginal()->all();
            if ($actual->isNotEmpty()) { $actual[0]->setAttribute('id', 999999); }
            DB::enableQueryLog();
            DB::flushQueryLog();
            $again = $this->witnessLookup($reader, $kind, $rule->id, $key);
            $this->assertSame($snapshot, $again->map->getRawOriginal()->all());
            $this->assertSame([], DB::getQueryLog(), 'A cached lookup must hydrate fresh objects without SQL.');
            DB::disableQueryLog();
        });
    }

    public static function portableBatchCases(): array
    {
        return [['predicate', 128], ['predicate', 129], ['coefficient', 128], ['coefficient', 129]];
    }

    #[DataProvider('portableBatchCases')]
    public function test_windowless_batches_preserve_slots_and_two_witness_materialization(string $kind, int $size): void
    {
        $rule = $this->witnessRule();
        $keys = $rows = [];
        for ($i = 1; $i <= $size; $i++) {
            $key = $kind === 'predicate' ? 'K'.$i : $i;
            $keys[] = $key;
            foreach ([3, 2, 1] as $witness) { $rows[] = $this->witnessRow($kind, $i * 10 + $witness, $rule->id, $key); }
        }
        $model = $kind === 'predicate' ? PerformancePredicateRule::class : AkCoefficientRule::class;
        $this->withWitnessRows($model, $rows, function () use ($kind, $size, $keys, $rule) {
            $reader = new LedgerPreparationDependencies;
            // Seed only the evidence-key cache: no production API or SQL is replaced.
            $property = new \ReflectionProperty($reader, $kind === 'predicate' ? 'codes' : 'levels');
            $property->setValue($reader, array_combine($keys, $keys));
            DB::enableQueryLog();
            DB::flushQueryLog();
            foreach ($keys as $index => $key) {
                $rows = $this->witnessLookup($reader, $kind, $rule->id, $key);
                $this->assertSame([($index + 1) * 10 + 1, ($index + 1) * 10 + 2], $rows->modelKeys());
            }
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertCount($size === 128 ? 1 : 2, $queries);
            $this->assertCount(128 * 2 + 2, $queries[0]['bindings'], '128 key/slot pairs plus rule set and witness bound.');
            if ($size === 129) { $this->assertCount(4, $queries[1]['bindings']); }
            $this->assertWindowlessReads($queries);
            $cache = (new \ReflectionProperty($reader, 'lookups'))->getValue($reader);
            $bucket = array_values($cache)[0];
            $this->assertCount($size, $bucket);
            $this->assertSame($size * 2, array_sum(array_map('count', $bucket)));
            foreach ($bucket as $witnesses) { $this->assertCount(2, $witnesses); }
        });
    }

    public static function portableCollations(): array { return [[false], [true]]; }

    #[DataProvider('portableCollations')]
    public function test_windowless_lookup_uses_engine_equality_for_each_original_requested_slot(bool $foldCase): void
    {
        $rule = $this->witnessRule();
        $rows = [];
        foreach (['K', 'k', 'K ', 'E', 'É'] as $index => $key) {
            $rows[] = $this->witnessRow('predicate', 10 + $index, $rule->id, $key);
        }
        $keys = ['K', 'k', 'K ', 'E', 'É', 'missing'];
        $this->withWitnessRows(PerformancePredicateRule::class, $rows, function () use ($keys, $rule, $foldCase) {
            $reader = new LedgerPreparationDependencies;
            (new \ReflectionProperty($reader, 'codes'))->setValue($reader, array_combine($keys, $keys));
            $expected = [];
            foreach ($keys as $key) {
                // The engine's own equality is the oracle, not PHP normalization/case folding.
                $expected[$key] = PerformancePredicateRule::where('pak_rule_set_id', $rule->id)
                    ->where('predicate_code', $key)->orderBy('id')->limit(2)->get()->map->getRawOriginal()->all();
                $this->assertSame(count($expected[$key]), (new ConversionPreviewDependencies)->predicateRules($rule->id, $key)->count());
            }
            $this->assertSame($foldCase ? [10, 11] : [11], array_column($expected['k'], 'id'));
            DB::enableQueryLog();
            DB::flushQueryLog();
            foreach ($keys as $key) {
                $this->assertSame($expected[$key], $reader->predicateRules($rule->id, $key)->map->getRawOriginal()->all());
            }
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            $this->assertCount(1, $queries);
            $this->assertWindowlessReads($queries);
        }, $foldCase);
    }

    public function test_windowless_reader_keeps_prepare_and_assess_compatible_and_read_only(): void
    {
        [$case, $run, $revision] = $this->fixture(6, true);
        $before = $this->state();
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $prepared = app(\App\Domain\Pak\Services\LedgerPostingPreparationService::class)->prepare($this->actor,
                \App\Domain\Pak\DTOs\LedgerPostingPreparationRequest::from(['pak_case_id' => $case->id, 'source_run_id' => $run->id]));
            $assessed = $this->assess($revision);
            $queries = DB::getQueryLog();
            $this->assertWindowlessReads($queries);
            $this->assertSame('UNCHANGED', $prepared->source_comparison);
            $this->assertSame($prepared->source_comparison, $assessed->source_comparison);
            $this->assertSame($prepared->source_assessment_fingerprint, $assessed->source_assessment_fingerprint);
            $this->assertSame(['SEMANTIC_NOOP'], $prepared->issue_codes);
            $this->assertFalse($prepared->allowed_initial);
            $this->assertFalse($prepared->allowed_rebuild);
            $this->assertTrue($assessed->usable_for_current_draft);
            $this->assertSame([], $assessed->issue_codes);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame($before, $this->state());
        $this->clean();
    }

    private function witnessRule(): PakRuleSet
    {
        return PakRuleSet::create(['code' => 'WITNESS', 'version' => '1', 'name' => 'Test witness rules',
            'created_by' => $this->actor->id, 'updated_by' => $this->actor->id]);
    }

    private function witnessRow(string $kind, int $id, int $rule, int|string $key): array
    {
        return ['id' => $id, 'pak_rule_set_id' => $rule] + ($kind === 'predicate'
            ? ['predicate_code' => $key, 'predicate_name' => 'Fixture', 'predicate_factor' => '1']
            : ['functional_level_id' => $key, 'annual_coefficient' => '25']);
    }

    private function witnessLookup(ConversionDependencyReader $reader, string $kind, int $rule, int|string $key): \Illuminate\Database\Eloquent\Collection
    {
        return $kind === 'predicate' ? $reader->predicateRules($rule, $key) : $reader->coefficientRules($rule, $key);
    }

    /** SQL-only corrupt-row fixtures: no temporary tables, DDL, constraint removal or production model changes. */
    private function withWitnessRows(string $model, array $rows, callable $assertions, bool $foldCase = false): void
    {
        $connection = DB::connection();
        $grammar = $connection->getQueryGrammar();
        $table = (new $model)->getTable();
        $sqlite = $connection->getDriverName() === 'sqlite';
        if (! $sqlite) {
            $modes = explode(',', strtoupper($connection->selectOne('SELECT @@SESSION.sql_mode AS modes')->modes));
            $this->assertContains('ONLY_FULL_GROUP_BY', $modes);
            $this->assertNotEmpty(array_intersect($modes, ['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES']));
        }
        $collation = $sqlite ? ($foldCase ? 'NOCASE' : 'BINARY') : ($foldCase ? 'utf8mb4_unicode_ci' : 'utf8mb4_bin');
        $selects = [];
        foreach ($rows as $row) {
            $columns = [];
            foreach ($row as $column => $value) {
                $literal = is_int($value) ? (string) $value : $connection->getPdo()->quote($value);
                $columns[] = $literal.($column === 'predicate_code' ? ' COLLATE '.$collation : '').' AS '.$grammar->wrap($column);
            }
            $selects[] = 'SELECT '.implode(', ', $columns);
        }
        $relation = '('.implode(' UNION ALL ', $selects).')';
        $replacement = function ($name) use ($table, $relation, $grammar) {
            foreach ([$table => $table, $table.' as child' => 'child', $table.' as earlier' => 'earlier'] as $from => $alias) {
                if ($name === $from) { return $relation.' AS '.$grammar->wrapTable($alias); }
            }
            return null;
        };
        // Both engines execute the actual lookup predicates; only its physical fixture relation is substituted.
        $fixtureGrammar = $sqlite ? new class($connection) extends SQLiteGrammar {
            public \Closure $fixture;
            public function wrapTable($table, $prefix = null) { return ($this->fixture)($table) ?? parent::wrapTable($table, $prefix); }
        } : new class($connection) extends MySqlGrammar {
            public \Closure $fixture;
            public function wrapTable($table, $prefix = null) { return ($this->fixture)($table) ?? parent::wrapTable($table, $prefix); }
        };
        $fixtureGrammar->fixture = $replacement;
        $connection->setQueryGrammar($fixtureGrammar);
        try {
            $connection->beginTransaction();
            $assertions();
            $this->assertSame(1, $connection->transactionLevel());
            $this->assertTrue($connection->getPdo()->inTransaction());
        } finally {
            if ($connection->transactionLevel() > 0) { $connection->rollBack(); }
            $connection->setQueryGrammar($grammar);
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->clean();
    }

    private function assertWindowlessReads(array $queries): void
    {
        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/\A\s*select\b/i', $query['query']);
            $this->assertDoesNotMatchRegularExpression('/\b(row_number|over|window|for update|lock in share mode)\b/i', $query['query']);
        }
    }

    private function cost(int $started, int $months, string $reader): array
    {
        $elapsed = (hrtime(true) - $started) / 1e6;
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        DB::flushQueryLog();
        $selects = array_filter($queries, fn ($q) => preg_match('/\A\s*(select|with)\b/i', $q['query']));
        $rules = array_filter($selects, fn ($q) => preg_match('/\b(pak_rule_sets|performance_predicate_rules|ak_coefficient_rules)\b/i', $q['query']));
        $history = array_filter($selects, fn ($q) => str_contains($q['query'], 'pak_ledger_revisions'));
        $cost = ['engine' => DB::connection()->getDriverName(), 'months' => $months, 'keys' => (int) ceil($months / 3),
            'reader' => $reader, 'rule_selects' => count($rules), 'total_selects' => count($selects),
            'history_selects' => count($history), 'elapsed_ms' => round($elapsed, 3)];
        fwrite(STDOUT, 'LEDGER_2C2_COST '.json_encode($cost, JSON_THROW_ON_ERROR).PHP_EOL);

        return $cost;
    }
}
