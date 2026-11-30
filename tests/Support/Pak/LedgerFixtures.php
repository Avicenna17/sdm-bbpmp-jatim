<?php

namespace Tests\Support\Pak;

use App\Models\PakConversionRun;
use App\Models\PakLedgerRevision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

trait LedgerFixtures
{
    use ConversionRunFixtures;

    protected function assertLedgerTestDatabaseIsDisposable(): void
    {
        $connection = DB::connection();
        // An explicit Phase 03A opt-in must never produce SQLite engine evidence.
        if (getenv('PAK_DISPOSABLE_DB') === 'sdm_pak_phase03a_test' || $connection->getDriverName() === 'mysql') {
            Phase03aMariaDbSafety::assertSafeConnection($connection);

            return;
        }
        if ($connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:') {
            return;
        }

        throw new \RuntimeException('Disposable database required.');
    }

    protected function persistedLedgerTestSnapshot(Model $model): array
    {
        // Compare every persisted column strictly; only key order is normalized.
        $snapshot = $model->fresh()->getRawOriginal();
        ksort($snapshot);

        return $snapshot;
    }

    // Structural fixtures only, not an authorized posting operation or a freshness proof.
    protected function revisionData(PakConversionRun $run, array $changes = []): array
    {
        return array_replace([
            'pak_case_id' => $run->pak_case_id, 'person_id' => $run->person_id,
            'revision_number' => 1, 'predecessor_revision_id' => null, 'revision_reason' => null,
            'captured_case_lock_version' => $run->pakCase->lock_version,
            'snapshot_schema_version' => 1, 'ledger_contract_version' => 1, 'created_by' => $run->created_by,
        ], $changes);
    }

    protected function entryData(PakLedgerRevision $revision, PakConversionRun $run, array $changes = []): array
    {
        return array_replace([
            'pak_ledger_revision_id' => $revision->id, 'component_type' => 'CONVERSION', 'pak_conversion_run_id' => $run->id,
            'source_revision_number' => $run->revision_number, 'source_rule_set_id' => $run->pak_rule_set_id,
            'source_dependency_fingerprint' => $run->dependency_fingerprint, 'source_snapshot_fingerprint' => $run->snapshot_fingerprint,
            'source_snapshot_schema_version' => $run->snapshot_schema_version, 'source_calculation_contract_version' => $run->calculation_contract_version,
            'source_rounding_profile' => $run->rounding_profile, 'source_rounding_version' => $run->rounding_version,
            'amount_numerator' => $run->total_numerator, 'amount_denominator' => $run->total_denominator,
            'coverage_start' => $run->requested_start->format('Y-m-d'), 'coverage_end' => $run->requested_end->format('Y-m-d'),
            'source_assessment_sequence' => 0, 'source_assessment_fingerprint' => str_repeat('c', 64),
        ], $changes);
    }
}
