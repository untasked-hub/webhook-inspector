<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts', 'post_revisions'] as $table) {
            if (! Schema::hasColumn($table, 'sources')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->json('sources')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['post_revisions', 'posts'] as $table) {
            if (Schema::hasColumn($table, 'sources')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('sources'));
            }
        }
    }
};
