<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pak_credit_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pak_ledger_revision_id')->constrained('pak_ledger_revisions', indexName: 'pce_revision_fk')->restrictOnDelete();
            $t->string('component_type', 30);
            $t->foreignId('pak_conversion_run_id')->constrained('pak_conversion_runs', indexName: 'pce_run_fk')->restrictOnDelete();
            $t->unsignedInteger('source_revision_number');
            $t->foreignId('source_rule_set_id')->constrained('pak_rule_sets', indexName: 'pce_rule_fk')->restrictOnDelete();
            $t->char('source_dependency_fingerprint', 64);
            $t->char('source_snapshot_fingerprint', 64);
            $t->unsignedSmallInteger('source_snapshot_schema_version');
            $t->unsignedSmallInteger('source_calculation_contract_version');
            $t->string('source_rounding_profile', 50);
            $t->unsignedSmallInteger('source_rounding_version');
            $t->text('amount_numerator');
            $t->text('amount_denominator');
            $t->date('coverage_start');
            $t->date('coverage_end');
            $t->unsignedBigInteger('source_assessment_sequence');
            $t->char('source_assessment_fingerprint', 64);
            $t->unique(['pak_ledger_revision_id', 'component_type'], 'pce_revision_component_uq');
            $t->index('pak_conversion_run_id', 'pce_run_idx');
            $t->index('source_rule_set_id', 'pce_rule_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pak_credit_entries');
    }
};
