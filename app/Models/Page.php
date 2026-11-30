<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Page extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    protected $fillable = [
        'blog_id',
        'title',
        'slug',
        'body',
        'blocks',
        'status',
        'show_in_menu',
        'sort_order',
        'seo_title',
        'seo_description',
    ];

    protected $casts = [
        'blocks' => 'array',
        'show_in_menu' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Page $page) {
            if (blank($page->slug)) {
                $page->slug = Str::slug($page->title);
            }
        });
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class);
    }
}
