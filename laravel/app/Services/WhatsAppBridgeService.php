<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WhatsAppBridgeService
{
    public function __construct(private readonly BotLogger $logger)
    {
    }

    public function notify(string $number, string $message): bool
    {
        $number = preg_replace('/\D+/', '', $number);

        if ($number === '') {
            return false;
        }

        if (str_starts_with($number, '0')) {
            $number = '62'.substr($number, 1);
        }

        return $this->sendToChat($number, $message);
    }

    public function sendToChat(string $target, string $message): bool
    {
        $target = trim($target);

        if ($target === '') {
            return false;
        }

        if (! str_contains($target, '@')) {
            $target = preg_replace('/\D+/', '', $target);

            if ($target === '') {
                return false;
            }

            if (str_starts_with($target, '0')) {
                $target = '62'.substr($target, 1);
            }
        }

        $url = rtrim((string) config('services.wa_bridge.url'), '/').'/send-message';
        $secret = (string) config('services.wa_bridge.secret');

        if ($url === '/send-message' || $secret === '') {
            return false;
        }

        try {
            $response = Http::timeout(15)->post($url, [
                'secret' => $secret,
                'to' => $target,
                'message' => $message,
            ]);

            if (! $response->successful()) {
                $this->logger->log('error', "Gagal kirim notifikasi WA HTTP {$response->status()}");

                return false;
            }

            return true;
        } catch (\Throwable $throwable) {
            $this->logger->log('error', 'Gagal kirim notifikasi WA: '.$throwable->getMessage());

            return false;
        }
    }
}
