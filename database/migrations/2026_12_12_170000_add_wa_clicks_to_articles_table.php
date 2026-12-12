<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('articles')) {
            Schema::table('articles', function (Blueprint $table) {
                if (! Schema::hasColumn('articles', 'wa_clicks_count')) {
                    $table->unsignedInteger('wa_clicks_count')->default(0)->index();
                }
                if (! Schema::hasColumn('articles', 'keyword_stuffing_warning')) {
                    $table->boolean('keyword_stuffing_warning')->default(false)->index();
                }
                if (! Schema::hasColumn('articles', 'focus_keyword_count')) {
                    $table->unsignedSmallInteger('focus_keyword_count')->default(0);
                }
            });
        }

        if (Schema::hasTable('ngp_agent_keyword_opportunities')) {
            Schema::table('ngp_agent_keyword_opportunities', function (Blueprint $table) {
                if (! Schema::hasColumn('ngp_agent_keyword_opportunities', 'wa_clicks_count')) {
                    $table->unsignedInteger('wa_clicks_count')->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('articles')) {
            $cols = array_values(array_filter(
                ['wa_clicks_count', 'keyword_stuffing_warning', 'focus_keyword_count'],
                fn ($c) => Schema::hasColumn('articles', $c)
            ));
            if (! empty($cols)) {
                Schema::table('articles', function (Blueprint $table) use ($cols) {
                    $table->dropColumn($cols);
                });
            }
        }

        if (Schema::hasTable('ngp_agent_keyword_opportunities') && Schema::hasColumn('ngp_agent_keyword_opportunities', 'wa_clicks_count')) {
            Schema::table('ngp_agent_keyword_opportunities', function (Blueprint $table) {
                $table->dropColumn('wa_clicks_count');
            });
        }
    }
};
