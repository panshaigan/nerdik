<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_proposals', function (Blueprint $table) {
            $table->string('kind', 20)->default('host')->after('event_id');
            $table->foreignId('tag_id')->nullable()->after('activity_id')->constrained('tags')->nullOnDelete();
        });

        DB::table('activity_proposals')->whereNull('kind')->update(['kind' => 'host']);

        Schema::table('activity_proposals', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable()->change();
            $table->index(['event_id', 'kind', 'status', 'tag_id'], 'activity_proposals_event_kind_status_tag_idx');
        });
    }

    public function down(): void
    {
        Schema::table('activity_proposals', function (Blueprint $table) {
            $table->dropIndex('activity_proposals_event_kind_status_tag_idx');
            $table->dropForeign(['tag_id']);
            $table->dropColumn(['kind', 'tag_id']);
        });

        Schema::table('activity_proposals', function (Blueprint $table) {
            $table->foreignId('activity_id')->nullable(false)->change();
        });
    }
};
