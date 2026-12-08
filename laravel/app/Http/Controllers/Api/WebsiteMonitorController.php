<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WebsiteMonitorService;
use Illuminate\Http\Request;
use Throwable;

class WebsiteMonitorController extends Controller
{
    public function index(WebsiteMonitorService $service)
    {
        return response()->json($service->snapshot());
    }

    public function sync(Request $request, WebsiteMonitorService $service)
    {
        $payload = $request->validate([
            'sheet_url' => ['nullable', 'string', 'max:1000'],
            'sheet_gid' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            $syncResult = $service->syncFromSpreadsheet(
                $payload['sheet_url'] ?? null,
                $payload['sheet_gid'] ?? null,
            );

            return response()->json(array_merge(
                [
                    'success' => true,
                    'message' => "Sync berhasil: {$syncResult['synced_count']} domain dimuat dari spreadsheet.",
                    'sync' => $syncResult,
                ],
                $service->snapshot(),
            ));
        } catch (Throwable $throwable) {
            return response()->json([
                'success' => false,
                'message' => $throwable->getMessage(),
            ], 422);
        }
    }

    public function check(Request $request, WebsiteMonitorService $service)
    {
        $payload = $request->validate([
            'id' => ['nullable', 'integer', 'min:1'],
            'ids' => ['nullable', 'array'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $ids = null;

        if (! empty($payload['ids'])) {
            $ids = array_values(array_unique(array_map('intval', $payload['ids'])));
        } elseif (! empty($payload['id'])) {
            $ids = [(int) $payload['id']];
        }

        try {
            $result = $service->checkWebsites($ids);
            $message = $ids !== null && count($ids) === 1
                ? 'Pengecekan domain selesai.'
                : "Pengecekan selesai: {$result['online']} online, {$result['slow']} lambat, {$result['down']} down.";

            return response()->json(array_merge(
                [
                    'success' => true,
                    'message' => $message,
                    'result' => $result,
                ],
                $service->snapshot(),
            ));
        } catch (Throwable $throwable) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengecek website: '.$throwable->getMessage(),
            ], 500);
        }
    }
}
