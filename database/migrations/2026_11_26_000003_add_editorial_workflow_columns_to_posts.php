<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->text('review_note')->nullable();
            $table->text('review_feedback')->nullable();
            $table->timestamp('submitted_for_review_at')->nullable();
            $table->string('submitted_by_type', 32)->nullable();
            $table->string('submitted_by_name', 191)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reviewed_by_name', 191)->nullable();
            $table->index(['blog_id', 'status', 'published_at'], 'posts_blog_status_published_idx');
        });

        Schema::table('posts', fn (Blueprint $table) => $table->dropIndex(['blog_id', 'status', 'published_at']));
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_blog_status_published_idx');
            $table->dropColumn([
                'review_note', 'review_feedback', 'submitted_for_review_at', 'submitted_by_type',
                'submitted_by_name', 'reviewed_at', 'reviewed_by_name',
            ]);
            $table->index(['blog_id', 'status', 'published_at']);
        });
    }
};
