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
                if (! Schema::hasColumn('blogs', 'layout')) {
                    $table->string('layout', 20)->default('classic');
                }
                if (! Schema::hasColumn('blogs', 'header_style')) {
                    $table->string('header_style', 20)->default('light');
                }
                if (! Schema::hasColumn('blogs', 'seo_title')) {
                    $table->string('seo_title', 120)->nullable();
                }
                if (! Schema::hasColumn('blogs', 'seo_description')) {
                    $table->string('seo_description', 300)->nullable();
                }
                if (! Schema::hasColumn('blogs', 'seo_og_image')) {
                    $table->string('seo_og_image', 500)->nullable();
                }
                if (! Schema::hasColumn('blogs', 'comments_enabled')) {
                    $table->boolean('comments_enabled')->default(false);
                }
                if (! Schema::hasColumn('blogs', 'akismet_enabled')) {
                    $table->boolean('akismet_enabled')->default(false);
                }
            });
        }

        if (Schema::hasTable('posts')) {
            Schema::table('posts', function (Blueprint $table) {
                if (! Schema::hasColumn('posts', 'seo_title')) {
                    $table->string('seo_title', 120)->nullable();
                }
                if (! Schema::hasColumn('posts', 'seo_description')) {
                    $table->string('seo_description', 300)->nullable();
                }
            });
        }

        if (Schema::hasTable('pages')) {
            Schema::table('pages', function (Blueprint $table) {
                if (! Schema::hasColumn('pages', 'sort_order')) {
                    $table->unsignedInteger('sort_order')->default(0);
                }
                if (! Schema::hasColumn('pages', 'seo_title')) {
                    $table->string('seo_title', 120)->nullable();
                }
                if (! Schema::hasColumn('pages', 'seo_description')) {
                    $table->string('seo_description', 300)->nullable();
                }
            });
        }

        if (Schema::hasTable('categories') && ! Schema::hasColumn('categories', 'sort_order')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->unsignedInteger('sort_order')->default(0);
            });
        }

        if (Schema::hasTable('menu_items')) {
            Schema::table('menu_items', function (Blueprint $table) {
                if (! Schema::hasColumn('menu_items', 'open_in_new_tab')) {
                    $table->boolean('open_in_new_tab')->default(false);
                }
            });
        }

        if (! Schema::hasTable('page_views')) {
            Schema::create('page_views', function (Blueprint $table) {
                $table->id();
                $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
                $table->string('path', 255);
                $table->string('view_type', 20)->default('index');
                $table->unsignedBigInteger('post_id')->nullable()->index();
                $table->unsignedBigInteger('page_id')->nullable();
                $table->string('referrer_host', 191)->nullable();
                $table->string('visitor_hash', 64);
                $table->date('viewed_on');
                $table->timestamp('created_at')->nullable();
                $table->index(['blog_id', 'viewed_on']);
            });
        }

        if (! Schema::hasTable('comments')) {
            Schema::create('comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->string('author_name', 80);
                $table->string('author_email', 191)->nullable();
                $table->text('body');
                $table->string('status', 20)->default('pending')->index();
                $table->string('ip_hash', 64)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
        Schema::dropIfExists('page_views');
        // Additive columns are kept on rollback to avoid data loss.
    }
};
