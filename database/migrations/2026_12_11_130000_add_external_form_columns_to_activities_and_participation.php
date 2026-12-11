<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->string('external_form_url', 2048)->nullable()->after('collect_familiarity');
        });

        Schema::table('activity_user', function (Blueprint $table) {
            $table->timestamp('external_form_acknowledged_at')->nullable()->after('familiarity');
        });

        Schema::table('activity_waitlist_entries', function (Blueprint $table) {
            $table->timestamp('external_form_acknowledged_at')->nullable()->after('familiarity');
        });
    }

    public function down(): void
    {
        Schema::table('activity_waitlist_entries', function (Blueprint $table) {
            $table->dropColumn('external_form_acknowledged_at');
        });

        Schema::table('activity_user', function (Blueprint $table) {
            $table->dropColumn('external_form_acknowledged_at');
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('external_form_url');
        });
    }
};
