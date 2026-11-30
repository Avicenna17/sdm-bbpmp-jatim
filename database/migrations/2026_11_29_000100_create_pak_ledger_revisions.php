<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pak_ledger_revisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pak_case_id')->constrained('pak_cases', indexName: 'plr_case_fk')->restrictOnDelete();
            $t->foreignId('person_id')->constrained('people', indexName: 'plr_person_fk')->restrictOnDelete();
            $t->unsignedInteger('revision_number');
            $t->foreignId('predecessor_revision_id')->nullable()->constrained('pak_ledger_revisions', indexName: 'plr_predecessor_fk')->restrictOnDelete();
            $t->text('revision_reason')->nullable();
            $t->unsignedInteger('captured_case_lock_version');
            $t->unsignedSmallInteger('snapshot_schema_version');
            $t->unsignedSmallInteger('ledger_contract_version');
            $t->foreignId('created_by')->constrained('users', indexName: 'plr_creator_fk')->restrictOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['pak_case_id', 'revision_number'], 'plr_case_revision_uq');
            $t->unique('predecessor_revision_id', 'plr_predecessor_uq');
            $t->index(['pak_case_id', 'created_at'], 'plr_case_created_idx');
            $t->index('person_id', 'plr_person_idx');
            $t->index('created_by', 'plr_creator_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pak_ledger_revisions');
    }
};
