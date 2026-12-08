<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BotLog;
use App\Models\PostingRun;
use Illuminate\Support\Facades\DB;

class SystemStatusController extends Controller
{
    public function __invoke()
    {
        return response()->json([
            'web' => [
                'status' => 'online',
                'label' => 'Dashboard aktif',
                'detail' => php_sapi_name(),
            ],
            'php_fastcgi' => $this->portPoolStatus([9010, 9011, 9012, 9013], 'PHP FastCGI Pool'),
            'caddy' => $this->portStatus((int) parse_url((string) config('app.url'), PHP_URL_PORT) ?: 8080, 'Caddy Web Server'),
            'baileys' => $this->portStatus((int) parse_url((string) config('services.wa_bridge.url'), PHP_URL_PORT) ?: 8182, 'Baileys WhatsApp'),
            'queue' => $this->processStatus('*artisan*queue:work*', 'Laravel Queue Worker'),
            'database' => $this->databaseStatus(),
            'last_log' => optional(BotLog::query()->latest('id')->first())->created_at?->toDateTimeString(),
            'last_posting' => optional(PostingRun::query()->latest('id')->first())->created_at?->toDateTimeString(),
        ]);
    }

    private function portStatus(int $port, string $label): array
    {
        $online = $this->isPortListening($port);

        return [
            'status' => $online ? 'online' : 'offline',
            'label' => $label,
            'detail' => $online ? 'Port '.$port.' listen' : 'Port '.$port.' tidak listen',
        ];
    }

    private function portPoolStatus(array $ports, string $label): array
    {
        $onlinePorts = array_values(array_filter($ports, fn (int $port) => $this->isPortListening($port)));
        $onlineCount = count($onlinePorts);
        $totalCount = count($ports);

        return [
            'status' => $onlineCount > 0 ? 'online' : 'offline',
            'label' => $label,
            'detail' => $onlineCount > 0
                ? $onlineCount.'/'.$totalCount.' port listen: '.implode(', ', $onlinePorts)
                : 'Port '.implode(', ', $ports).' tidak listen',
        ];
    }

    private function isPortListening(int $port): bool
    {
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
        $online = is_resource($socket);

        if ($online) {
            fclose($socket);
        }

        return $online;
    }

    private function processStatus(string $pattern, string $label): array
    {
        $safePattern = str_replace("'", "''", $pattern);
        $command = 'powershell.exe -NoProfile -Command "Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like \''.$safePattern.'\' } | Select-Object -First 1 -ExpandProperty ProcessId"';
        $output = trim((string) shell_exec($command));

        return [
            'status' => $output !== '' ? 'online' : 'offline',
            'label' => $label,
            'detail' => $output !== '' ? 'PID '.$output : 'Worker tidak ditemukan',
        ];
    }

    private function databaseStatus(): array
    {
        try {
            DB::connection()->getPdo();

            return [
                'status' => 'online',
                'label' => 'SQLite Database',
                'detail' => database_path('database.sqlite'),
            ];
        } catch (\Throwable $throwable) {
            return [
                'status' => 'offline',
                'label' => 'SQLite Database',
                'detail' => $throwable->getMessage(),
            ];
        }
    }
}
