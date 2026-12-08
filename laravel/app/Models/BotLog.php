<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BotLog extends Model
{
    protected $fillable = ['type', 'message', 'context'];

    protected $casts = [
        'context' => 'array',
    ];
}
