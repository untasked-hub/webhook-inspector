<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blogs', function (Blueprint $table) {
            if (! Schema::hasColumn('blogs', 'theme_preset')) {
                $table->string('theme_preset', 40)->nullable()->default('editorial');
            }
            if (! Schema::hasColumn('blogs', 'surface_mode')) {
                $table->string('surface_mode', 20)->nullable()->default('light');
            }
            if (! Schema::hasColumn('blogs', 'font_pairing')) {
                $table->string('font_pairing', 30)->nullable()->default('sans');
            }
            if (! Schema::hasColumn('blogs', 'container_width')) {
                $table->string('container_width', 20)->nullable()->default('standard');
            }
            if (! Schema::hasColumn('blogs', 'card_radius')) {
                $table->string('card_radius', 20)->nullable()->default('rounded');
            }
            if (! Schema::hasColumn('blogs', 'hero_banner_style')) {
                $table->string('hero_banner_style', 20)->nullable()->default('compact');
            }
            if (! Schema::hasColumn('blogs', 'show_post_covers')) {
                $table->boolean('show_post_covers')->nullable()->default(true);
            }
            if (! Schema::hasColumn('blogs', 'show_reading_time')) {
                $table->boolean('show_reading_time')->nullable()->default(true);
            }
        });
    }

    public function down(): void
    {
        $columns = [
            'theme_preset',
            'surface_mode',
            'font_pairing',
            'container_width',
            'card_radius',
            'hero_banner_style',
            'show_post_covers',
            'show_reading_time',
        ];
        $existing = array_values(array_filter($columns, fn (string $column) => Schema::hasColumn('blogs', $column)));

        if ($existing !== []) {
            Schema::table('blogs', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
