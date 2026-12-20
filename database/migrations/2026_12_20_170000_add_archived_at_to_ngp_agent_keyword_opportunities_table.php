<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ngp_agent_keyword_opportunities')) {
            Schema::table('ngp_agent_keyword_opportunities', function (Blueprint $table) {
                if (! Schema::hasColumn('ngp_agent_keyword_opportunities', 'archived_at')) {
                    $table->timestamp('archived_at')->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ngp_agent_keyword_opportunities') && Schema::hasColumn('ngp_agent_keyword_opportunities', 'archived_at')) {
            Schema::table('ngp_agent_keyword_opportunities', function (Blueprint $table) {
                $table->dropColumn('archived_at');
            });
        }
    }
};
