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
                if (! Schema::hasColumn('blogs', 'akismet_api_key')) {
                    $table->string('akismet_api_key', 120)->nullable();
                }
                if (! Schema::hasColumn('blogs', 'comments_auto_approve')) {
                    $table->boolean('comments_auto_approve')->default(false);
                }
            });
        }
    }

    public function down(): void
    {
        // Additive columns are kept on rollback to preserve existing blog settings.
    }
};
