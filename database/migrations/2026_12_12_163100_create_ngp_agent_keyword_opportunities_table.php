<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ngp_agent_keyword_opportunities')) {
            Schema::create('ngp_agent_keyword_opportunities', function (Blueprint $table) {
                $table->id();
                $table->string('keyword', 180)->unique();
                $table->enum('intent', ['transactional', 'commercial', 'informational'])->default('commercial');
                $table->string('target_location', 120)->default('Bogor & Sukabumi');
                $table->text('competitor_gap_note')->nullable();
                $table->unsignedTinyInteger('priority_score')->default(80);
                $table->enum('status', ['suggested', 'approved', 'drafted', 'published'])->default('suggested')->index();
                $table->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ngp_agent_keyword_opportunities');
    }
};
