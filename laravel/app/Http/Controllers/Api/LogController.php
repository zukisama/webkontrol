<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BotLog;
use App\Models\GoogleSheetSubmission;
use App\Models\PostingRun;

class LogController extends Controller
{
    public function index()
    {
        return response()->json([
            'logs' => BotLog::query()->latest('id')->limit(200)->get()->reverse()->values(),
            'runs' => PostingRun::query()->latest('id')->limit(30)->get(),
            'google_sheet_submissions_count' => GoogleSheetSubmission::count(),
        ]);
    }

    public function clear()
    {
        BotLog::truncate();

        return response()->json(['success' => true, 'message' => 'Log berhasil dibersihkan.']);
    }
}
