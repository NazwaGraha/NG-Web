<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ngp_agent_logs')) {
            Schema::create('ngp_agent_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
                $table->string('trigger_source', 40)->default('manual')->index(); // scheduler, manual_web, manual_cli, retry
                $table->string('stage', 60)->default('init');
                $table->string('status', 30)->default('running')->index(); // running, completed, failed, needs_review, skipped
                $table->unsignedInteger('duration_ms')->nullable();
                $table->unsignedTinyInteger('retry_count')->default(0);
                $table->string('topic', 255)->nullable();
                $table->text('error_message')->nullable();
                $table->json('context')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ngp_agent_logs');
    }
};
