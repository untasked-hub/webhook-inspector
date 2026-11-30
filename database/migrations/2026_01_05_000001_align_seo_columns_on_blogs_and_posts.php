<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blogs')) {
            Schema::table('blogs', function (Blueprint $table) {
                if (! Schema::hasColumn('blogs', 'seo_image_url')) {
                    $table->string('seo_image_url', 500)->nullable();
                }
                if (! Schema::hasColumn('blogs', 'noindex')) {
                    $table->boolean('noindex')->default(false);
                }
            });
        }

        if (Schema::hasTable('posts')) {
            Schema::table('posts', function (Blueprint $table) {
                if (! Schema::hasColumn('posts', 'canonical_url')) {
                    $table->string('canonical_url', 500)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Additive columns are kept on rollback.
    }
};
