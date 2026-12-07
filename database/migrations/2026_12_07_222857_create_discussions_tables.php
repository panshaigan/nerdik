<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('discussions', function (Blueprint $table) {
            $table->id();
            $table->string('discussable_type');
            $table->unsignedBigInteger('discussable_id');
            $table->string('key')->default('default');
            $table->string('read_audience');
            $table->string('write_audience');
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['discussable_type', 'discussable_id', 'key']);
            $table->index(['discussable_type', 'discussable_id']);
        });

        Schema::create('discussion_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('discussion_id')->constrained('discussions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->foreignId('reply_to_id')->nullable()->constrained('discussion_posts')->nullOnDelete();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['discussion_id', 'id']);
        });

        Schema::create('discussion_mentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('discussion_posts')->cascadeOnDelete();
            $table->string('kind');
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('audience_key')->nullable();
            $table->string('target_key');
            $table->timestamps();

            $table->unique(['post_id', 'target_key']);
        });

        Schema::create('discussion_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('discussion_posts')->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'reporter_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('discussion_reports');
        Schema::dropIfExists('discussion_mentions');
        Schema::dropIfExists('discussion_posts');
        Schema::dropIfExists('discussions');
    }
};
