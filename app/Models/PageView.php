<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PageView extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'blog_id',
        'path',
        'view_type',
        'post_id',
        'page_id',
        'referrer_host',
        'visitor_hash',
        'viewed_on',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'viewed_on' => 'date',
            'created_at' => 'datetime',
        ];
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }
}
