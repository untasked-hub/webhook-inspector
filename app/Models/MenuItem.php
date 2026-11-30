<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    protected $fillable = ['blog_id', 'label', 'url', 'position', 'open_in_new_tab'];

    protected $casts = [
        'open_in_new_tab' => 'boolean',
        'position' => 'integer',
    ];

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }
}
