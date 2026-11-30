<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('uuid', 32)->unique();
            $table->string('storage_key', 255);
            $table->string('original_name', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('alt', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('media_item_post', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained('media_items')->cascadeOnDelete();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['media_item_id', 'post_id']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->foreignId('cover_media_item_id')->nullable()->after('cover_url')->constrained('media_items')->nullOnDelete();
            $table->json('blocks')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cover_media_item_id');
            $table->dropColumn('blocks');
        });

        Schema::dropIfExists('media_item_post');
        Schema::dropIfExists('media_items');
    }
};
