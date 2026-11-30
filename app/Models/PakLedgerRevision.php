<?php

namespace App\Models;

use App\Domain\Pak\Rules\LedgerPersistenceValues as Values;

class PakLedgerRevision extends PakModel
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        parent::booted();
        static::saving(function (self $revision) {
            if ($revision->exists) {
                if ($revision->isDirty()) {
                    Values::reject('snapshot');
                }

                return;
            }
            $a = $revision->getAttributes();
            foreach (['pak_case_id', 'person_id', 'created_by'] as $field) {
                Values::integer($a[$field] ?? null, $field, 1);
            }
            $number = Values::integer($a['revision_number'] ?? null, 'revision_number', 1, Values::UNSIGNED_INTEGER_MAX);
            $caseVersion = Values::integer($a['captured_case_lock_version'] ?? null, 'captured_case_lock_version', 0, Values::UNSIGNED_INTEGER_MAX);
            Values::integer($a['snapshot_schema_version'] ?? null, 'snapshot_schema_version', Values::SNAPSHOT_SCHEMA_VERSION, Values::SNAPSHOT_SCHEMA_VERSION);
            Values::integer($a['ledger_contract_version'] ?? null, 'ledger_contract_version', Values::LEDGER_CONTRACT_VERSION, Values::LEDGER_CONTRACT_VERSION);
            $case = PakCase::find($revision->pak_case_id);
            if (! $case || (string) $case->person_id !== (string) $revision->person_id) {
                Values::reject('pak_case_id');
            }
            if ($caseVersion !== $case->lock_version) {
                Values::reject('captured_case_lock_version');
            }
            if ($revision->predecessor_revision_id === null) {
                if ($number !== 1 || $revision->revision_reason !== null || self::where('pak_case_id', $case->id)->exists()) {
                    Values::reject('revision_number');
                }
            } else {
                Values::integer($revision->predecessor_revision_id, 'predecessor_revision_id', 1);
                $previous = self::find($revision->predecessor_revision_id);
                if (! $previous || (string) $previous->pak_case_id !== (string) $case->id
                    || $number !== (int) $previous->revision_number + 1 || $previous->successor()->exists()) {
                    Values::reject('predecessor_revision_id');
                }
                $revision->revision_reason = Values::revisionReason($revision->revision_reason);
            }
            // Structural persistence only. The future owned writer must insert exactly one child
            // together with authoritative source assessment and audit in the same transaction.
            $revision->setCreatedAt($revision->freshTimestamp());
        });
    }

    public function pakCase()
    {
        return $this->belongsTo(PakCase::class, 'pak_case_id');
    }

    public function person()
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function predecessor()
    {
        return $this->belongsTo(self::class, 'predecessor_revision_id');
    }

    public function successor()
    {
        return $this->hasOne(self::class, 'predecessor_revision_id');
    }

    public function entries()
    {
        return $this->hasMany(PakCreditEntry::class);
    }
}
