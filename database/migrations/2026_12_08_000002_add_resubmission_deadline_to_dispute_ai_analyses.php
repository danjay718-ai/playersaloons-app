<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispute_ai_analyses', function (Blueprint $table): void {
            if (! Schema::hasColumn('dispute_ai_analyses', 'resubmission_deadline_at')) {
                $table->timestamp('resubmission_deadline_at')->nullable()->after('resubmission_requested_for_json');
            }
        });
    }

    public function down(): void
    {
        Schema::table('dispute_ai_analyses', function (Blueprint $table): void {
            if (Schema::hasColumn('dispute_ai_analyses', 'resubmission_deadline_at')) {
                $table->dropColumn('resubmission_deadline_at');
            }
        });
    }
};
