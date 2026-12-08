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
            if (! Schema::hasColumn('articles', 'search_intent')) {
                $table->string('search_intent', 50)->nullable();
            }
            if (! Schema::hasColumn('articles', 'semantic_entities')) {
                $table->text('semantic_entities')->nullable();
            }
            if (! Schema::hasColumn('articles', 'image_title')) {
                $table->string('image_title', 255)->nullable();
            }
            if (! Schema::hasColumn('articles', 'references')) {
                $table->json('references')->nullable();
            }
            if (! Schema::hasColumn('articles', 'internal_link_recommendations')) {
                $table->json('internal_link_recommendations')->nullable();
            }
            if (! Schema::hasColumn('articles', 'external_link_recommendations')) {
                $table->json('external_link_recommendations')->nullable();
            }
            if (! Schema::hasColumn('articles', 'word_count')) {
                $table->unsignedInteger('word_count')->nullable();
            }
            if (! Schema::hasColumn('articles', 'seo_quality_score')) {
                $table->unsignedTinyInteger('seo_quality_score')->nullable();
            }
            if (! Schema::hasColumn('articles', 'geo_quality_assessment')) {
                $table->json('geo_quality_assessment')->nullable();
            }
            if (! Schema::hasColumn('articles', 'quality_status')) {
                $table->string('quality_status', 40)->nullable()->index();
            }
            if (! Schema::hasColumn('articles', 'quality_report')) {
                $table->json('quality_report')->nullable();
            }
            if (! Schema::hasColumn('articles', 'generated_by_agent')) {
                $table->boolean('generated_by_agent')->default(false)->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('articles')) {
            return;
        }

        $columns = [
            'search_intent',
            'semantic_entities',
            'image_title',
            'references',
            'internal_link_recommendations',
            'external_link_recommendations',
            'word_count',
            'seo_quality_score',
            'geo_quality_assessment',
            'quality_status',
            'quality_report',
            'generated_by_agent',
        ];

        $existing = array_values(array_filter($columns, fn ($col) => Schema::hasColumn('articles', $col)));
        if (! empty($existing)) {
            Schema::table('articles', function (Blueprint $table) use ($existing) {
                $table->dropColumn($existing);
            });
        }
    }
};
