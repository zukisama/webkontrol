<?php

namespace App\Services;

use App\Models\MonitoredWebsite;
use GuzzleHttp\TransferStats;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class WebsiteMonitorService
{
    private const DEFAULT_SHEET_URL = 'https://docs.google.com/spreadsheets/d/156uqaw-JFx-ZQ0fakBPidMkoLE87u8bbPB4cLImQxxU/edit?gid=793330039#gid=793330039';

    private const DEFAULT_SHEET_GID = '793330039';

    private const BATCH_SIZE = 12;

    public function configPath(): string
    {
        return base_path('../storage/website_monitor_config.json');
    }

    public function defaults(): array
    {
        return [
            'sheet_url' => self::DEFAULT_SHEET_URL,
            'sheet_gid' => self::DEFAULT_SHEET_GID,
            'slow_threshold_ms' => 3000,
            'timeout_seconds' => 10,
            'last_synced_at' => null,
            'last_checked_at' => null,
        ];
    }

    public function readConfig(): array
    {
        $path = $this->configPath();

        if (! file_exists($path)) {
            return $this->defaults();
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            return $this->defaults();
        }

        return array_replace($this->defaults(), $decoded);
    }

    public function writeConfig(array $overrides): array
    {
        $config = array_replace($this->defaults(), $this->readConfig(), $overrides);
        $dir = dirname($this->configPath());

        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $payload = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($payload === false || file_put_contents($this->configPath(), $payload) === false) {
            throw new RuntimeException('Gagal menyimpan konfigurasi Monitoring Web.');
        }

        return $config;
    }

    public function buildCsvExportUrl(string $sheetUrl, ?string $fallbackGid = null): string
    {
        $trimmed = trim($sheetUrl);

        if ($trimmed === '') {
            throw new RuntimeException('URL spreadsheet belum diisi.');
        }

        if (preg_match('/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/', $trimmed, $idMatch)) {
            $spreadsheetId = $idMatch[1];
            $gid = null;

            if (preg_match('/[?#&]gid=(\d+)/', $trimmed, $gidMatch)) {
                $gid = $gidMatch[1];
            } elseif ($fallbackGid !== null && $fallbackGid !== '') {
                $gid = $fallbackGid;
            } else {
                $gid = '0';
            }

            return "https://docs.google.com/spreadsheets/d/{$spreadsheetId}/export?format=csv&gid={$gid}";
        }

        return $trimmed;
    }

    public function syncFromSpreadsheet(?string $sheetUrl = null, ?string $sheetGid = null): array
    {
        $config = $this->readConfig();
        $targetUrl = trim((string) ($sheetUrl ?? $config['sheet_url']));
        $targetGid = $sheetGid !== null ? trim($sheetGid) : (string) ($config['sheet_gid'] ?? self::DEFAULT_SHEET_GID);

        if ($targetUrl !== '' && preg_match('/[?#&]gid=(\d+)/', $targetUrl, $gidMatch)) {
            $targetGid = $gidMatch[1];
        }

        $csvUrl = $this->buildCsvExportUrl($targetUrl, $targetGid);

        try {
            $response = Http::timeout(25)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; AnginSurgaMonitor/1.0)',
                    'Accept' => 'text/csv,text/plain,*/*',
                ])
                ->get($csvUrl);
        } catch (Throwable $throwable) {
            throw new RuntimeException('Gagal mengunduh spreadsheet: '.$throwable->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                "Gagal membaca spreadsheet (HTTP {$response->status()}). Pastikan akses share diset ke \"Siapa saja yang memiliki link → Pelihat (Viewer)\"."
            );
        }

        $body = (string) $response->body();
        $contentType = strtolower((string) $response->header('Content-Type'));

        if (
            str_contains($contentType, 'text/html')
            || str_contains(ltrim($body), '<!DOCTYPE html')
            || str_contains(ltrim($body), '<html')
        ) {
            throw new RuntimeException(
                'Spreadsheet masih bersifat privat atau mengarah ke halaman login Google. Ubah akses share menjadi "Siapa saja yang memiliki link → Pelihat (Viewer)" lalu coba Sync lagi.'
            );
        }

        $parsed = $this->parseCsvDomains($body);

        if ($parsed === []) {
            throw new RuntimeException('Tidak ditemukan daftar domain/URL website yang valid pada tab spreadsheet tersebut.');
        }

        $now = now();
        $domainsInSheet = [];

        foreach ($parsed as $item) {
            $domainsInSheet[] = $item['domain'];

            MonitoredWebsite::updateOrCreate(
                ['domain' => $item['domain']],
                [
                    'url' => $item['url'],
                    'pic' => $item['pic'],
                    'article_count' => $item['article_count'],
                    'synced_at' => $now,
                ]
            );
        }

        $removed = MonitoredWebsite::whereNotIn('domain', $domainsInSheet)->delete();

        $this->writeConfig([
            'sheet_url' => $targetUrl,
            'sheet_gid' => $targetGid,
            'last_synced_at' => $now->toDateTimeString(),
        ]);

        return [
            'synced_count' => count($parsed),
            'removed_count' => $removed,
            'csv_url' => $csvUrl,
        ];
    }

    public function parseCsvDomains(string $csvContent): array
    {
        $cleanContent = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [];
        }

        fwrite($stream, $cleanContent);
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = $row;
        }

        fclose($stream);

        if ($rows === []) {
            return [];
        }

        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), $rows[0]);
        $domainCol = $this->findColumnIndex($header, ['domain', 'website', 'url', 'link', 'situs', 'host']);
        $picCol = $this->findColumnIndex($header, ['nama', 'pic', 'author', 'personil', 'owner']);
        $countCol = $this->findColumnIndex($header, ['counta of domain', 'count', 'jumlah', 'total', 'artikel']);

        $startRow = 0;

        if ($domainCol !== null || $picCol !== null || $countCol !== null) {
            $startRow = 1;
            $domainCol ??= 0;
        } else {
            $domainCol = 0;
        }

        $grouped = [];
        $currentDomain = null;

        for ($i = $startRow; $i < count($rows); $i++) {
            $row = $rows[$i];
            $rawDomain = trim((string) ($row[$domainCol] ?? ''));
            $rawPic = $picCol !== null ? trim((string) ($row[$picCol] ?? '')) : '';
            $rawCount = $countCol !== null ? trim((string) ($row[$countCol] ?? '')) : '';

            if (strcasecmp($rawDomain, 'grand total') === 0 || str_starts_with(strtolower($rawDomain), 'total')) {
                $currentDomain = null;
                continue;
            }

            if ($rawDomain !== '') {
                $normalized = $this->normalizeDomainAndUrl($rawDomain);

                if ($normalized !== null) {
                    $currentDomain = $normalized['domain'];

                    if (! isset($grouped[$currentDomain])) {
                        $grouped[$currentDomain] = [
                            'domain' => $normalized['domain'],
                            'url' => $normalized['url'],
                            'article_count' => 0,
                            'pic_counts' => [],
                        ];
                    }
                } else {
                    $currentDomain = null;
                    continue;
                }
            }

            if ($currentDomain === null) {
                continue;
            }

            $countValue = (int) preg_replace('/[^\d]/', '', $rawCount);

            if ($countValue > 0) {
                $grouped[$currentDomain]['article_count'] += $countValue;
            }

            if ($rawPic !== '' && strcasecmp($rawPic, 'grand total') !== 0) {
                $weight = $countValue > 0 ? $countValue : 1;
                $grouped[$currentDomain]['pic_counts'][$rawPic] = ($grouped[$currentDomain]['pic_counts'][$rawPic] ?? 0) + $weight;
            }
        }

        $results = [];

        foreach ($grouped as $item) {
            $primaryPic = null;

            if ($item['pic_counts'] !== []) {
                arsort($item['pic_counts']);
                $primaryPic = (string) array_key_first($item['pic_counts']);
            }

            $results[] = [
                'domain' => $item['domain'],
                'url' => $item['url'],
                'pic' => $primaryPic,
                'article_count' => $item['article_count'],
            ];
        }

        usort($results, fn (array $a, array $b) => strcmp($a['domain'], $b['domain']));

        return $results;
    }

    public function checkWebsites(?array $ids = null): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        $config = $this->readConfig();
        $timeout = max(3, min(30, (int) ($config['timeout_seconds'] ?? 10)));
        $slowThresholdMs = max(500, (int) ($config['slow_threshold_ms'] ?? 3000));

        $query = MonitoredWebsite::query()->orderBy('domain');

        if ($ids !== null && $ids !== []) {
            $query->whereIn('id', $ids);
        }

        /** @var Collection<int, MonitoredWebsite> $websites */
        $websites = $query->get();

        if ($websites->isEmpty()) {
            return [
                'checked_count' => 0,
                'online' => 0,
                'slow' => 0,
                'down' => 0,
            ];
        }

        $counts = ['checked_count' => 0, 'online' => 0, 'slow' => 0, 'down' => 0];
        $checkedAt = now();

        foreach ($websites->chunk(self::BATCH_SIZE) as $batch) {
            /** @var array<int, array{time_ms: int|null, final_url: string|null}> $statsMap */
            $statsMap = [];
            $batchStart = microtime(true);

            $responses = Http::pool(function (Pool $pool) use ($batch, $timeout, &$statsMap) {
                foreach ($batch as $site) {
                    $siteId = $site->id;
                    $statsMap[$siteId] = ['time_ms' => null, 'final_url' => null];

                    $pool->as((string) $siteId)
                        ->timeout($timeout)
                        ->connectTimeout(min(6, $timeout))
                        ->withHeaders([
                            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
                            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                        ])
                        ->withOptions([
                            'http_errors' => false,
                            'allow_redirects' => ['max' => 5, 'track_redirects' => true],
                            'on_stats' => function (TransferStats $stats) use (&$statsMap, $siteId) {
                                $statsMap[$siteId]['time_ms'] = (int) round($stats->getTransferTime() * 1000);
                                $statsMap[$siteId]['final_url'] = (string) $stats->getEffectiveUri();
                            },
                        ])
                        ->get($site->url);
                }
            });

            $fallbackMs = (int) round((microtime(true) - $batchStart) * 1000);

            foreach ($batch as $site) {
                $key = (string) $site->id;
                $result = $responses[$key] ?? null;
                $elapsedMs = $statsMap[$site->id]['time_ms'] ?? $fallbackMs;
                $finalUrl = $statsMap[$site->id]['final_url'] ?: $site->url;

                if ($result instanceof Response) {
                    $httpCode = $result->status();

                    if ($httpCode >= 200 && $httpCode < 400) {
                        $status = $elapsedMs >= $slowThresholdMs ? 'slow' : 'online';
                        $errorMessage = $status === 'slow' ? "Respon lambat ({$elapsedMs} ms)" : null;
                    } else {
                        $status = 'down';
                        $errorMessage = $this->describeHttpError($httpCode);
                    }

                    $site->update([
                        'status' => $status,
                        'http_status' => $httpCode,
                        'response_time_ms' => $elapsedMs,
                        'final_url' => $finalUrl,
                        'error_message' => $errorMessage,
                        'checked_at' => $checkedAt,
                    ]);
                } elseif ($result instanceof Throwable) {
                    $status = 'down';

                    $site->update([
                        'status' => $status,
                        'http_status' => null,
                        'response_time_ms' => $elapsedMs,
                        'final_url' => $finalUrl,
                        'error_message' => $this->describeConnectionError($result->getMessage(), $timeout),
                        'checked_at' => $checkedAt,
                    ]);
                } else {
                    $status = 'down';

                    $site->update([
                        'status' => $status,
                        'http_status' => null,
                        'response_time_ms' => $elapsedMs,
                        'final_url' => $finalUrl,
                        'error_message' => 'Tidak ada respon dari server.',
                        'checked_at' => $checkedAt,
                    ]);
                }

                $counts['checked_count']++;
                $counts[$status]++;
            }
        }

        if ($ids === null || $ids === []) {
            $this->writeConfig(['last_checked_at' => $checkedAt->toDateTimeString()]);
        }

        return $counts;
    }

    public function snapshot(): array
    {
        $config = $this->readConfig();
        $websites = MonitoredWebsite::query()
            ->orderByRaw("CASE status WHEN 'down' THEN 1 WHEN 'slow' THEN 2 WHEN 'unchecked' THEN 3 ELSE 4 END")
            ->orderBy('domain')
            ->get();

        $pics = $websites->pluck('pic')
            ->filter(fn ($pic) => is_string($pic) && trim($pic) !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $summary = [
            'total' => $websites->count(),
            'online' => $websites->where('status', 'online')->count(),
            'slow' => $websites->where('status', 'slow')->count(),
            'down' => $websites->where('status', 'down')->count(),
            'unchecked' => $websites->where('status', 'unchecked')->count(),
        ];

        return [
            'config' => $config,
            'summary' => $summary,
            'pics' => $pics,
            'websites' => $websites->map(fn (MonitoredWebsite $site) => [
                'id' => $site->id,
                'domain' => $site->domain,
                'url' => $site->url,
                'pic' => $site->pic,
                'article_count' => $site->article_count,
                'status' => $site->status,
                'http_status' => $site->http_status,
                'response_time_ms' => $site->response_time_ms,
                'final_url' => $site->final_url,
                'error_message' => $site->error_message,
                'checked_at' => $site->checked_at?->toDateTimeString(),
                'synced_at' => $site->synced_at?->toDateTimeString(),
            ])->values()->all(),
        ];
    }

    private function findColumnIndex(array $header, array $candidates): ?int
    {
        foreach ($header as $index => $colName) {
            foreach ($candidates as $candidate) {
                if ($colName === $candidate || str_contains($colName, $candidate)) {
                    return $index;
                }
            }
        }

        return null;
    }

    private function normalizeDomainAndUrl(string $raw): ?array
    {
        $value = trim($raw);

        if ($value === '') {
            return null;
        }

        $withScheme = preg_match('/^https?:\/\//i', $value) ? $value : 'https://'.$value;
        $parts = parse_url($withScheme);
        $host = strtolower(trim((string) ($parts['host'] ?? '')));
        $host = preg_replace('/^www\./', '', $host) ?? $host;

        if ($host === '' || ! preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $host)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));

        return [
            'domain' => $host,
            'url' => "{$scheme}://{$host}",
        ];
    }

    private function describeHttpError(int $status): string
    {
        return match ($status) {
            403 => 'HTTP 403 (Forbidden / proteksi firewall)',
            404 => 'HTTP 404 (Not Found)',
            500 => 'HTTP 500 (Internal Server Error)',
            502 => 'HTTP 502 (Bad Gateway)',
            503 => 'HTTP 503 (Service Unavailable)',
            504 => 'HTTP 504 (Gateway Timeout)',
            520, 521, 522, 523, 524 => "HTTP {$status} (Origin server bermasalah / Cloudflare)",
            default => "HTTP {$status}",
        };
    }

    private function describeConnectionError(string $message, int $timeout): string
    {
        $lower = strtolower($message);

        if (str_contains($lower, 'curl error 28') || str_contains($lower, 'timed out')) {
            return "Timeout (> {$timeout} dtk)";
        }

        if (str_contains($lower, 'curl error 6') || str_contains($lower, 'could not resolve host')) {
            return 'DNS tidak ditemukan (domain tidak resolve)';
        }

        if (str_contains($lower, 'curl error 7') || str_contains($lower, 'failed to connect')) {
            return 'Koneksi ditolak / server mati';
        }

        if (
            str_contains($lower, 'curl error 60')
            || str_contains($lower, 'curl error 51')
            || str_contains($lower, 'ssl')
            || str_contains($lower, 'certificate')
        ) {
            return 'SSL Certificate bermasalah / expired';
        }

        if (str_contains($lower, 'curl error 35') || str_contains($lower, 'curl error 56') || str_contains($lower, 'reset by peer')) {
            return 'Koneksi diputus server (SSL/Reset)';
        }

        return mb_strimwidth(trim($message), 0, 140, '...');
    }
}
