<?php

use Database\Seeders\WebhookInspectorBlogSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new WebhookInspectorBlogSeeder)->run();
    }

    public function down(): void
    {
        // Preserve editorial changes when rolling back only the content migration.
    }
};
