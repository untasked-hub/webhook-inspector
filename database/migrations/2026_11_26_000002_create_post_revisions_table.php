<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_revisions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('editor_type');
            $table->string('editor_name')->nullable();
            $table->string('editor_id')->nullable();
            $table->string('change_summary')->nullable();
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->json('blocks')->nullable();
            $table->json('tags')->nullable();
            $table->string('status');
            $table->timestamp('created_at')->nullable();
            $table->unique(['post_id', 'revision_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_revisions');
    }
};
