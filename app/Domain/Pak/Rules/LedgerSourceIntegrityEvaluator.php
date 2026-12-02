<?php

declare(strict_types=1);

namespace App\Domain\Pak\Rules;

use App\Domain\Pak\DTOs\ConversionPreview;
use App\Domain\Pak\DTOs\LedgerExactValue;
use App\Domain\Pak\Services\ConversionManifestBuilder as Manifest;
use App\Domain\Pak\Services\ConversionRoundingPolicy;
use App\Models\PakCase;
use App\Models\PakConversionRun;
use App\Models\PakConversionPeriod;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Illuminate\Validation\ValidationException;
use JsonException;

/** Transaction-neutral persisted evidence validator; never invokes model saving or current eligibility guards. */
final class LedgerSourceIntegrityEvaluator
{
    private const GROUPS = ['case_context', 'coverage', 'source_candidates', 'selected_sources', 'position_assignments', 'history_dependencies', 'rule_set', 'versions'];

    private const JSON_FIELDS = ['source_snapshot', 'position_snapshot', 'rule_snapshot', 'original_issues', 'calculation_trace'];

    public function validate(PakCase $case, PakConversionRun $run): array
    {
        try {
            return $this->saved($case, $run);
        } catch (ValidationException|JsonException|\InvalidArgumentException $error) {
            $this->reject();
        }
    }

    public function reject(): never
    {
        throw ValidationException::withMessages(['source' => 'LEDGER_SOURCE_INTEGRITY_FAILURE']);
    }

    private function check(bool $value): void
    {
        if (! $value) {
            $this->reject();
        }
    }

    private function saved(PakCase $case, PakConversionRun $run): array
    {
        $a = $run->getRawOriginal();
        foreach (['id', 'pak_case_id', 'person_id', 'pak_rule_set_id', 'revision_number', 'case_lock_version', 'created_by'] as $key) {
            LedgerPersistenceValues::integer($a[$key], $key, 1);
        }
        $this->check((int) $a['pak_case_id'] === $case->id && (int) $a['person_id'] === $case->person_id);
        // Rule ownership belongs to saved context; a changed/missing CURRENT case rule is assessed by Phase 02.
        $this->check($run->ruleSet()->exists());
        $this->check(in_array($a['status'], ['PREVIEW', 'REQUIRES_REVIEW', 'SUPERSEDED'], true));
        if ($a['status'] === 'SUPERSEDED') {
            $this->check($a['active_case_id'] === null && $a['superseded_at'] !== null && $a['superseded_by_user_id'] !== null);
        } else {
            $this->check((string) $a['active_case_id'] === (string) $case->id && $a['superseded_at'] === null && $a['superseded_by_user_id'] === null);
        }
        if ($a['predecessor_run_id'] === null) {
            $this->check((int) $a['revision_number'] === 1 && $a['revision_reason'] === null);
        } else {
            $previous = PakConversionRun::where('pak_case_id', $case->id)->where('person_id', $case->person_id)->find($a['predecessor_run_id']);
            $this->check($previous !== null && (int) $previous->revision_number + 1 === (int) $a['revision_number']
                && $previous->id !== $run->id && is_string($a['revision_reason']) && trim($a['revision_reason']) !== '');
        }
        foreach (['dependency_fingerprint', 'snapshot_fingerprint'] as $key) {
            LedgerPersistenceValues::fingerprint($a[$key], $key);
        }
        $versions = ['snapshot_schema_version' => ConversionPersistenceValues::SNAPSHOT_SCHEMA_VERSION,
            'calculation_contract_version' => ConversionPersistenceValues::CALCULATION_CONTRACT_VERSION,
            'rounding_profile' => ConversionRoundingPolicy::PROFILE, 'rounding_version' => ConversionRoundingPolicy::VERSION];
        foreach ($versions as $key => $expected) {
            $this->check(is_int($expected) ? LedgerPersistenceValues::integer($a[$key], $key) === $expected : $a[$key] === $expected);
        }
        $manifest = $this->json($a['dependency_manifest']);
        $this->check(! array_diff(self::GROUPS, array_keys($manifest)) && ! array_diff(array_keys($manifest), self::GROUPS));
        foreach (self::GROUPS as $group) {
            $this->check(is_array($manifest[$group]));
        }
        $this->same($versions, $manifest['versions']);
        $this->check(Manifest::hash($manifest) === $a['dependency_fingerprint']);
        foreach (['id' => 'pak_case_id', 'person_id' => 'person_id', 'pak_rule_set_id' => 'pak_rule_set_id'] as $key => $field) {
            $this->check(($manifest['case_context'][$key] ?? null) === (int) $a[$field]);
        }
        $this->check(($manifest['rule_set']['id'] ?? null) === (int) $a['pak_rule_set_id']);
        foreach (['requested_start', 'requested_end'] as $field) {
            ConversionPersistenceValues::date($a[$field], $field);
            $this->check(($manifest['case_context'][$field] ?? null) === $a[$field]);
        }
        $this->check($a['requested_start'] <= $a['requested_end']);
        $issues = $this->json($a['original_issues']);
        $this->issues($issues);
        $complete = $issues === [];
        $this->check($a['status'] !== 'PREVIEW' || $complete);
        $total = $this->amount($a['total_numerator'], $a['total_denominator']);
        $this->check($complete === ($total !== null));
        $trace = $this->json($a['calculation_trace']);
        $this->check(is_bool($trace['coverage_complete'] ?? null)
            && ($manifest['coverage']['complete'] ?? null) === $trace['coverage_complete']);
        $periods = $run->periods()->with(['evaluation', 'sourcePositionHistory', 'positionHistory', 'functionalLevel', 'predicateRule', 'coefficientRule'])->orderBy('line_number')->get();
        $this->same(['line_count' => $periods->count(), 'coverage_complete' => $trace['coverage_complete']], $trace);
        $rows = $fingerprintLines = $months = [];
        $sum = BigRational::zero();
        foreach ($periods as $index => $period) {
            $row = $this->period($period, $run);
            $this->check($row['line_number'] === $index + 1);
            $lineMonths = $this->months($row['period_start'], $row['period_end']);
            $this->check(count($lineMonths) === $row['month_count'] && $row['period_start'] >= $a['requested_start'] && $row['period_end'] <= $a['requested_end']);
            array_push($months, ...$lineMonths);
            $lineAmount = $this->amount($row['result_numerator'], $row['result_denominator']);
            $this->issues($row['original_issues']);
            $this->check(($lineAmount !== null) === ($row['original_issues'] === []));
            if ($complete) {
                $this->check($lineAmount !== null);
                $sum = $sum->plus(BigRational::ofFraction($lineAmount->numerator, $lineAmount->denominator));
            }
            if ($lineAmount !== null) {
                $this->snapshotEvidence($row, $manifest, $lineMonths);
            } else {
                // Diagnostic rows may legitimately have partial evidence and a NULL amount.
                // They still require provenance/trace equality with the persisted manifest.
                $this->diagnosticEvidence($row, $manifest, $lineMonths);
            }
            $fingerprintLines[] = ['months' => $lineMonths, 'evaluation_id' => $row['performance_evaluation_id'],
                'history_id' => $row['employee_position_history_id'], 'predicate_rule_id' => $row['performance_predicate_rule_id'],
                'coefficient_rule_id' => $row['ak_coefficient_rule_id'], 'predicate_factor' => $row['predicate_factor'],
                'annual_coefficient' => $row['annual_coefficient'], 'exact' => $lineAmount === null ? null : get_object_vars($lineAmount), 'issues' => $row['original_issues']];
            $rows[] = $row;
        }
        if ($complete) {
            $this->check($periods->isNotEmpty() && $months === $this->months($a['requested_start'], $a['requested_end']));
            $this->check($sum->isEqualTo(BigRational::ofFraction($total->numerator, $total->denominator)));
        } elseif ($months !== []) {
            $this->check($months === ($manifest['coverage']['months'] ?? null));
        }
        $this->check(Manifest::hash(['dependencies' => $manifest, 'lines' => $fingerprintLines,
            'total' => $total === null ? null : get_object_vars($total), 'issues' => $issues]) === $a['snapshot_fingerprint']);

        return ['manifest' => $manifest, 'issues' => $issues, 'trace' => $trace, 'periods' => $rows, 'amount' => $total];
    }

    private function period(PakConversionPeriod $period, PakConversionRun $run): array
    {
        $a = $period->getRawOriginal();
        $out = [];
        foreach (['line_number', 'month_count'] as $key) {
            $out[$key] = LedgerPersistenceValues::integer($a[$key], $key, 1);
        }
        foreach (['period_start', 'period_end', 'result_numerator', 'result_denominator'] as $key) {
            $out[$key] = $a[$key];
        }
        foreach (['performance_evaluation_id' => 'evaluation', 'source_position_history_id' => 'sourcePositionHistory',
            'employee_position_history_id' => 'positionHistory', 'functional_level_id' => 'functionalLevel',
            'performance_predicate_rule_id' => 'predicateRule', 'ak_coefficient_rule_id' => 'coefficientRule'] as $key => $relation) {
            $out[$key] = $a[$key] === null ? null : LedgerPersistenceValues::integer($a[$key], $key, 1);
            $dependency = $period->getRelation($relation);
            $this->check($a[$key] === null || $dependency !== null);
            if ($dependency !== null && in_array($relation, ['evaluation', 'sourcePositionHistory', 'positionHistory'], true)) {
                $this->check((int) $dependency->person_id === (int) $run->person_id);
            }
            if ($dependency !== null && in_array($relation, ['predicateRule', 'coefficientRule'], true)) {
                $this->check((int) $dependency->pak_rule_set_id === (int) $run->pak_rule_set_id);
            }
        }
        foreach (['predicate_factor', 'annual_coefficient'] as $key) {
            $out[$key] = $a[$key] === null ? null : $this->decimal($a[$key], $key, $period->getConnection()->getDriverName());
        }
        foreach (self::JSON_FIELDS as $key) {
            $out[$key] = $a[$key] === null && str_ends_with($key, '_snapshot') ? null : $this->json($a[$key]);
        }
        // persistRun() derives the FK and JSON from the SAME selected source object.
        // This invariant applies to PREVIEW, REQUIRES_REVIEW, and SUPERSEDED, even
        // when assessment later classifies the current dependencies as CHANGED.
        if ($out['source_snapshot'] === null) {
            $this->check($out['performance_evaluation_id'] === null
                && $out['source_position_history_id'] === null);
        } else {
            $source = $out['source_snapshot'];
            $this->check(array_key_exists('evaluation_id', $source)
                && array_key_exists('history_id', $source)
                && array_key_exists('person_id', $source)
                && $source['evaluation_id'] === $out['performance_evaluation_id']
                && $source['history_id'] === $out['source_position_history_id']
                && $source['person_id'] === (int) $run->person_id);
        }
        if ($out['position_snapshot'] === null) {
            $this->check($out['employee_position_history_id'] === null
                && $out['functional_level_id'] === null);
        } else {
            $position = $out['position_snapshot'];
            $this->check(array_key_exists('history_id', $position)
                && array_key_exists('person_id', $position)
                && array_key_exists('functional_level_id', $position)
                && $position['history_id'] === $out['employee_position_history_id']
                && $position['person_id'] === (int) $run->person_id
                && $position['functional_level_id'] === $out['functional_level_id']);
        }
        if ($out['result_numerator'] !== null) {
            foreach (['performance_evaluation_id', 'employee_position_history_id', 'functional_level_id', 'performance_predicate_rule_id',
                'ak_coefficient_rule_id', 'predicate_factor', 'annual_coefficient', 'source_snapshot', 'position_snapshot', 'rule_snapshot'] as $key) {
                $this->check($out[$key] !== null);
            }
            $this->check(($out['source_snapshot']['evaluation_id'] ?? null) === $out['performance_evaluation_id']
                && ($out['source_snapshot']['person_id'] ?? null) === (int) $run->person_id
                && ($out['position_snapshot']['history_id'] ?? null) === $out['employee_position_history_id']
                && ($out['position_snapshot']['person_id'] ?? null) === (int) $run->person_id
                && ($out['position_snapshot']['functional_level_id'] ?? null) === $out['functional_level_id']);
            $this->check(($out['rule_snapshot']['predicate']['childRuleId'] ?? null) === $out['performance_predicate_rule_id']
                && ($out['rule_snapshot']['coefficient']['childRuleId'] ?? null) === $out['ak_coefficient_rule_id']
                && ($out['rule_snapshot']['predicate']['ruleSetId'] ?? null) === (int) $run->pak_rule_set_id
                && ($out['rule_snapshot']['coefficient']['ruleSetId'] ?? null) === (int) $run->pak_rule_set_id
                && ($out['rule_snapshot']['coefficient']['functionalLevelId'] ?? null) === $out['functional_level_id']);
            $this->check(($out['rule_snapshot']['predicate']['predicateFactor'] ?? null) === $out['predicate_factor']
                && ($out['rule_snapshot']['coefficient']['annualCoefficient'] ?? null) === $out['annual_coefficient']);
        }

        return $out;
    }

    private function snapshotEvidence(array $row, array $manifest, array $months): void
    {
        $sources = array_column($manifest['source_candidates']['items'] ?? [], null, 'id');
        $histories = array_column($manifest['history_dependencies']['items'] ?? [], null, 'id');
        $assignments = array_column($manifest['position_assignments']['items'] ?? [], null, 'month');
        $selections = array_column($manifest['selected_sources']['items'] ?? [], null, 'month');
        $lookups = array_column($manifest['rule_set']['children']['lookups'] ?? [], null, 'month');
        $source = $sources[$row['performance_evaluation_id']] ?? null;
        $history = $histories[$row['employee_position_history_id']] ?? null;
        $this->check(is_array($source) && is_array($history));
        foreach (['person_id', 'performance_year', 'evaluation_type', 'predicate_code', 'source_identity_fingerprint',
            'content_fingerprint', 'coverage_start', 'coverage_end', 'source_reference', 'source_date'] as $field) {
            $this->check(array_key_exists($field, $source) && array_key_exists($field, $row['source_snapshot']));
            $this->same($source[$field], $row['source_snapshot'][$field]);
        }
        foreach (['person_id', 'tmt_start', 'tmt_end', 'position_name', 'position_type', 'functional_position_id', 'functional_level_id',
            'sk_number', 'sk_date', 'source', 'source_ref', 'verified_by', 'verified_at'] as $field) {
            $this->check(array_key_exists($field, $history) && array_key_exists($field, $row['position_snapshot']));
            $this->same($history[$field], $row['position_snapshot'][$field]);
        }
        $this->same($months, $row['source_snapshot']['applied_months'] ?? null);
        $this->check(($row['position_snapshot']['month'] ?? null) === $months[0]);
        foreach ($months as $month) {
            $selection = $selections[$month] ?? [];
            $position = $assignments[$month] ?? [];
            $lookup = $lookups[$month] ?? [];
            $this->check(($selection['evaluation_id'] ?? null) === $row['performance_evaluation_id']
                && ($position['history_id'] ?? null) === $row['employee_position_history_id']);
            $this->same(['predicate' => $lookup['predicate'] ?? null, 'coefficient' => $lookup['coefficient'] ?? null], $row['rule_snapshot']);
            $this->same($position['coverage_history_ids'] ?? null, $row['position_snapshot']['coverage_history_ids'] ?? null);
            $this->same(['regime' => $position['regime_evidence'] ?? null, 'source_reason' => $selection['selection_reason'] ?? null,
                'position_reason' => $position['selection_reason'] ?? null], $row['calculation_trace']);
        }
    }

    /**
     * Diagnostics are not failed previews to be silently trusted. Compare every
     * available evidence object to the SAME saved dependency manifest while
     * accepting genuinely absent source/position/rule objects on review rows.
     */
    private function diagnosticEvidence(array $row, array $manifest, array $months): void
    {
        $sources = array_column($manifest['source_candidates']['items'] ?? [], null, 'id');
        $histories = array_column($manifest['history_dependencies']['items'] ?? [], null, 'id');
        $selections = array_column($manifest['selected_sources']['items'] ?? [], null, 'month');
        $assignments = array_column($manifest['position_assignments']['items'] ?? [], null, 'month');
        $lookups = array_column($manifest['rule_set']['children']['lookups'] ?? [], null, 'month');

        $sourceSnapshot = $row['source_snapshot'];
        $positionSnapshot = $row['position_snapshot'];
        $ruleSnapshot = $row['rule_snapshot'];
        $trace = $row['calculation_trace'];

        if ($sourceSnapshot !== null) {
            $source = $sources[$row['performance_evaluation_id']] ?? null;
            $this->check(is_array($source));
            foreach (['person_id', 'performance_year', 'evaluation_type', 'predicate_code',
                'source_identity_fingerprint', 'content_fingerprint', 'coverage_start', 'coverage_end',
                'source_reference', 'source_date'] as $field) {
                $this->check(array_key_exists($field, $source) && array_key_exists($field, $sourceSnapshot));
                $this->same($source[$field], $sourceSnapshot[$field]);
            }
            $this->same($months, $sourceSnapshot['applied_months'] ?? null);
        }

        if ($positionSnapshot !== null) {
            $history = $histories[$row['employee_position_history_id']] ?? null;
            $this->check(is_array($history));
            foreach (['person_id', 'tmt_start', 'tmt_end', 'position_name', 'position_type',
                'functional_position_id', 'functional_level_id', 'sk_number', 'sk_date',
                'source', 'source_ref', 'verified_by', 'verified_at'] as $field) {
                $this->check(array_key_exists($field, $history) && array_key_exists($field, $positionSnapshot));
                $this->same($history[$field], $positionSnapshot[$field]);
            }
            $this->check(($positionSnapshot['month'] ?? null) === $months[0]);
        }

        if ($ruleSnapshot === null) {
            // Both child resolvers must have returned no effective rule object.
            $this->check($row['performance_predicate_rule_id'] === null
                && $row['ak_coefficient_rule_id'] === null
                && $row['predicate_factor'] === null
                && $row['annual_coefficient'] === null);
        } else {
            $this->check(array_keys($ruleSnapshot) === ['predicate', 'coefficient']
                || array_keys($ruleSnapshot) === ['coefficient', 'predicate']);
            $predicate = $ruleSnapshot['predicate'];
            $coefficient = $ruleSnapshot['coefficient'];
            $this->check(($predicate === null || is_array($predicate))
                && ($coefficient === null || is_array($coefficient))
                && ($predicate !== null || $coefficient !== null));
            $this->check(($predicate['childRuleId'] ?? null) === $row['performance_predicate_rule_id']
                && ($coefficient['childRuleId'] ?? null) === $row['ak_coefficient_rule_id']
                && ($predicate['predicateFactor'] ?? null) === $row['predicate_factor']
                && ($coefficient['annualCoefficient'] ?? null) === $row['annual_coefficient']
                && ($predicate === null || ($predicate['ruleSetId'] ?? null) === ($manifest['rule_set']['id'] ?? null))
                && ($coefficient === null || ($coefficient['ruleSetId'] ?? null) === ($manifest['rule_set']['id'] ?? null)));
            if ($coefficient !== null) {
                $this->check(($coefficient['functionalLevelId'] ?? null) === $row['functional_level_id']);
            }
        }

        foreach ($months as $month) {
            $selection = $selections[$month] ?? null;
            $assignment = $assignments[$month] ?? null;
            $lookup = $lookups[$month] ?? null;
            $this->check($selection === null || is_array($selection));
            $this->check($assignment === null || is_array($assignment));
            $this->check($lookup === null || is_array($lookup));

            if ($sourceSnapshot === null) {
                $this->check($selection === null);
            } else {
                $this->check($selection !== null
                    && ($selection['evaluation_id'] ?? null) === $row['performance_evaluation_id']);
                foreach (['predicate_code', 'history_id', 'history_proof_method', 'selection_reason'] as $field) {
                    $this->check(array_key_exists($field, $selection) && array_key_exists($field, $sourceSnapshot));
                    $this->same($selection[$field], $sourceSnapshot[$field]);
                }
            }

            if ($positionSnapshot === null) {
                $this->check($assignment === null);
            } else {
                $this->check($assignment !== null
                    && ($assignment['history_id'] ?? null) === $row['employee_position_history_id']
                    && ($assignment['functional_level_id'] ?? null) === $row['functional_level_id']);
                $this->same($assignment['coverage_history_ids'] ?? null,
                    $positionSnapshot['coverage_history_ids'] ?? null);
                $this->same($assignment['selection_reason'] ?? null,
                    $positionSnapshot['selection_reason'] ?? null);
            }

            $this->same(['predicate' => $lookup['predicate'] ?? null,
                'coefficient' => $lookup['coefficient'] ?? null],
                $ruleSnapshot ?? ['predicate' => null, 'coefficient' => null]);
            $this->same(['regime' => $assignment['regime_evidence'] ?? null,
                'source_reason' => $selection['selection_reason'] ?? null,
                'position_reason' => $assignment['selection_reason'] ?? null], $trace);
        }
    }

    /** Full saved projection equality, not fingerprint-only approval. */
    public function matchPreview(PakConversionRun $run, array $saved, ConversionPreview $preview): void
    {
        $this->check($preview->issues === [] && $preview->coverage->is_complete && $preview->exact_total !== null
            && $preview->dependency_fingerprint === $run->dependency_fingerprint && $preview->snapshot_fingerprint === $run->snapshot_fingerprint);
        $this->same($saved['manifest'], $preview->dependencies->groups);
        $this->same($saved['issues'], $preview->issues);
        $this->same(get_object_vars($saved['amount']), Manifest::rational($preview->exact_total));
        $this->check(count($saved['periods']) === count($preview->lines));
        foreach ($preview->lines as $index => $line) {
            $last = $line->months[array_key_last($line->months)];
            $this->same($saved['periods'][$index], [
                'line_number' => $index + 1, 'month_count' => count($line->months),
                'period_start' => $line->months[0].'-01', 'period_end' => (new \DateTimeImmutable($last.'-01'))->format('Y-m-t'),
                'result_numerator' => $line->exact === null ? null : (string) $line->exact->getNumerator(),
                'result_denominator' => $line->exact === null ? null : (string) $line->exact->getDenominator(),
                'performance_evaluation_id' => $line->source?->evaluation_id, 'source_position_history_id' => $line->source?->history_id,
                'employee_position_history_id' => $line->position?->history_id, 'functional_level_id' => $line->position?->functional_level_id,
                'performance_predicate_rule_id' => $line->predicate?->childRuleId, 'ak_coefficient_rule_id' => $line->coefficient?->childRuleId,
                'predicate_factor' => $line->predicate?->predicateFactor, 'annual_coefficient' => $line->coefficient?->annualCoefficient,
                'source_snapshot' => $line->source === null ? null : array_replace(get_object_vars($line->source), ['evaluation_type' => $line->source->evaluation_type->value]),
                'position_snapshot' => $line->position === null ? null : get_object_vars($line->position),
                'rule_snapshot' => $line->predicate === null && $line->coefficient === null ? null : [
                    'predicate' => $line->predicate === null ? null : get_object_vars($line->predicate),
                    'coefficient' => $line->coefficient === null ? null : get_object_vars($line->coefficient)],
                'original_issues' => $line->issues, 'calculation_trace' => ['regime' => $line->regime === null ? null : get_object_vars($line->regime),
                    'source_reason' => $line->source?->selection_reason, 'position_reason' => $line->position?->selection_reason],
            ]);
        }
    }

    public function tuple(PakCase $case, PakConversionRun $run, LedgerExactValue $amount): array
    {
        return ['component_type' => 'CONVERSION', 'pak_case_id' => $case->id, 'person_id' => $case->person_id,
            'pak_conversion_run_id' => $run->id, 'source_revision_number' => (int) $run->revision_number, 'source_rule_set_id' => (int) $run->pak_rule_set_id,
            'source_dependency_fingerprint' => $run->dependency_fingerprint, 'source_snapshot_fingerprint' => $run->snapshot_fingerprint,
            'source_snapshot_schema_version' => (int) $run->snapshot_schema_version, 'source_calculation_contract_version' => (int) $run->calculation_contract_version,
            'source_rounding_profile' => $run->rounding_profile, 'source_rounding_version' => (int) $run->rounding_version,
            'coverage_start' => $run->getRawOriginal('requested_start'), 'coverage_end' => $run->getRawOriginal('requested_end'),
            'amount_numerator' => $amount->numerator, 'amount_denominator' => $amount->denominator];
    }

    private function amount(mixed $n, mixed $d): ?LedgerExactValue
    {
        return $n === null && $d === null ? null : LedgerExactValue::from($n, $d);
    }

    private function json(mixed $raw): array
    {
        $this->check(is_string($raw));
        $value = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $this->check(is_array($value));
        Manifest::canonical($value);

        return $value;
    }

    private function issues(array $issues): void
    {
        $this->check(array_is_list($issues));
        foreach ($issues as $issue) {
            $this->check(is_array($issue) && in_array($issue['issue_code'] ?? null, ConversionSaveability::REVIEW_CODES, true));
        }
    }

    private function months(string $from, string $until): array
    {
        $start = ConversionPersistenceValues::date($from, 'period');
        $end = ConversionPersistenceValues::date($until, 'period');
        $this->check($start <= $end && $start->format('d') === '01' && $end->format('d') === $end->format('t'));
        $months = [];
        for ($date = $start; $date <= $end; $date = $date->modify('+1 month')) {
            $months[] = $date->format('Y-m');
        }

        return $months;
    }

    private function same(mixed $left, mixed $right): void
    {
        $this->check(Manifest::canonical($left) === Manifest::canonical($right));
    }

    private function decimal(mixed $value, string $field, string $driver): string
    {
        // SQLite numeric hydration only; no rounded Eloquent decimal cast or float calculation.
        if ($driver === 'sqlite' && (is_int($value) || is_float($value))) {
            $value = (string) BigDecimal::of(json_encode($value, JSON_THROW_ON_ERROR));
        }

        return $field === 'predicate_factor' ? ConversionRuleValues::predicateFactor($value) : ConversionRuleValues::annualCoefficient($value);
    }
}
