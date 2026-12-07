<?php

// OpenRiC Workspace - a model's assertion of a relation keeps the confidence the model gave it and the receipt of the
// call that produced it (the log of inferences, phase 17a), so the RiC-O export can carry the Inferred-Provenance
// profile's markers (spec 0.61, section 3: openricx:confidence and openricx:inferenceReceipt).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('relation_assertions', function (Blueprint $table) {
            $table->decimal('confidence', 4, 3)->nullable();
            $table->foreignUuid('inference_id')->nullable()->constrained('ai_inferences')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE relation_assertions ADD CONSTRAINT relation_assertions_confidence CHECK (confidence IS NULL OR confidence BETWEEN 0 AND 1)');
        // The model assertions made from proposals before now take the proposal's confidence and receipt, where the
        // proposal named the same record, the model and the account it proposed for.
        DB::statement(<<<'SQL'
            UPDATE relation_assertions a SET confidence = COALESCE(p.confidence, i.confidence), inference_id = p.inference_id
            FROM proposals p, ai_inferences i, concepts o
            WHERE o.id = a.origin_id AND o.iri LIKE '%/assertion-origin/model' AND a.inference_id IS NULL
              AND p.inference_id = i.id AND a.origin_label = i.model AND p.proposed_by_id = a.user_id
              AND p.linked_id IN (SELECT r.source_id FROM relations r WHERE r.id = a.relation_id
                                  UNION SELECT r.target_id FROM relations r WHERE r.id = a.relation_id)
        SQL);
    }

    public function down(): void
    {
        Schema::table('relation_assertions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inference_id');
            $table->dropColumn('confidence');
        });
    }
};
