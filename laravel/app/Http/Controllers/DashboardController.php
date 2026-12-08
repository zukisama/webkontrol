<?php

namespace App\Http\Controllers;

use App\Services\BotConfigService;

class DashboardController extends Controller
{
    public function __invoke(BotConfigService $configService)
    {
        return view('dashboard', [
            'config' => $configService->read(),
        ]);
    }
}
