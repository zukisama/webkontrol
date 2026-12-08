<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BotConfigService;
use App\Services\BotLogger;
use Illuminate\Http\Request;

class ConfigController extends Controller
{
    public function show(BotConfigService $configService)
    {
        return response()->json($configService->read());
    }

    public function update(Request $request, BotConfigService $configService, BotLogger $logger)
    {
        $configService->write($request->all());
        $logger->log('server', 'Config berhasil disimpan dari Laravel dashboard.');

        return response()->json(['success' => true, 'message' => 'Config berhasil disimpan.']);
    }
}
