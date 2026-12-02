<?php

declare(strict_types=1);

namespace App\Domain\Pak\Services;

use App\Models\AkCoefficientRule;
use App\Models\PakRuleSet;
use App\Models\PerformancePredicateRule;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/** One prepare-owned snapshot only. No singleton, transaction ownership or business-rule resolution. */
final class LedgerPreparationDependencies extends ConversionPreviewDependencies
{
    private array $rules = [];

    private array $codes = [];

    private array $levels = [];

    private array $lookups = [];

    public function ruleSet(int $id): ?PakRuleSet
    {
        $this->ownedSnapshot();
        if (! array_key_exists($id, $this->rules)) {
            $this->rules[$id] = parent::ruleSet($id);
        }

        return $this->rules[$id] === null ? null : clone $this->rules[$id];
    }

    public function sourceCandidates(Closure $scope): Collection
    {
        $this->ownedSnapshot();
        $rows = parent::sourceCandidates($scope);
        foreach ($rows as $row) {
            // No eager validation: the accepted resolver owns failure precedence.
            $code = $row->getRawOriginal('predicate_code');
            if (is_string($code)) {
                $this->codes[$code] = $code;
            }
        }

        return $rows;
    }

    public function historyCandidates(Closure $scope): Collection
    {
        $this->ownedSnapshot();
        $rows = parent::historyCandidates($scope);
        foreach ($rows as $row) {
            if ($row->functional_level_id !== null) {
                $this->levels[(int) $row->functional_level_id] = (int) $row->functional_level_id;
            }
        }

        return $rows;
    }

    public function predicateRules(int $ruleSetId, string $predicateCode): Collection
    {
        $this->codes[$predicateCode] = $predicateCode;

        return $this->lookup(PerformancePredicateRule::class, 'predicate_code', $ruleSetId, $predicateCode, array_values($this->codes));
    }

    public function coefficientRules(int $ruleSetId, int $functionalLevelId): Collection
    {
        $this->levels[$functionalLevelId] = $functionalLevelId;

        return $this->lookup(AkCoefficientRule::class, 'functional_level_id', $ruleSetId, $functionalLevelId, array_values($this->levels));
    }

    private function lookup(string $model, string $column, int $ruleSetId, int|string $key, array $keys): Collection
    {
        $this->ownedSnapshot();
        $bucket = $model.':'.$ruleSetId;
        $missing = array_values(array_filter($keys, fn ($candidate) => ! array_key_exists($candidate, $this->lookups[$bucket] ?? [])));
        // Bound SQL bindings and materialized rows (<= 256 per batch), not regulatory key counts.
        // Keys come from the same evidence already read by Phase 02, never all child rules.
        foreach (array_chunk($missing, 128) as $batch) {
            $requests = null;
            foreach ($batch as $slot => $candidate) {
                $select = DB::query()->selectRaw('? as lookup_key, ? as lookup_slot', [$candidate, $slot]);
                $requests === null ? $requests = $select : $requests->unionAll($select);
                $this->lookups[$bucket][$candidate] = [];
            }
            $instance = new $model;
            $ranked = DB::table($instance->getTable().' as child')
                ->joinSub($requests, 'requested', fn ($join) => $join->on('child.'.$column, '=', 'requested.lookup_key'))
                ->where('child.pak_rule_set_id', $ruleSetId)
                ->select('child.*', 'requested.lookup_slot')
                ->selectRaw('ROW_NUMBER() OVER (PARTITION BY requested.lookup_slot ORDER BY child.id) AS lookup_rank');
            // SQL equality preserves each engine's collation semantics, including corrupt case variants.
            // Only the first two witnesses matter: 0/1/>1 classification remains resolver-owned.
            foreach (DB::query()->fromSub($ranked, 'ranked')->where('lookup_rank', '<=', 2)->orderBy('lookup_slot')->orderBy('lookup_rank')->get() as $row) {
                $attributes = (array) $row;
                $candidate = $batch[(int) $attributes['lookup_slot']];
                unset($attributes['lookup_slot'], $attributes['lookup_rank']);
                $this->lookups[$bucket][$candidate][] = $attributes;
            }
        }

        // Fresh model instances prevent a consumer from mutating the next lookup's cached evidence.
        return $model::hydrate($this->lookups[$bucket][$key]);
    }

    private function ownedSnapshot(): void
    {
        if (DB::transactionLevel() !== 1 || ! DB::connection()->getPdo()->inTransaction()) {
            throw new LogicException('Ledger dependency reader requires the owned snapshot.');
        }
    }
}
