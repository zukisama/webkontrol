<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessIncomingRelease;
use App\Services\BotConfigService;
use App\Services\BotLogger;
use Illuminate\Http\Request;

class WhatsAppWebhookController extends Controller
{
    public function store(Request $request, BotConfigService $configService, BotLogger $logger)
    {
        $secret = (string) config('services.wa_bridge.secret');
        $providedSecret = (string) ($request->header('X-Angin-Surga-Secret') ?: $request->input('secret', ''));

        if ($secret !== '' && ! hash_equals($secret, $providedSecret)) {
            return response()->json(['success' => false, 'message' => 'Unauthorized webhook.'], 401);
        }

        $config = $configService->read();

        if (empty($config['botActive'])) {
            $logger->log('bot', 'Webhook WA diterima, tapi bot sedang nonaktif.');

            return response()->json(['success' => true, 'message' => 'Bot inactive, ignored.']);
        }

        if ($request->input('event_type') === 'activity') {
            $groupName = (string) ($request->input('group_name') ?: 'grup');
            $hasMedia = (bool) $request->boolean('has_media');
            $rawText = trim((string) $request->input('text', ''));
            $snippet = $rawText !== '' ? mb_strimwidth(preg_replace('/\s+/', ' ', $rawText) ?? $rawText, 0, 80, '...') : ($hasMedia ? '[media/gambar]' : '[pesan]');

            $logger->log('bot', "Pesan WA terdeteksi di grup \"{$groupName}\": {$snippet}", [
                'group_name' => $groupName,
                'has_media' => $hasMedia,
            ]);

            return response()->json(['success' => true, 'message' => 'Activity logged.']);
        }

        $payload = $request->validate([
            'group_name' => ['nullable', 'string'],
            'group_jid' => ['nullable', 'string'],
            'sender_jid' => ['nullable', 'string'],
            'message_id' => ['nullable', 'string'],
            'text' => ['required', 'string'],
            'expected_media_count' => ['nullable', 'integer', 'min:0'],
            'media' => ['nullable', 'array'],
            'media.*.data' => ['nullable', 'string'],
            'media.*.path' => ['nullable', 'string'],
            'media.*.size' => ['nullable', 'integer'],
            'media.*.mimetype' => ['nullable', 'string'],
            'media.*.filename' => ['nullable', 'string'],
            'media.*.caption' => ['nullable', 'string'],
        ]);

        if ($this->isBotNotification((string) $payload['text'])) {
            $logger->log('bot', 'Webhook WA notifikasi bot diabaikan supaya tidak diposting ulang.', [
                'group_name' => $payload['group_name'] ?? null,
            ]);

            return response()->json(['success' => true, 'message' => 'Bot notification ignored.']);
        }

        ProcessIncomingRelease::dispatch($payload);
        $logger->log('bot', 'Webhook rilis diterima dari Baileys dan masuk queue.', [
            'group_name' => $payload['group_name'] ?? null,
            'media_count' => count($payload['media'] ?? []),
        ]);

        return response()->json(['success' => true, 'message' => 'Rilis masuk queue Laravel.'], 202);
    }

    private function isBotNotification(string $text): bool
    {
        $normalized = strtolower(preg_replace('/\s+/', ' ', str_replace(['*', '_', '~', '`'], '', $text)) ?? '');

        return str_contains($normalized, 'info bot angin surga laravel')
            || (
                str_contains($normalized, 'rilis berita berhasil diproses')
                && str_contains($normalized, 'link posting baru')
                && str_contains($normalized, 'google sheets')
            );
    }
}
