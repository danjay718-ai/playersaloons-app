<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('match_evidence', function (Blueprint $table): void {
            if (! Schema::hasColumn('match_evidence', 'attempt_number')) {
                $table->unsignedTinyInteger('attempt_number')->default(1)->after('uploaded_by');
                $table->index(['dispute_id', 'uploaded_by', 'attempt_number'], 'match_evidence_dispute_uploader_attempt_idx');
            }
        });

        Schema::table('dispute_ai_analyses', function (Blueprint $table): void {
            if (! Schema::hasColumn('dispute_ai_analyses', 'flagged_players_json')) {
                $table->json('flagged_players_json')->nullable()->after('red_flags_json');
            }

            if (! Schema::hasColumn('dispute_ai_analyses', 'player_feedback_json')) {
                $table->json('player_feedback_json')->nullable()->after('flagged_players_json');
            }

            if (! Schema::hasColumn('dispute_ai_analyses', 'resubmission_requested_for_json')) {
                $table->json('resubmission_requested_for_json')->nullable()->after('player_feedback_json');
            }

            if (! Schema::hasColumn('dispute_ai_analyses', 'escalated_to_admin')) {
                $table->boolean('escalated_to_admin')->default(false)->after('auto_resolve_blocked_reason');
            }
        });

        // Bump legacy default max runs (3 -> 6) so initial uploads + per-player resubmissions + manual re-runs fit cleanly.
        if (Schema::hasTable('system_settings')) {
            DB::table('system_settings')
                ->where('key', 'ai.disputes.max_runs_per_dispute')
                ->where('value', '3')
                ->update([
                    'value' => '6',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('dispute_ai_analyses', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                Schema::hasColumn('dispute_ai_analyses', 'flagged_players_json') ? 'flagged_players_json' : null,
                Schema::hasColumn('dispute_ai_analyses', 'player_feedback_json') ? 'player_feedback_json' : null,
                Schema::hasColumn('dispute_ai_analyses', 'resubmission_requested_for_json') ? 'resubmission_requested_for_json' : null,
                Schema::hasColumn('dispute_ai_analyses', 'escalated_to_admin') ? 'escalated_to_admin' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('match_evidence', function (Blueprint $table): void {
            if (Schema::hasColumn('match_evidence', 'attempt_number')) {
                $table->dropIndex('match_evidence_dispute_uploader_attempt_idx');
                $table->dropColumn('attempt_number');
            }
        });
    }
};
