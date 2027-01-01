<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_events')) {
            Schema::create('lead_events', function (Blueprint $table) {
                $table->id();
                $table->string('service_type', 80)->index();
                $table->string('source_url', 500)->nullable();
                $table->string('cta_label', 100)->index();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (Schema::hasTable('inquiries')) {
            Schema::table('inquiries', function (Blueprint $table) {
                if (! Schema::hasColumn('inquiries', 'lead_priority')) {
                    $table->string('lead_priority', 16)->nullable()->index()->after('status');
                }
                if (! Schema::hasColumn('inquiries', 'ai_reply_draft')) {
                    $table->text('ai_reply_draft')->nullable()->after('lead_priority');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_events');

        if (Schema::hasTable('inquiries')) {
            Schema::table('inquiries', function (Blueprint $table) {
                if (Schema::hasColumn('inquiries', 'ai_reply_draft')) {
                    $table->dropColumn('ai_reply_draft');
                }
                if (Schema::hasColumn('inquiries', 'lead_priority')) {
                    $table->dropColumn('lead_priority');
                }
            });
        }
    }
};
