<?php

namespace App\Jobs;

use App\Models\PostingRun;
use App\Services\BotConfigService;
use App\Services\BotLogger;
use App\Services\GoogleSheetService;
use App\Services\PressReleaseParser;
use App\Services\WhatsAppBridgeService;
use App\Services\WordpressXmlRpcService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessIncomingRelease implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(private readonly array $payload)
    {
    }

    public function handle(
        BotConfigService $configService,
        PressReleaseParser $parser,
        WordpressXmlRpcService $wordpress,
        GoogleSheetService $googleSheet,
        WhatsAppBridgeService $whatsApp,
        BotLogger $logger
    ): void {
        $config = $configService->read();
        $text = trim((string) ($this->payload['text'] ?? $this->payload['body'] ?? ''));
        $media = collect($this->payload['media'] ?? [])
            ->filter(fn ($item) => is_array($item) && (! empty($item['data']) || ! empty($item['path'])))
            ->values()
            ->all();
        $expectedMediaCount = (int) ($this->payload['expected_media_count'] ?? count($media));
        $groupName = (string) ($this->payload['group_name'] ?? 'Grup WhatsApp');

        if ($text === '') {
            $logger->log('error', 'Webhook WA diterima tanpa teks rilis. Dibatalkan.');

            return;
        }

        if ($this->isBotNotification($text)) {
            $logger->log('bot', 'Notifikasi bot diabaikan dan tidak diproses sebagai rilis.', [
                'group_name' => $groupName,
            ]);

            return;
        }

        $parsed = $parser->parse($text);

        $run = PostingRun::create([
            'group_name' => $groupName,
            'title' => $parsed['title'],
            'slug' => $parsed['slug'],
            'release_date' => $parsed['releaseDate'],
            'media_count' => count($media),
            'status' => 'processing',
        ]);

        $logger->log('bot', 'Mulai memproses rilis dari grup "'.$groupName.'"...', ['run_id' => $run->id]);
        $logger->log('bot', 'Judul rilis hasil ekstrak: "'.$parsed['title'].'"');
        $logger->log('bot', 'Tanggal rilis hasil ekstrak: '.$parsed['releaseDate']->toDateString());
        $logger->log('bot', 'Tag WP: '.implode(', ', $parsed['tags']));

        if ($expectedMediaCount > 0 && count($media) === 0) {
            $message = "Posting dibatalkan: {$expectedMediaCount} media terdeteksi, tapi tidak ada gambar yang berhasil diunduh.";
            $logger->log('error', $message);
            $run->update(['status' => 'failed', 'error_messages' => [$message]]);

            return;
        }

        if ($expectedMediaCount > count($media)) {
            $logger->log('error', 'Sebagian gambar gagal diunduh: berhasil '.count($media).'/'.$expectedMediaCount.'. Posting dilanjutkan dengan gambar yang tersedia.');
        }

        $activeWebsites = $configService->activeWebsites();

        if (! $activeWebsites) {
            $message = 'Tidak ada website WordPress aktif yang terkonfigurasi.';
            $logger->log('bot', $message);
            $run->update(['status' => 'failed', 'error_messages' => [$message]]);

            return;
        }

        $successLinks = [];
        $skippedSites = [];
        $errors = [];

        foreach ($activeWebsites as $site) {
            $siteUrl = (string) ($site['url'] ?? '');

            try {
                $logger->log('bot', 'Mengecek duplikat post di '.$siteUrl.'...');
                $existingSlug = $wordpress->checkPostExists($site, $parsed['slug']);

                if ($existingSlug) {
                    $existingLink = $wordpress->formatLink($this->baseUrl($siteUrl), $existingSlug, $parsed['releaseDate'], $site['linkFormat'] ?? 'postname');
                    $logger->log('bot', 'SKIP '.$siteUrl.' - post sudah ada: '.$existingLink);
                    $skippedSites[] = ['url' => $siteUrl, 'existing_link' => $existingLink];

                    continue;
                }

                $siteUploadedFiles = [];

                foreach ($media as $index => $file) {
                    $number = $index + 1;
                    $logger->log('bot', "Mengupload gambar {$number} ke {$siteUrl}...");
                    $uploadFile = $this->mediaForUpload($file, $logger);

                    if (! $uploadFile) {
                        $logger->log('error', "Gambar {$number} tidak bisa dibaca dari storage lokal. Lanjut ke gambar berikutnya.");

                        continue;
                    }

                    $uploaded = $wordpress->retry(
                        fn () => $wordpress->uploadMedia($site, $uploadFile),
                        "Upload gambar {$number} ke {$siteUrl}"
                    );

                    if (! $uploaded) {
                        $logger->log('error', "Gambar {$number} gagal diupload ke {$siteUrl} setelah retry. Lanjut ke gambar berikutnya.");

                        continue;
                    }

                    $caption = (string) ($file['caption'] ?? '');

                    if ($caption !== '') {
                        $wordpress->retry(
                            fn () => $wordpress->setMediaCaption($site, (int) $uploaded['id'], $caption),
                            'Set caption media '.$uploaded['id'].' di '.$siteUrl
                        );
                    }

                    $siteUploadedFiles[] = [
                        'id' => (int) $uploaded['id'],
                        'url' => $uploaded['url'],
                        'caption' => $caption,
                    ];

                    $logger->log('bot', "Gambar {$number} berhasil diupload ke {$siteUrl} (Media ID: {$uploaded['id']})");
                }

                $thumbnailId = $siteUploadedFiles[0]['id'] ?? 0;
                $thumbnailCaption = $siteUploadedFiles[0]['caption'] ?? '';
                $thumbnailCaptionHtml = $thumbnailCaption !== ''
                    ? '<div style="text-align:center; font-size:11px; font-style:italic; color:#666; margin:6px 0 14px 0; line-height:1.35;">'.$parser->formatWaFormatting($thumbnailCaption).'</div>'
                    : '';

                $embedHtml = '';
                $secondImage = $siteUploadedFiles[1] ?? null;

                if ($secondImage) {
                    $captionHtml = $secondImage['caption'] !== ''
                        ? '<span style="font-size: 11px; font-style: italic; color: #666; display: block; margin-top: 5px; line-height:1.35;">'.$parser->formatWaFormatting($secondImage['caption']).'</span>'
                        : '';
                    $embedHtml = '<div style="text-align: center; margin: 20px 0;">
  <img src="'.e($secondImage['url']).'" style="max-width: 100%; height: auto; border-radius: 6px;" alt="Image 2"><br>
  '.$captionHtml.'
</div>';
                }

                $contentHtml = $thumbnailCaptionHtml.$parser->convertParagraphsToHtml($parsed['contentBody'], $embedHtml);

                $logger->log('bot', 'Membuat posting rilis berita di '.$siteUrl.'...');

                $postId = $wordpress->retry(
                    fn () => $wordpress->createPost(
                        $site,
                        $parsed['title'],
                        $contentHtml,
                        $parsed['slug'],
                        'News',
                        $parsed['tags'],
                        $thumbnailId,
                        $parsed['releaseDate']
                    ),
                    'Membuat post di '.$siteUrl
                );

                if (! $postId) {
                    $errors[] = 'Gagal membuat posting di '.$siteUrl;

                    continue;
                }

                $logger->log('bot', 'Mengambil link rilis final dari situs '.$siteUrl.'...');
                $realLink = $wordpress->retry(
                    fn () => $wordpress->getPostLink($site, (string) $postId, $parsed['releaseDate'], $parsed['slug']),
                    'Mengambil link post dari '.$siteUrl
                );

                if ($realLink) {
                    $successLinks[] = $realLink;
                    $logger->log('success', 'Rilis sukses diposting: '.$realLink);
                }
            } catch (\Throwable $throwable) {
                $message = 'Gagal memproses situs '.$siteUrl.': '.$throwable->getMessage();
                $errors[] = $message;
                $logger->log('error', $message);
            }
        }

        if (count($successLinks) === 0 && count($skippedSites) === 0) {
            $message = 'Tidak ada rilis berita yang sukses terposting ke WordPress.';
            $logger->log('bot', $message);
            $run->update([
                'status' => 'failed',
                'success_links' => $successLinks,
                'skipped_sites' => $skippedSites,
                'error_messages' => array_merge($errors, [$message]),
            ]);

            return;
        }

        if ($skippedSites) {
            $logger->log('bot', count($skippedSites).' website di-skip karena post sudah ada sebelumnya.');
        }

        $googleSheetSuccess = 0;
        $logger->log('bot', 'Mengirim '.count($successLinks).' link baru ke Google Sheet...');

        foreach ($successLinks as $link) {
            if ($googleSheet->submit($config['defaultAuthor'] ?? 'Kurnia', $parsed['releaseDate'], $parsed['title'], $link)) {
                $googleSheetSuccess++;
            }

            usleep(300000);
        }

        $run->update([
            'status' => 'completed',
            'success_count' => count($successLinks),
            'skipped_count' => count($skippedSites),
            'google_sheet_success_count' => $googleSheetSuccess,
            'success_links' => $successLinks,
            'skipped_sites' => $skippedSites,
            'error_messages' => $errors,
        ]);

        $logger->log('success', 'Proses rilis selesai. '.count($successLinks).' posting baru terbit, '.count($skippedSites).' di-skip, '.$googleSheetSuccess.' link terkirim ke Google Sheets.');
        $this->cleanupMediaFiles($media, $logger);

        $notificationTarget = $this->notificationTarget($config);

        if ($notificationTarget !== '') {
            $whatsApp->sendToChat($notificationTarget, $this->notificationText($parsed, $successLinks, $skippedSites, $googleSheetSuccess));
        }
    }

    private function notificationTarget(array $config): string
    {
        $mode = (string) ($config['notificationTarget'] ?? 'source_group');

        if ($mode === 'selected_group') {
            return trim((string) ($config['notificationGroupJid'] ?? ''));
        }

        if ($mode === 'legacy_number') {
            return trim((string) ($config['notificationNumber'] ?? ''));
        }

        $sourceGroup = trim((string) ($this->payload['group_jid'] ?? ''));

        if ($sourceGroup !== '') {
            return $sourceGroup;
        }

        return trim((string) ($config['notificationGroupJid'] ?? $config['notificationNumber'] ?? ''));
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

    private function notificationText(array $parsed, array $successLinks, array $skippedSites, int $googleSheetSuccess): string
    {
        $message = "*INFO BOT ANGIN SURGA LARAVEL*\n\n";
        $message .= "Rilis berita berhasil diproses!\n\n";
        $message .= '*Judul:* '.$parsed['title']."\n";
        $message .= '*Tanggal:* '.$parsed['releaseDate']->locale('id')->translatedFormat('j F Y')."\n\n";

        if ($successLinks) {
            $message .= '*Link Posting Baru ('.count($successLinks)."):*\n";
            foreach ($successLinks as $index => $link) {
                $message .= ($index + 1).'. '.$link."\n";
            }
        }

        if ($skippedSites) {
            $message .= "\n*Di-skip (sudah ada - ".count($skippedSites)."):*\n";
            foreach ($skippedSites as $index => $site) {
                $message .= ($index + 1).'. '.$site['existing_link']."\n";
            }
        }

        $message .= "\nTotal: ".count($successLinks).' posting baru, '.count($skippedSites).' di-skip, '.$googleSheetSuccess.' link terkirim ke Google Sheets.';

        return $message;
    }

    private function baseUrl(string $xmlRpcUrl): string
    {
        return preg_replace('#/xmlrpc\.php$#', '', $xmlRpcUrl) ?: $xmlRpcUrl;
    }

    private function mediaForUpload(array $file, BotLogger $logger): ?array
    {
        if (! empty($file['data'])) {
            return $file;
        }

        $path = (string) ($file['path'] ?? '');

        if ($path === '' || ! is_file($path)) {
            $logger->log('error', 'File media tidak ditemukan: '.$path);

            return null;
        }

        $contents = file_get_contents($path);

        if ($contents === false || strlen($contents) < 100) {
            $logger->log('error', 'File media kosong/rusak: '.$path);

            return null;
        }

        return [
            'data' => base64_encode($contents),
            'mimetype' => $file['mimetype'] ?? 'image/jpeg',
            'filename' => $file['filename'] ?? basename($path),
            'caption' => $file['caption'] ?? '',
        ];
    }

    private function cleanupMediaFiles(array $media, BotLogger $logger): void
    {
        foreach ($media as $file) {
            $path = (string) ($file['path'] ?? '');

            if ($path !== '' && is_file($path)) {
                @unlink($path);
            }
        }
    }
}
