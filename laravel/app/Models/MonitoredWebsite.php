<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitoredWebsite extends Model
{
    protected $fillable = [
        'domain',
        'url',
        'pic',
        'article_count',
        'status',
        'http_status',
        'response_time_ms',
        'final_url',
        'error_message',
        'checked_at',
        'synced_at',
    ];

    protected $casts = [
        'article_count' => 'integer',
        'http_status' => 'integer',
        'response_time_ms' => 'integer',
        'checked_at' => 'datetime',
        'synced_at' => 'datetime',
    ];
}
