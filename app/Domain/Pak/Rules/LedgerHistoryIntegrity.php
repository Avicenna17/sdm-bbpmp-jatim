<?php

declare(strict_types=1);

namespace App\Domain\Pak\Rules;

use App\Domain\Pak\DTOs\LedgerEntrySnapshot;
use App\Domain\Pak\DTOs\LedgerExactValue;
use App\Domain\Pak\DTOs\LedgerRevisionDetail;
use App\Domain\Pak\Services\ConversionRoundingPolicy;
use Illuminate\Validation\ValidationException;

/** Pure validation of the complete single-statement projection; no persistence/current eligibility. */
final class LedgerHistoryIntegrity
{
    // Shared explicit SQL projection contract, not response fields or user-controlled columns.
    public const REVISION_COLUMNS = ['id', 'pak_case_id', 'person_id', 'revision_number',
        'predecessor_revision_id', 'revision_reason', 'captured_case_lock_version',
        'snapshot_schema_version', 'ledger_contract_version', 'created_by', 'created_at'];

    public const ENTRY_COLUMNS = ['id', 'pak_ledger_revision_id', 'component_type', 'pak_conversion_run_id',
        'source_revision_number', 'source_rule_set_id', 'source_dependency_fingerprint',
        'source_snapshot_fingerprint', 'source_snapshot_schema_version', 'source_calculation_contract_version',
        'source_rounding_profile', 'source_rounding_version', 'amount_numerator', 'amount_denominator',
        'coverage_start', 'coverage_end', 'source_assessment_sequence', 'source_assessment_fingerprint'];

    public const SOURCE_COLUMNS = ['id', 'pak_case_id', 'person_id', 'revision_number', 'pak_rule_set_id',
        'dependency_fingerprint', 'snapshot_fingerprint', 'snapshot_schema_version', 'calculation_contract_version',
        'rounding_profile', 'rounding_version', 'total_numerator', 'total_denominator', 'requested_start', 'requested_end'];

    /** @param list<array<string, mixed>> $rows @return list<LedgerRevisionDetail> */
    public function validate(array $rows, int $caseId): array
    {
        try {
            return $this->history($rows, $caseId);
        } catch (ValidationException) {
            // Do not leak which private provenance/ownership column failed.
            throw ValidationException::withMessages(['ledger' => 'LEDGER_INTEGRITY_FAILURE']);
        }
    }

    private function history(array $rows, int $caseId): array
    {
        $this->require($rows !== []);
        $groups = [];
        $sources = [];
        $case = null;
        $empty = false;
        foreach ($rows as $row) {
            $owner = $this->projection($row, '', ['case_id', 'case_person_id', 'person_id']);
            $this->require($this->id($owner['case_id']) === $caseId);
            $this->require($this->id($owner['case_person_id']) === $this->id($owner['person_id']));
            $this->require($case === null || $case === $owner);
            $case = $owner;
            $revision = $this->projection($row, 'r_', self::REVISION_COLUMNS);
            $evidence = $this->projection($row, '', ['creator_id', 'predecessor_id', 'predecessor_case_id', 'predecessor_number']);
            $entry = $this->projection($row, 'e_', self::ENTRY_COLUMNS);
            $source = $this->projection($row, 's_', self::SOURCE_COLUMNS);
            $rule = $this->projection($row, '', ['rule_id']);
            if ($revision['id'] === null) {
                $this->require(count($rows) === 1 && count(array_filter(
                    [...array_values($revision), ...array_values($evidence), ...array_values($entry),
                        ...array_values($source), ...array_values($rule)], fn ($value) => $value !== null,
                )) === 0);
                $empty = true;
                continue;
            }
            $id = $this->id($revision['id']);
            if ($source['id'] !== null) {
                $sourceId = $this->id($source['id']);
                $this->require(! isset($sources[$sourceId]) || $sources[$sourceId] === $source);
                $sources[$sourceId] = $source;
            }
            $parent = [$revision, $evidence];
            if (isset($groups[$id])) {
                $this->require($groups[$id]['parent'] === $parent);
            } else {
                $groups[$id] = ['parent' => $parent, 'children' => []];
            }
            // A missing child is retained, never filtered into a successful empty revision.
            $key = $entry['id'] === null ? 'missing' : $this->id($entry['id']);
            $child = [$entry, $source, $rule];
            if (isset($groups[$id]['children'][$key])) {
                $this->require($groups[$id]['children'][$key] === $child);
            }
            $groups[$id]['children'][$key] = $child;
        }
        if ($empty) {
            return [];
        }
        // Validate numbers before sorting; no lossy casts may hide malformed persisted IDs/versions.
        foreach ($groups as $group) {
            LedgerPersistenceValues::integer($group['parent'][0]['revision_number'], 'revision', 1, LedgerPersistenceValues::UNSIGNED_INTEGER_MAX);
        }
        uasort($groups, fn ($a, $b) => $this->id($a['parent'][0]['revision_number']) <=> $this->id($b['parent'][0]['revision_number']));
        $result = [];
        $previous = null;
        $number = 1;
        $entryIds = [];
        foreach ($groups as $group) {
            [$revision, $evidence] = $group['parent'];
            $id = $this->id($revision['id']);
            $this->require($this->id($revision['pak_case_id']) === $caseId
                && $this->id($revision['person_id']) === $this->id($case['person_id'])
                && $this->id($revision['created_by']) === $this->id($evidence['creator_id'])
                && $this->id($revision['revision_number']) === $number);
            LedgerPersistenceValues::integer($revision['captured_case_lock_version'], 'version', 0, LedgerPersistenceValues::UNSIGNED_INTEGER_MAX);
            $this->version($revision['snapshot_schema_version'], LedgerPersistenceValues::SNAPSHOT_SCHEMA_VERSION);
            $this->version($revision['ledger_contract_version'], LedgerPersistenceValues::LEDGER_CONTRACT_VERSION);
            if ($previous === null) {
                $this->require($revision['predecessor_revision_id'] === null && $revision['revision_reason'] === null
                    && $evidence['predecessor_id'] === null && $evidence['predecessor_case_id'] === null
                    && $evidence['predecessor_number'] === null);
            } else {
                $this->require($this->id($revision['predecessor_revision_id']) === $previous
                    && $this->id($evidence['predecessor_id']) === $previous
                    && $this->id($evidence['predecessor_case_id']) === $caseId
                    && $this->id($evidence['predecessor_number']) === $number - 1);
                $this->require(LedgerPersistenceValues::revisionReason($revision['revision_reason']) === $revision['revision_reason']);
            }
            $timestamp = $revision['created_at'];
            $this->require(is_string($timestamp) && preg_match('/\A\d{4}-\d{2}-\d{2} (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d\z/', $timestamp) === 1);
            ConversionPersistenceValues::date(substr($timestamp, 0, 10), 'timestamp');
            $this->require(count($group['children']) === 1);
            [$entry, $source, $rule] = array_values($group['children'])[0];
            $snapshot = $this->entry($entry, $source, $rule, $id, $caseId, $this->id($case['person_id']));
            $this->require(! isset($entryIds[$snapshot->id]));
            $entryIds[$snapshot->id] = true;
            $result[] = new LedgerRevisionDetail($id, $caseId, $number, $previous, $timestamp,
                LedgerPersistenceValues::SNAPSHOT_SCHEMA_VERSION, LedgerPersistenceValues::LEDGER_CONTRACT_VERSION, $snapshot);
            $previous = $id;
            $number++;
        }

        // Valid chains have unique revision numbers, so this also satisfies id DESC tie ordering.
        return array_reverse($result);
    }

    private function entry(array $entry, array $source, array $rule, int $revisionId, int $caseId, int $personId): LedgerEntrySnapshot
    {
        $id = $this->id($entry['id']);
        $this->require($this->id($entry['pak_ledger_revision_id']) === $revisionId && $entry['component_type'] === 'CONVERSION'
            && $this->id($entry['pak_conversion_run_id']) === $this->id($source['id'])
            && $this->id($source['pak_case_id']) === $caseId && $this->id($source['person_id']) === $personId
            && $this->id($entry['source_rule_set_id']) === $this->id($rule['rule_id']));
        $sourceNumber = LedgerPersistenceValues::integer($entry['source_revision_number'], 'source', 1, LedgerPersistenceValues::UNSIGNED_INTEGER_MAX);
        $this->version($entry['source_snapshot_schema_version'], ConversionPersistenceValues::SNAPSHOT_SCHEMA_VERSION);
        $this->version($entry['source_calculation_contract_version'], ConversionPersistenceValues::CALCULATION_CONTRACT_VERSION);
        $this->version($entry['source_rounding_version'], ConversionRoundingPolicy::VERSION);
        $this->require($entry['source_rounding_profile'] === ConversionRoundingPolicy::PROFILE);
        LedgerPersistenceValues::integer($entry['source_assessment_sequence'], 'assessment');
        foreach (['source_dependency_fingerprint', 'source_snapshot_fingerprint', 'source_assessment_fingerprint'] as $field) {
            LedgerPersistenceValues::fingerprint($entry[$field], $field);
        }
        foreach (['source_revision_number' => 'revision_number', 'source_rule_set_id' => 'pak_rule_set_id',
            'source_snapshot_schema_version' => 'snapshot_schema_version', 'source_calculation_contract_version' => 'calculation_contract_version',
            'source_rounding_version' => 'rounding_version'] as $field => $sourceField) {
            $this->require($this->id($entry[$field]) === $this->id($source[$sourceField]));
        }
        foreach (['source_dependency_fingerprint' => 'dependency_fingerprint', 'source_snapshot_fingerprint' => 'snapshot_fingerprint',
            'source_rounding_profile' => 'rounding_profile', 'amount_numerator' => 'total_numerator', 'amount_denominator' => 'total_denominator',
            'coverage_start' => 'requested_start', 'coverage_end' => 'requested_end'] as $field => $sourceField) {
            $this->require($entry[$field] === $source[$sourceField]);
        }
        // Capacity checks precede Brick Math, and source equality makes this validate both saved pairs.
        $amount = LedgerExactValue::from($entry['amount_numerator'], $entry['amount_denominator']);
        $this->require(is_string($entry['coverage_start']) && is_string($entry['coverage_end']));
        $start = ConversionPersistenceValues::date($entry['coverage_start'], 'coverage');
        $end = ConversionPersistenceValues::date($entry['coverage_end'], 'coverage');
        $this->require($start <= $end && $start->format('d') === '01' && $end->format('d') === $end->format('t'));

        return new LedgerEntrySnapshot($id, 'CONVERSION', $this->id($source['id']), $sourceNumber,
            $this->id($entry['source_rule_set_id']), $amount, $entry['coverage_start'], $entry['coverage_end']);
    }

    private function projection(array $row, string $prefix, array $columns): array
    {
        $result = [];
        foreach ($columns as $column) {
            $this->require(array_key_exists($prefix.$column, $row));
            $result[$column] = $row[$prefix.$column];
        }

        return $result;
    }

    private function id(mixed $value): int
    {
        return LedgerPersistenceValues::integer($value, 'identity', 1);
    }

    private function version(mixed $value, int $supported): void
    {
        LedgerPersistenceValues::integer($value, 'version', $supported, $supported);
    }

    private function require(bool $condition): void
    {
        if (! $condition) {
            LedgerPersistenceValues::reject('history');
        }
    }
}
