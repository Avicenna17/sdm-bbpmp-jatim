<?php

namespace App\Models;

use App\Domain\Pak\DTOs\LedgerExactValue;
use App\Domain\Pak\Enums\ConversionRunStatus;
use App\Domain\Pak\Rules\ConversionPersistenceValues;
use App\Domain\Pak\Rules\LedgerPersistenceValues as Values;
use App\Domain\Pak\Services\ConversionRoundingPolicy;

class PakCreditEntry extends PakModel
{
    public $timestamps = false;

    public function setAttribute($key, $value)
    {
        if (in_array($key, ['coverage_start', 'coverage_end'], true)) {
            if (! is_string($value)) {
                Values::reject($key);
            }
            ConversionPersistenceValues::date($value, $key);
            $this->attributes[$key] = $value;

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    protected function casts(): array
    {
        return ['coverage_start' => 'date', 'coverage_end' => 'date'];
    }

    protected static function booted(): void
    {
        parent::booted();
        static::saving(function (self $entry) {
            if ($entry->exists) {
                if ($entry->isDirty()) {
                    Values::reject('snapshot');
                }

                return;
            }
            $a = $entry->getAttributes();
            if (($a['component_type'] ?? null) !== 'CONVERSION') {
                Values::reject('component_type');
            }
            foreach (['pak_ledger_revision_id', 'pak_conversion_run_id', 'source_rule_set_id'] as $field) {
                Values::integer($a[$field] ?? null, $field, 1);
            }
            Values::integer($a['source_revision_number'] ?? null, 'source_revision_number', 1, Values::UNSIGNED_INTEGER_MAX);
            Values::integer($a['source_snapshot_schema_version'] ?? null, 'source_snapshot_schema_version', ConversionPersistenceValues::SNAPSHOT_SCHEMA_VERSION, ConversionPersistenceValues::SNAPSHOT_SCHEMA_VERSION);
            Values::integer($a['source_calculation_contract_version'] ?? null, 'source_calculation_contract_version', ConversionPersistenceValues::CALCULATION_CONTRACT_VERSION, ConversionPersistenceValues::CALCULATION_CONTRACT_VERSION);
            Values::integer($a['source_rounding_version'] ?? null, 'source_rounding_version', ConversionRoundingPolicy::VERSION, ConversionRoundingPolicy::VERSION);
            if (($a['source_rounding_profile'] ?? null) !== ConversionRoundingPolicy::PROFILE) {
                Values::reject('source_rounding_profile');
            }
            Values::integer($a['source_assessment_sequence'] ?? null, 'source_assessment_sequence');
            foreach (['source_dependency_fingerprint', 'source_snapshot_fingerprint', 'source_assessment_fingerprint'] as $field) {
                Values::fingerprint($a[$field] ?? null, $field);
            }
            $amount = $entry->exactValue();
            $start = ConversionPersistenceValues::date($a['coverage_start'] ?? '', 'coverage_start');
            $end = ConversionPersistenceValues::date($a['coverage_end'] ?? '', 'coverage_end');
            if ($start > $end || $start->format('d') !== '01' || $end->format('d') !== $end->format('t')) {
                Values::reject('coverage');
            }
            $revision = PakLedgerRevision::find($entry->pak_ledger_revision_id);
            $run = PakConversionRun::find($entry->pak_conversion_run_id);
            $case = $revision?->pakCase;
            if (! $revision || ! $case || ! $run
                || (string) $run->pak_case_id !== (string) $revision->pak_case_id
                || (string) $run->person_id !== (string) $revision->person_id
                || (string) $case->person_id !== (string) $revision->person_id
                || (string) $case->pak_rule_set_id !== (string) $run->pak_rule_set_id) {
                Values::reject('pak_conversion_run_id');
            }
            if ($run->status !== ConversionRunStatus::PREVIEW || (string) $run->active_case_id !== (string) $case->id
                || $run->superseded_at !== null || $run->superseded_by_user_id !== null || $run->original_issues !== []) {
                Values::reject('source_status');
            }
            foreach (['source_revision_number' => 'revision_number', 'source_rule_set_id' => 'pak_rule_set_id',
                'source_dependency_fingerprint' => 'dependency_fingerprint', 'source_snapshot_fingerprint' => 'snapshot_fingerprint',
                'source_snapshot_schema_version' => 'snapshot_schema_version', 'source_calculation_contract_version' => 'calculation_contract_version',
                'source_rounding_profile' => 'rounding_profile', 'source_rounding_version' => 'rounding_version'] as $field => $sourceField) {
                if ((string) $a[$field] !== (string) $run->$sourceField) {
                    Values::reject($field);
                }
            }
            if ($amount->numerator !== $run->total_numerator || $amount->denominator !== $run->total_denominator) {
                Values::reject('amount');
            }
            if ($a['coverage_start'] !== $run->requested_start->format('Y-m-d') || $a['coverage_end'] !== $run->requested_end->format('Y-m-d')
                || $a['coverage_start'] < $case->period_start->format('Y-m-d') || $a['coverage_end'] > $case->period_end->format('Y-m-d')) {
                Values::reject('coverage');
            }
            // No freshness claim here: locked assessment, period/evidence reconciliation,
            // semantic no-op checks and atomic child cardinality belong to the future writer.
        });
    }

    public function exactValue(): LedgerExactValue
    {
        return LedgerExactValue::from($this->getAttributes()['amount_numerator'] ?? null, $this->getAttributes()['amount_denominator'] ?? null);
    }

    public function ledgerRevision()
    {
        return $this->belongsTo(PakLedgerRevision::class, 'pak_ledger_revision_id');
    }

    public function conversionRun()
    {
        return $this->belongsTo(PakConversionRun::class, 'pak_conversion_run_id');
    }

    public function sourceRuleSet()
    {
        return $this->belongsTo(PakRuleSet::class, 'source_rule_set_id');
    }
}
