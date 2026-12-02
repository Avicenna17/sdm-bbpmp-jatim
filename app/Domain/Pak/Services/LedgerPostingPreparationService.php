<?php

declare(strict_types=1);

namespace App\Domain\Pak\Services;

use App\Domain\Pak\Authorization\PakLedgerAuthorization;
use App\Domain\Pak\DTOs\ConversionPreviewRequest;
use App\Domain\Pak\DTOs\LedgerPostingPreparationRequest;
use App\Domain\Pak\DTOs\LedgerPostingPreparationResult;
use App\Domain\Pak\Queries\LedgerQuery;
use App\Domain\Pak\Rules\LedgerPersistenceValues;
use App\Domain\Pak\Rules\LedgerSourceIntegrityEvaluator;
use App\Models\PakCase;
use App\Models\PakConversionRun;
use App\Models\PakCreditEntry;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class LedgerPostingPreparationService
{
    public function prepare(User $actor, LedgerPostingPreparationRequest $request): LedgerPostingPreparationResult
    {
        $connection = DB::connection();
        $this->topLevel($connection);
        PakLedgerAuthorization::authorizeAssessment($actor);
        $this->topLevel($connection);
        $this->isolation($connection);
        $pdo = $connection->getPdo();
        $commitStarted = false;
        try {
            // Single attempt, including begin failures; never roll back a rejected caller transaction.
            $connection->beginTransaction();
            $result = $this->snapshot($actor, $request);
            $commitStarted = true;
            $connection->commit();
            if ($connection->transactionLevel() !== 0 || $pdo->inTransaction()) {
                throw new RuntimeException('LEDGER_PREPARATION_CLEANUP_FAILURE');
            }

            return $result;
        } catch (Throwable $error) {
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
                throw new RuntimeException('LEDGER_PREPARATION_CLEANUP_FAILURE');
            }
            if ($commitStarted) {
                throw new RuntimeException('LEDGER_PREPARATION_COMMIT_OUTCOME_UNCERTAIN');
            }
            if ($error instanceof HttpException && $error->getStatusCode() === 404 && $error->getMessage() === 'LEDGER_TARGET_NOT_FOUND') {
                throw $error;
            }
            if ($error instanceof ValidationException && in_array($error->errors(), [
                ['source' => ['LEDGER_SOURCE_INTEGRITY_FAILURE']], ['ledger' => ['LEDGER_INTEGRITY_FAILURE']],
            ], true)) {
                throw $error;
            }

            throw new RuntimeException('LEDGER_PREPARATION_TECHNICAL_FAILURE');
        }
    }

    private function snapshot(User $actor, LedgerPostingPreparationRequest $request): LedgerPostingPreparationResult
    {
        $case = PakCase::find($request->pak_case_id);
        $run = PakConversionRun::where('pak_case_id', $request->pak_case_id)->find($request->source_run_id);
        abort_if($case === null || $run === null, 404, 'LEDGER_TARGET_NOT_FOUND');
        $history = app(LedgerQuery::class)->revisions($actor, $case->id);
        $leaf = $history[0] ?? null;
        $validator = app(LedgerSourceIntegrityEvaluator::class);
        $saved = $validator->validate($case, $run);
        LedgerPersistenceValues::integer($case->getRawOriginal('lock_version'), 'case_version', 0, LedgerPersistenceValues::UNSIGNED_INTEGER_MAX);
        // The accepted Phase 03A lifecycle currently recognizes DRAFT and FINALIZED.
        // An unknown value is persisted state corruption, not CASE_NOT_DRAFT.
        if (! is_string($case->status)
            || ! in_array($case->status, ['DRAFT', 'FINALIZED'], true)) {
            $validator->reject();
        }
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
        $candidate = $tuple = null;
        if ($eligible) {
            $preview = app(ConversionOrchestrator::class)->build(new ConversionPreviewRequest($case->id,
                $run->getRawOriginal('requested_start'), $run->getRawOriginal('requested_end')), $reader);
            if ($assessment->current_dependency_fingerprint !== $preview->dependency_fingerprint
                || $assessment->current_snapshot_fingerprint !== $preview->snapshot_fingerprint) {
                throw new RuntimeException('Candidate A builds disagree.');
            }
            $validator->matchPreview($run, $saved, $preview);
            $candidate = $saved['amount'];
            $tuple = $validator->tuple($case, $run, $candidate);
        }
        $issues = [];
        if ($case->status !== 'DRAFT') {
            $issues[] = 'CASE_NOT_DRAFT';
        }
        if ($case->finalized_at !== null) {
            $issues[] = 'CASE_FINALIZED';
        }
        if ($run->status->value === 'REQUIRES_REVIEW') {
            $issues[] = 'SOURCE_REQUIRES_REVIEW';
        }
        if ($run->status->value === 'SUPERSEDED') {
            $issues[] = 'SOURCE_SUPERSEDED';
        }
        if (! $assessment->is_current_active) {
            $issues[] = 'SOURCE_NOT_ACTIVE';
        }
        if ($assessment->comparison === 'CHANGED') {
            $issues[] = 'SOURCE_CHANGED';
        } elseif ($assessment->comparison === 'UNASSESSABLE') {
            $issues[] = 'SOURCE_UNASSESSABLE';
        }
        $noop = false;
        if ($tuple !== null && $leaf !== null) {
            $entry = PakCreditEntry::where('pak_ledger_revision_id', $leaf->id)->sole();
            $old = ['component_type' => $entry->component_type, 'pak_case_id' => $case->id, 'person_id' => $case->person_id];
            foreach ($tuple as $key => $value) {
                if (array_key_exists($key, $old)) {
                    continue;
                }
                $raw = $entry->getRawOriginal($key);
                $old[$key] = is_int($value) ? LedgerPersistenceValues::integer($raw, $key, 1) : $raw;
            }
            $noop = $tuple === $old;
            if ($noop) {
                $issues[] = 'SEMANTIC_NOOP';
            }
        }
        sort($issues, SORT_STRING);
        $draft = $case->status === 'DRAFT' && $case->finalized_at === null;

        return new LedgerPostingPreparationResult($case->id, $case->lock_version, $case->status, $case->finalized_at !== null,
            $run->id, (int) $run->revision_number, $run->status->value, $assessment->comparison, $assessment->is_current_active,
            $assessment->assessment_sequence, $assessment->assessment_fingerprint, $leaf?->id, $leaf?->revision_number ?? 0,
            $candidate, $tuple['coverage_start'] ?? null, $tuple['coverage_end'] ?? null, $tuple,
            $draft && $eligible && $leaf === null, $draft && $eligible && $leaf !== null && ! $noop, $issues);
    }

    private function topLevel(Connection $connection): void
    {
        if ($connection->transactionLevel() !== 0 || $connection->getPdo()->inTransaction()) {
            throw new LogicException('LEDGER_PREPARATION_REQUIRES_TOP_LEVEL');
        }
    }

    private function isolation(Connection $connection): void
    {
        if ($connection->getDriverName() === 'sqlite') {
            return;
        }
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            throw new LogicException('LEDGER_PREPARATION_UNSUPPORTED_CONNECTION');
        }
        try {
            try {
                $isolation = $connection->getPdo()->query('SELECT @@session.transaction_isolation')->fetchColumn();
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? null) !== 1193) {
                    throw $error;
                }
                $isolation = $connection->getPdo()->query('SELECT @@session.tx_isolation')->fetchColumn();
            }
        } catch (Throwable) {
            throw new RuntimeException('LEDGER_PREPARATION_TECHNICAL_FAILURE');
        }
        if (! is_string($isolation) || strtoupper(str_replace('-', ' ', trim($isolation))) !== 'REPEATABLE READ') {
            throw new LogicException('LEDGER_PREPARATION_REQUIRES_REPEATABLE_READ');
        }
    }
}
