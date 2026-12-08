<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class GDriveAutoCutService
{
    private const DEFAULT_TVS = ['BANTEN TV', 'MGS TV', 'TV MU', 'JAWAPOS TV', 'CAHAYA TV'];

    public function rootPath(string $path = ''): string
    {
        $root = base_path('..');

        return $path === '' ? $root : $root.DIRECTORY_SEPARATOR.$path;
    }

    public function configPath(): string
    {
        return $this->rootPath('gdrive_config.json');
    }

    public function storagePath(string $path = ''): string
    {
        $storage = $this->rootPath('storage');

        if (! is_dir($storage)) {
            mkdir($storage, 0777, true);
        }

        return $path === '' ? $storage : $storage.DIRECTORY_SEPARATOR.$path;
    }

    public function readConfig(): array
    {
        $config = [];

        if (file_exists($this->configPath())) {
            $decoded = json_decode((string) file_get_contents($this->configPath()), true);
            $config = is_array($decoded) ? $decoded : [];
        }

        return $this->mergeDefaults($config);
    }

    public function writeConfig(array $config): array
    {
        $merged = $this->mergeDefaults($config);
        $payload = json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($payload === false || file_put_contents($this->configPath(), $payload) === false) {
            throw new RuntimeException('Gagal menyimpan gdrive_config.json');
        }

        return $merged;
    }

    public function status(): array
    {
        $statusPath = $this->storagePath('gdrive_autocut_status.json');
        $status = [];

        if (file_exists($statusPath)) {
            $decoded = json_decode((string) file_get_contents($statusPath), true);
            $status = is_array($decoded) ? $decoded : [];
        }

        $status['connected'] = file_exists($this->rootPath('token.pickle'));
        $status['credentials_exists'] = file_exists($this->rootPath('credentials.json'));
        $status['running'] = $this->isRunning();

        if ($status['connected'] && ($status['message'] ?? '') !== 'Error') {
            unset($status['last_error']);
            $status['message'] = $status['message'] ?? 'Google Drive terhubung';
        }

        if (! $status['running'] && ! $status['connected'] && ($status['message'] ?? '') === 'Error' && str_contains((string) ($status['last_error'] ?? ''), "No module named 'cv2'")) {
            $status['message'] = 'Belum login';
            unset($status['last_error']);
        }

        $status['logs'] = $this->logs();
        $status['python'] = implode(' ', $this->pythonCommand([]));
        $config = $this->readConfig();
        $status['monitor_config'] = [
            'active' => (int) ($config['monitor_mode'] ?? 0) === 1,
            'all_tvs' => (int) ($config['monitor_all_tvs'] ?? 0) === 1,
            'selected_tv' => (string) ($config['selected_tv'] ?? ''),
            'target_tv' => (int) ($config['monitor_all_tvs'] ?? 0) === 1 ? 'Semua TV' : (string) ($config['selected_tv'] ?? ''),
            'all_dates' => (int) ($config['monitor_all_dates'] ?? 0) === 1,
            'dates' => (string) ($config['monitor_dates'] ?? ''),
        ];

        return $status;
    }

    public function logs(int $limit = 160): array
    {
        $logPath = $this->storagePath('gdrive_autocut.log');

        if (! file_exists($logPath)) {
            return [];
        }

        $lines = file($logPath, FILE_IGNORE_NEW_LINES) ?: [];

        return array_slice($lines, -$limit);
    }

    public function startAuth(): array
    {
        $result = $this->runWorker(['auth-url', '--redirect-uri', $this->oauthRedirectUri()], 30);
        $payload = $this->decodeJsonOutput($result['output']);

        if (! is_array($payload) || empty($payload['auth_url'])) {
            throw new RuntimeException($result['error'] ?: 'Gagal membuat link login Google Drive.');
        }

        return [
            'success' => true,
            'message' => 'Link login Google Drive dibuat.',
            'auth_url' => $payload['auth_url'],
        ];
    }

    public function completeAuth(string $code, ?string $state = null): array
    {
        $arguments = ['auth-code', '--code', $code, '--redirect-uri', $this->oauthRedirectUri()];

        if ($state !== null && $state !== '') {
            $arguments = array_merge($arguments, ['--state', $state]);
        }

        $result = $this->runWorker($arguments, 60);
        $payload = $this->decodeJsonOutput($result['output']);

        if (! is_array($payload) || empty($payload['success'])) {
            throw new RuntimeException($result['error'] ?: 'Login Google Drive gagal.');
        }

        return $payload;
    }

    public function folders(string $tv): array
    {
        $result = $this->runWorker(['folders', '--tv', $tv], 60);
        $json = $this->decodeJsonOutput($result['output']);

        if (! is_array($json)) {
            throw new RuntimeException($result['error'] ?: 'Response folder GDrive tidak valid.');
        }

        return $json['folders'] ?? [];
    }

    public function start(array $payload): array
    {
        if ($this->isRunning()) {
            throw new RuntimeException('Auto Cut GDrive masih berjalan.');
        }

        $payloadPath = $this->storagePath('gdrive_autocut_payload.json');
        file_put_contents($payloadPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        file_put_contents($this->storagePath('gdrive_autocut_status.json'), json_encode([
            'running' => true,
            'mode' => $payload['mode'] ?? 'selected',
            'message' => 'Menjalankan worker Auto Cut GDrive...',
            'connected' => file_exists($this->rootPath('token.pickle')),
            'updated_at' => now()->toIso8601String(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->startBackground(['run', '--payload', $payloadPath]);

        return ['success' => true, 'message' => 'Auto Cut GDrive dimulai.'];
    }

    public function stop(): array
    {
        file_put_contents($this->storagePath('gdrive_autocut.stop'), now()->toDateTimeString());

        return ['success' => true, 'message' => 'Perintah stop dikirim.'];
    }

    public function clearHistory(): array
    {
        file_put_contents($this->rootPath('processed_history.json'), "{}\n");
        file_put_contents($this->storagePath('gdrive_autocut.log'), '');

        return ['success' => true, 'message' => 'Riwayat dan log Auto Cut GDrive dibersihkan.'];
    }

    public function startLocalFolderPicker(?string $initialPath = null): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            throw new RuntimeException('Browse folder hanya tersedia di Windows.');
        }

        $bridgeUrl = rtrim((string) (env('WA_BRIDGE_URL') ?: 'http://127.0.0.1:8182'), '/');
        $startPath = trim((string) ($initialPath ?? '')) ?: 'C:\\';

        return [
            'success' => true,
            'pending' => true,
            'message' => 'Dialog pilih folder dibuka.',
            'browser_url' => $bridgeUrl.'/folder-picker?path='.urlencode($startPath),
        ];
    }

    public function localFolderPickerResult(): array
    {
        $resultPath = $this->storagePath('folder-picker-result.json');

        if (! file_exists($resultPath)) {
            return [
                'success' => true,
                'pending' => true,
                'message' => 'Menunggu pilihan folder.',
            ];
        }

        $raw = (string) file_get_contents($resultPath);
        $decoded = json_decode($this->stripUtf8Bom($raw), true);

        if (is_array($decoded)) {
            return array_replace([
                'success' => true,
                'pending' => false,
                'cancelled' => false,
                'path' => '',
            ], $decoded, ['pending' => false]);
        }

        return [
            'success' => false,
            'pending' => false,
            'message' => 'Hasil pilih folder tidak valid.',
        ];
    }

    private function mergeDefaults(array $config): array
    {
        $defaults = [
            'selected_tv' => 'BANTEN TV',
            'monitor_all_tvs' => 0,
            'monitor_mode' => 0,
            'monitor_all_dates' => 0,
            'monitor_dates' => now()->format('d m Y'),
            'tvs' => [],
        ];

        $config = array_replace_recursive($defaults, $config);

        if (isset($config['tvs']['JAWA POS TV']) && ! isset($config['tvs']['JAWAPOS TV'])) {
            $config['tvs']['JAWAPOS TV'] = $config['tvs']['JAWA POS TV'];
            unset($config['tvs']['JAWA POS TV']);
        }

        foreach (self::DEFAULT_TVS as $tv) {
            $config['tvs'][$tv] = array_replace_recursive($this->defaultTvConfig(), $config['tvs'][$tv] ?? []);
        }

        foreach ($config['tvs'] as $tv => $settings) {
            $config['tvs'][$tv] = array_replace_recursive($this->defaultTvConfig(), is_array($settings) ? $settings : []);
        }

        return $config;
    }

    private function defaultTvConfig(): array
    {
        return [
            'folder_id' => '',
            'dest_folder_id' => '',
            'local_save_dir' => '',
            'intro_template_path' => '',
            'gandakan_count' => '5',
            'intro_duration' => '2.0',
            'match_threshold' => '0.8',
            'first_slice_duration' => '13.0',
            'other_slice_duration' => '10.0',
            'tanpa_intro' => '0',
        ];
    }

    private function runWorker(array $arguments, int $timeout = 30): array
    {
        $process = new Process($this->pythonCommand($arguments), $this->rootPath(), null, null, $timeout);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(trim($process->getErrorOutput()) ?: trim($process->getOutput()) ?: 'Worker Auto Cut GDrive gagal.');
        }

        return [
            'output' => trim($process->getOutput()),
            'error' => trim($process->getErrorOutput()),
        ];
    }

    private function decodeJsonOutput(string $output): ?array
    {
        $lines = array_reverse(array_filter(array_map('trim', preg_split('/\R/', $output) ?: [])));

        foreach ($lines as $line) {
            $decoded = json_decode($line, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $decoded = json_decode(trim($output), true);

        return is_array($decoded) ? $decoded : null;
    }

    private function psQuote(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }

    private function stripUtf8Bom(string $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }

    private function windowsArgument(string $value): string
    {
        if ($value === '') {
            return '""';
        }

        if (! preg_match('/[\s"]/', $value)) {
            return $value;
        }

        return '"'.str_replace('"', '\\"', $value).'"';
    }

    private function startBackground(array $arguments): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $command = $this->pythonCommand($arguments);
            $executable = array_shift($command);
            $argumentList = implode(' ', array_map($this->windowsArgument(...), $command));
            $ps = 'Start-Process -FilePath '.$this->psQuote((string) $executable)
                .' -ArgumentList '.$this->psQuote($argumentList)
                .' -WorkingDirectory '.$this->psQuote($this->rootPath())
                .' -WindowStyle Hidden';

            $process = new Process(['powershell.exe', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-Command', $ps], $this->rootPath(), null, null, 15);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException(trim($process->getErrorOutput()) ?: 'Worker Auto Cut GDrive gagal dijalankan.');
            }

            return;
        }

        $process = new Process($this->pythonCommand($arguments), $this->rootPath(), null, null, null);
        $process->disableOutput();
        $process->start();
    }

    private function pythonCommand(array $arguments): array
    {
        $venvPython = $this->rootPath('.venv'.DIRECTORY_SEPARATOR.'Scripts'.DIRECTORY_SEPARATOR.'python.exe');
        $worker = $this->rootPath('tools'.DIRECTORY_SEPARATOR.'gdrive_autocut_worker.py');

        if (file_exists($venvPython)) {
            return array_merge([$venvPython, $worker], $arguments);
        }

        $python = PHP_OS_FAMILY === 'Windows' ? ['py', '-3'] : ['python3'];

        return array_merge($python, [$worker], $arguments);
    }

    private function oauthRedirectUri(): string
    {
        return rtrim((string) config('app.url', 'http://127.0.0.1:8080'), '/').'/gdrive/oauth/callback';
    }

    private function isRunning(): bool
    {
        $pidPath = $this->storagePath('gdrive_autocut.pid');

        if (! file_exists($pidPath)) {
            return false;
        }

        $pid = (int) trim((string) file_get_contents($pidPath));

        if ($pid <= 0) {
            return false;
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            return function_exists('posix_kill') ? posix_kill($pid, 0) : true;
        }

        $process = new Process(['tasklist', '/FI', "PID eq {$pid}", '/FO', 'CSV', '/NH']);
        $process->run();

        return str_contains($process->getOutput(), (string) $pid);
    }
}
