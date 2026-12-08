<?php

namespace App\Services;

use App\Models\BotLog;
use Illuminate\Support\Facades\Log;

class BotLogger
{
    public function log(string $type, string $message, array $context = []): void
    {
        BotLog::create([
            'type' => $type,
            'message' => $message,
            'context' => $context ?: null,
        ]);

        Log::info("[{$type}] {$message}", $context);

        if (BotLog::count() > 1000) {
            $keepIds = BotLog::query()
                ->orderByDesc('id')
                ->limit(1000)
                ->pluck('id');

            BotLog::query()
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }
}
