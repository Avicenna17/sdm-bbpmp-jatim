<?php

declare(strict_types=1);

namespace App\Domain\Pak\Services;

use App\Domain\Pak\Authorization\PakLedgerAuthorization;
use App\Domain\Pak\DTOs\ConversionPreviewRequest;
use App\Domain\Pak\DTOs\LedgerDerivedAssessmentRequest;
use App\Domain\Pak\DTOs\LedgerDerivedAssessmentResult;
use App\Domain\Pak\Queries\LedgerQuery;
use App\Domain\Pak\Rules\LedgerPersistenceValues;
use App\Domain\Pak\Rules\LedgerSourceIntegrityEvaluator;
use App\Models\PakCase;
use App\Models\PakConversionRun;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class LedgerDerivedAssessmentService
{
    public function assess(User $actor, LedgerDerivedAssessmentRequest $request): LedgerDerivedAssessmentResult
    {
        // Request construction precedes this boundary. Preflight never cleans up a caller's transaction.
        $connection = $this->preflight($actor);
        $pdo = $connection->getPdo();
        $commitStarted = false;
        try {
            $connection->beginTransaction();
            $result = $this->snapshot($actor, $request);
            $commitStarted = true;
            $connection->commit();
            if ($connection->transactionLevel() !== 0 || $pdo->inTransaction()) {
                throw new RuntimeException('LEDGER_ASSESSMENT_CLEANUP_FAILURE');
            }

            return $result;
        } catch (Throwable $error) {
            $this->cleanup($connection, $pdo);
            if ($commitStarted) {
                // No replay and no promise that a failed commit was rolled back.
                throw new RuntimeException('LEDGER_ASSESSMENT_COMMIT_OUTCOME_UNCERTAIN');
            }
            if ($error instanceof HttpException) {
                if ($error->getStatusCode() === 403) {
                    abort(403);
                }
                if ($error->getStatusCode() === 404 && $error->getMessage() === 'LEDGER_TARGET_NOT_FOUND') {
                    abort(404, 'LEDGER_TARGET_NOT_FOUND');
                }
            }
            if ($error instanceof ValidationException && in_array($error->errors(), [
                ['ledger' => ['LEDGER_INTEGRITY_FAILURE']], ['source' => ['LEDGER_SOURCE_INTEGRITY_FAILURE']],
            ], true)) {
                throw $error;
            }

            throw new RuntimeException('LEDGER_ASSESSMENT_TECHNICAL_FAILURE');
        }
    }

    private function preflight(User $actor): Connection
    {
        try {
            $connection = DB::connection();
            $this->topLevel($connection);
            PakLedgerAuthorization::authorizeAssessment($actor);
            $this->topLevel($connection);
            $this->isolation($connection);

            return $connection;
        } catch (HttpException $error) {
            if ($error->getStatusCode() === 403) {
                abort(403);
            }
            throw new RuntimeException('LEDGER_ASSESSMENT_TECHNICAL_FAILURE');
        } catch (LogicException $error) {
            if (in_array($error->getMessage(), ['LEDGER_ASSESSMENT_REQUIRES_TOP_LEVEL',
                'LEDGER_ASSESSMENT_UNSUPPORTED_CONNECTION', 'LEDGER_ASSESSMENT_REQUIRES_REPEATABLE_READ'], true)) {
                throw new LogicException($error->getMessage());
            }
            throw new RuntimeException('LEDGER_ASSESSMENT_TECHNICAL_FAILURE');
        } catch (Throwable) {
            throw new RuntimeException('LEDGER_ASSESSMENT_TECHNICAL_FAILURE');
        }
    }

    private function snapshot(User $actor, LedgerDerivedAssessmentRequest $request): LedgerDerivedAssessmentResult
    {
        $query = app(LedgerQuery::class);
        // Missing/foreign exact target has precedence over a corrupt case history.
        $detail = $query->find($actor, $request->pak_case_id, $request->ledger_revision_id);
        $history = $query->revisions($actor, $request->pak_case_id);
        $leaf = $history[0] ?? null;
        if ($leaf === null) {
            throw ValidationException::withMessages(['ledger' => 'LEDGER_INTEGRITY_FAILURE']);
        }
        $case = PakCase::find($detail->pak_case_id);
        $validator = app(LedgerSourceIntegrityEvaluator::class);
        if ($case === null) {
            throw ValidationException::withMessages(['ledger' => 'LEDGER_INTEGRITY_FAILURE']);
        }
        // The accepted history reader already verified this typed source reference and ownership.
        $run = PakConversionRun::where('pak_case_id', $case->id)->where('person_id', $case->person_id)
            ->find($detail->entry->pak_conversion_run_id);
        if ($run === null) {
            $validator->reject();
        }
        $saved = $validator->validate($case, $run);
        try {
            $caseVersion = LedgerPersistenceValues::integer($case->getRawOriginal('lock_version'), 'case_version', 0, LedgerPersistenceValues::UNSIGNED_INTEGER_MAX);
        } catch (ValidationException) {
            $validator->reject();
        }
        if (! is_string($case->status) || ! in_array($case->status, ['DRAFT', 'FINALIZED'], true)) {
            $validator->reject();
        }

        // 2C-A02: one new reader per assess-owned snapshot, shared only by these two builds.
        $reader = new LedgerPreparationDependencies;
        try {
            $assessment = app(ConversionAssessmentBuilder::class)->build($case, $run, $reader);
        } catch (ValidationException $error) {
            if ($error->errors() === ['review_assessment' => ['REVIEW_ASSESSMENT_INTEGRITY_ERROR']]) {
                $validator->reject();
            }
            throw $error;
        }
        $eligible = $run->status->value === 'PREVIEW' && $assessment->is_current_active && $assessment->comparison === 'UNCHANGED';
        if ($eligible) {
            $preview = app(ConversionOrchestrator::class)->build(new ConversionPreviewRequest($case->id,
                $run->getRawOriginal('requested_start'), $run->getRawOriginal('requested_end')), $reader);
            if ($assessment->current_dependency_fingerprint !== $preview->dependency_fingerprint
                || $assessment->current_snapshot_fingerprint !== $preview->snapshot_fingerprint) {
                throw new RuntimeException('LEDGER_ASSESSMENT_TECHNICAL_FAILURE');
            }
            $validator->matchPreview($run, $saved, $preview);
        }
        $latest = $detail->id === $leaf->id;
        $finalized = $case->finalized_at !== null;
        $conditions = [
            'CASE_NOT_DRAFT' => $case->status !== 'DRAFT',
            'CASE_FINALIZED' => $finalized,
            'SOURCE_REQUIRES_REVIEW' => $run->status->value === 'REQUIRES_REVIEW',
            'SOURCE_SUPERSEDED' => $run->status->value === 'SUPERSEDED',
            'SOURCE_NOT_ACTIVE' => ! $assessment->is_current_active,
            'SOURCE_CHANGED' => $assessment->comparison === 'CHANGED',
            'SOURCE_UNASSESSABLE' => $assessment->comparison === 'UNASSESSABLE',
            'NOT_LATEST_REVISION' => ! $latest,
        ];
        $issues = array_keys(array_filter($conditions));
        sort($issues, SORT_STRING);

        return new LedgerDerivedAssessmentResult(
            $case->id, $detail->id, $detail->revision_number, $leaf->id, $leaf->revision_number,
            $caseVersion, $case->status, $finalized, $run->id, (int) $run->revision_number,
            $run->status->value, $assessment->comparison, $assessment->is_current_active,
            $assessment->assessment_sequence, $assessment->assessment_fingerprint,
            $latest, $eligible, $latest && $eligible && $case->status === 'DRAFT' && ! $finalized, $issues,
        );
    }

    private function topLevel(Connection $connection): void
    {
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('LEDGER_ASSESSMENT_REQUIRES_TOP_LEVEL');
        }
    }

    private function isolation(Connection $connection): void
    {
        if ($connection->getDriverName() === 'sqlite') {
            return;
        }
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new LogicException('LEDGER_ASSESSMENT_UNSUPPORTED_CONNECTION');
        }
        try {
            $isolation = $connection->getPdo()->query('SELECT @@session.transaction_isolation')->fetchColumn();
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) !== 1193) {
                throw $error;
            }
            $isolation = $connection->getPdo()->query('SELECT @@session.tx_isolation')->fetchColumn();
        }
        if (! is_string($isolation) || strtoupper(str_replace('-', ' ', trim($isolation))) !== 'REPEATABLE READ') {
            throw new LogicException('LEDGER_ASSESSMENT_REQUIRES_REPEATABLE_READ');
        }
    }

    private function cleanup(Connection $connection, PDO $pdo): void
    {
        try {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack(0);
            }
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($connection->transactionLevel() !== 0 || $pdo->inTransaction()) {
                throw new RuntimeException;
            }
        } catch (Throwable) {
            throw new RuntimeException('LEDGER_ASSESSMENT_CLEANUP_FAILURE');
        }
    }
}
