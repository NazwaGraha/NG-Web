<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        Schema::table('articles', function (Blueprint $table) {
            if (! Schema::hasColumn('articles', 'focus_keyword')) {
                $table->string('focus_keyword', 150)->nullable()->index();
            }
            if (! Schema::hasColumn('articles', 'secondary_keywords')) {
                $table->text('secondary_keywords')->nullable();
            }
            if (! Schema::hasColumn('articles', 'search_intent')) {
                $table->string('search_intent', 30)->default('commercial');
            }
            if (! Schema::hasColumn('articles', 'cluster_pillar_id')) {
                $table->foreignId('cluster_pillar_id')->nullable()->constrained('articles')->nullOnDelete();
            }
            if (! Schema::hasColumn('articles', 'ai_tldr_summary')) {
                $table->text('ai_tldr_summary')->nullable();
            }
            if (! Schema::hasColumn('articles', 'schema_json_ld')) {
                $table->longText('schema_json_ld')->nullable();
            }
            if (! Schema::hasColumn('articles', 'eeat_score')) {
                $table->unsignedTinyInteger('eeat_score')->default(0);
            }
            if (! Schema::hasColumn('articles', 'cta_service_slug')) {
                $table->string('cta_service_slug', 120)->nullable();
            }
            if (! Schema::hasColumn('articles', 'cta_whatsapp_text')) {
                $table->string('cta_whatsapp_text', 500)->nullable();
            }
            if (! Schema::hasColumn('articles', 'published_quota_week')) {
                $table->string('published_quota_week', 10)->nullable()->index();
            }
            if (! Schema::hasColumn('articles', 'review_status')) {
                $table->string('review_status', 30)->default('pending_review')->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        $columns = [
            'ai_tldr_summary',
            'schema_json_ld',
            'eeat_score',
            'cta_service_slug',
            'cta_whatsapp_text',
            'published_quota_week',
            'review_status',
        ];

        Schema::table('articles', function (Blueprint $table) use ($columns) {
            if (Schema::hasColumn('articles', 'cluster_pillar_id')) {
                $table->dropConstrainedForeignId('cluster_pillar_id');
            }
            $existing = array_values(array_filter($columns, fn ($c) => Schema::hasColumn('articles', $c)));
            if (! empty($existing)) {
                $table->dropColumn($existing);
            }
        });
    }
};
