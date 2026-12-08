<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_proposals', function (Blueprint $table) {
            $table->timestamp('ignored_at')->nullable()->after('status');
            $table->index(['event_id', 'status', 'ignored_at']);
        });
    }

    public function down(): void
    {
        Schema::table('activity_proposals', function (Blueprint $table) {
            $table->dropIndex(['event_id', 'status', 'ignored_at']);
            $table->dropColumn('ignored_at');
        });
    }
};
