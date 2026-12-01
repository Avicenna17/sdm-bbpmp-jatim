<?php

declare(strict_types=1);

namespace App\Domain\Pak\Queries;

use App\Domain\Pak\Authorization\PakLedgerAuthorization;
use App\Domain\Pak\DTOs\LedgerRevisionDetail;
use App\Domain\Pak\DTOs\LedgerRevisionSummary;
use App\Domain\Pak\Rules\LedgerHistoryIntegrity;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;
use RuntimeException;

final class LedgerQuery
{
    public function __construct(private readonly LedgerHistoryIntegrity $integrity) {}

    /** @return list<LedgerRevisionSummary> */
    public function revisions(?User $actor, mixed $caseId): array
    {
        $rows = $this->materialize($actor, $caseId, null, false);

        return array_map(fn (LedgerRevisionDetail $revision) => $revision->summary(), $this->integrity->validate($rows, $caseId));
    }

    public function find(?User $actor, mixed $caseId, mixed $revisionId): LedgerRevisionDetail
    {
        $rows = $this->materialize($actor, $caseId, $revisionId, true);
        foreach ($this->integrity->validate($rows, $caseId) as $revision) {
            if ($revision->id === $revisionId) {
                return $revision;
            }
        }

        // Exact target was found in the same materialized rows; never retarget or query again.
        throw ValidationException::withMessages(['ledger' => 'LEDGER_INTEGRITY_FAILURE']);
    }

    private function materialize(?User $actor, mixed $caseId, mixed $revisionId, bool $find): array
    {
        try {
            PakLedgerAuthorization::authorizeRead($actor);
            $this->target($caseId, 'pak_case_id');
            if ($find) {
                $this->target($revisionId, 'ledger_revision_id');
            }
            $columns = ['c.id as case_id', 'c.person_id as case_person_id', 'person.id as person_id',
                'creator.id as creator_id', 'p.id as predecessor_id', 'p.pak_case_id as predecessor_case_id',
                'p.revision_number as predecessor_number', 'rule.id as rule_id'];
            foreach (['r' => LedgerHistoryIntegrity::REVISION_COLUMNS, 'e' => LedgerHistoryIntegrity::ENTRY_COLUMNS,
                's' => LedgerHistoryIntegrity::SOURCE_COLUMNS] as $alias => $fields) {
                foreach ($fields as $field) {
                    $columns[] = $alias.'.'.$field.' as '.$alias.'_'.$field;
                }
            }
            // T01: exactly one non-locking statement; no transaction ownership or later integrity reads.
            $rows = DB::connection()->table('pak_cases as c')
                ->leftJoin('people as person', 'person.id', '=', 'c.person_id')
                ->leftJoin('pak_ledger_revisions as r', 'r.pak_case_id', '=', 'c.id')
                ->leftJoin('users as creator', 'creator.id', '=', 'r.created_by')
                ->leftJoin('pak_ledger_revisions as p', function (JoinClause $join) {
                    $join->on('p.id', '=', 'r.predecessor_revision_id')->on('p.pak_case_id', '=', 'c.id');
                })
                ->leftJoin('pak_credit_entries as e', 'e.pak_ledger_revision_id', '=', 'r.id')
                ->leftJoin('pak_conversion_runs as s', function (JoinClause $join) {
                    $join->on('s.id', '=', 'e.pak_conversion_run_id')->on('s.pak_case_id', '=', 'c.id')->on('s.person_id', '=', 'c.person_id');
                })
                ->leftJoin('pak_rule_sets as rule', 'rule.id', '=', 'e.source_rule_set_id')
                ->where('c.id', $caseId)->orderByDesc('r.revision_number')->orderByDesc('r.id')->orderBy('e.id')
                ->get($columns)->map(fn (object $row) => (array) $row)->all();
        } catch (PDOException) {
            // Includes QueryException. Never attach SQL/credentials as a previous exception or a domain diagnostic.
            throw new RuntimeException('LEDGER_QUERY_FAILED');
        }
        abort_if($rows === [], 404, 'LEDGER_TARGET_NOT_FOUND');
        if ($find) {
            $found = false;
            foreach ($rows as $row) {
                if ((is_int($row['r_id']) || is_string($row['r_id'])) && (string) $row['r_id'] === (string) $revisionId) {
                    $found = true;
                }
            }
            abort_unless($found, 404, 'LEDGER_TARGET_NOT_FOUND');
        }

        return $rows;
    }

    private function target(mixed $value, string $field): void
    {
        if (! is_int($value) || $value < 1) {
            throw ValidationException::withMessages([$field => 'INVALID_LEDGER_TARGET']);
        }
    }
}
