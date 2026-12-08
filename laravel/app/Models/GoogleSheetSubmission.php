<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleSheetSubmission extends Model
{
    protected $fillable = ['link', 'title', 'release_date', 'author', 'submitted_at'];

    protected $casts = [
        'release_date' => 'date',
        'submitted_at' => 'datetime',
    ];
}
