<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Http;

class WhatsAppBridgeController extends Controller
{
    public function status()
    {
        $url = rtrim((string) config('services.wa_bridge.url'), '/').'/status';

        try {
            $response = Http::timeout(5)->get($url);

            if (! $response->successful()) {
                return response()->json([
                    'status' => 'offline',
                    'message' => 'Baileys bridge HTTP '.$response->status(),
                ], 503);
            }

            return response()->json($response->json());
        } catch (\Throwable $throwable) {
            return response()->json([
                'status' => 'offline',
                'message' => $throwable->getMessage(),
            ], 503);
        }
    }

    public function groups()
    {
        $url = rtrim((string) config('services.wa_bridge.url'), '/').'/groups';

        try {
            $response = Http::timeout(10)->get($url);

            if (! $response->successful()) {
                return response()->json([
                    'groups' => [],
                    'message' => 'Baileys bridge HTTP '.$response->status(),
                ], 503);
            }

            return response()->json($response->json());
        } catch (\Throwable $throwable) {
            return response()->json([
                'groups' => [],
                'message' => $throwable->getMessage(),
            ], 503);
        }
    }

    public function logout()
    {
        $url = rtrim((string) config('services.wa_bridge.url'), '/').'/logout';

        try {
            $response = Http::timeout(15)->post($url, [
                'secret' => (string) config('services.wa_bridge.secret'),
            ]);

            return response()->json($response->json() ?: [
                'success' => $response->successful(),
                'message' => $response->successful() ? 'WhatsApp logout.' : 'Logout gagal.',
            ], $response->status());
        } catch (\Throwable $throwable) {
            return response()->json([
                'success' => false,
                'message' => $throwable->getMessage(),
            ], 503);
        }
    }
}
