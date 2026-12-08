<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PostingRun extends Model
{
    protected $fillable = [
        'group_name',
        'title',
        'slug',
        'release_date',
        'media_count',
        'success_count',
        'skipped_count',
        'google_sheet_success_count',
        'status',
        'success_links',
        'skipped_sites',
        'error_messages',
    ];

    protected $casts = [
        'release_date' => 'datetime',
        'success_links' => 'array',
        'skipped_sites' => 'array',
        'error_messages' => 'array',
    ];
}
