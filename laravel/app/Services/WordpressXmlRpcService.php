<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

class WordpressXmlRpcService
{
    public function __construct(private readonly BotLogger $logger)
    {
    }

    public function retry(callable $callback, string $description, int $maxRetries = 3, int $baseDelayMs = 3000): mixed
    {
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            try {
                $result = $callback();

                if ($result !== null && $result !== false) {
                    if ($attempt > 1) {
                        $this->logger->log('bot', "Berhasil pada percobaan ke-{$attempt}: {$description}");
                    }

                    return $result;
                }

                $this->logger->log('error', "[Attempt {$attempt}/{$maxRetries}] {$description}: hasil null/gagal");
            } catch (\Throwable $throwable) {
                $this->logger->log('error', "[Attempt {$attempt}/{$maxRetries}] {$description}: {$throwable->getMessage()}");
            }

            if ($attempt < $maxRetries) {
                $delayMs = $baseDelayMs * $attempt;
                $this->logger->log('bot', 'Menunggu '.($delayMs / 1000).' detik sebelum retry ke-'.($attempt + 1).'...');
                usleep($delayMs * 1000);
            }
        }

        $this->logger->log('error', "Gagal setelah {$maxRetries} percobaan: {$description}");

        return null;
    }

    public function checkPostExists(array $site, string $slug): ?string
    {
        $search = str_replace('-', ' ', $slug);
        $xml = '<?xml version="1.0"?>
<methodCall>
  <methodName>wp.getPosts</methodName>
  <params>
    <param><value><int>1</int></value></param>
    <param><value><string>'.$this->xmlEscape($site['username'] ?? '').'</string></value></param>
    <param><value><string>'.$this->xmlEscape($site['password'] ?? '').'</string></value></param>
    <param><value>
      <struct>
        <member><name>post_type</name><value><string>post</string></value></member>
        <member><name>post_status</name><value><string>publish</string></value></member>
        <member><name>number</name><value><int>5</int></value></member>
        <member><name>s</name><value><string>'.$this->xmlEscape($search).'</string></value></member>
      </struct>
    </value></param>
    <param><value>
      <array><data>
        <value><string>post_name</string></value>
        <value><string>post_title</string></value>
        <value><string>link</string></value>
      </data></array>
    </value></param>
  </params>
</methodCall>';

        $body = $this->retry(
            fn () => $this->requestOrThrow($site['url'] ?? '', $xml, 15),
            'Cek duplikat di '.($site['url'] ?? '-'),
            2,
            2000
        );

        if ($body === null) {
            $this->logger->log('error', 'Gagal cek duplikat di '.($site['url'] ?? '-').', posting tetap dilanjutkan.');

            return null;
        }

        preg_match_all('/<name>post_name<\/name>\s*<value>\s*<string>(.*?)<\/string>\s*<\/value>/is', $body, $matches);

        foreach ($matches[1] ?? [] as $rawSlug) {
            $foundSlug = html_entity_decode(trim($rawSlug), ENT_QUOTES | ENT_XML1, 'UTF-8');

            if ($foundSlug === $slug || str_starts_with($foundSlug, $slug.'-')) {
                $this->logger->log('bot', 'Post dengan slug "'.$slug.'" sudah ada di '.($site['url'] ?? '-').' (ditemukan: "'.$foundSlug.'"). Skip.');

                return $foundSlug;
            }
        }

        return null;
    }

    public function uploadMedia(array $site, array $media): ?array
    {
        $xml = '<?xml version="1.0"?>
<methodCall>
  <methodName>wp.uploadFile</methodName>
  <params>
    <param><value><int>1</int></value></param>
    <param><value><string>'.$this->xmlEscape($site['username'] ?? '').'</string></value></param>
    <param><value><string>'.$this->xmlEscape($site['password'] ?? '').'</string></value></param>
    <param><value>
      <struct>
        <member><name>name</name><value><string>'.$this->xmlEscape($media['filename'] ?? 'wa_attachment.jpg').'</string></value></member>
        <member><name>type</name><value><string>'.$this->xmlEscape($media['mimetype'] ?? 'image/jpeg').'</string></value></member>
        <member><name>bits</name><value><base64>'.($media['data'] ?? '').'</base64></value></member>
        <member><name>overwrite</name><value><boolean>1</boolean></value></member>
      </struct>
    </value></param>
  </params>
</methodCall>';

        $body = $this->request($site['url'] ?? '', $xml, 45);

        if ($body === null) {
            return null;
        }

        $id = null;
        $url = null;

        if (preg_match('/<name>id<\/name>\s*<value>\s*(?:<string>|<int>)?(\d+)(?:<\/string>|<\/int>)?\s*<\/value>/is', $body, $match)) {
            $id = (int) $match[1];
        }

        if (preg_match('/<name>url<\/name>\s*<value>\s*<string>(https?:\/\/[^<]+)<\/string>\s*<\/value>/is', $body, $match)) {
            $url = html_entity_decode($match[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
        }

        if (! $id || ! $url) {
            $this->logger->log('error', 'Media upload response gagal diparse untuk '.($site['url'] ?? '-'));

            return null;
        }

        return ['id' => $id, 'url' => $url];
    }

    public function setMediaCaption(array $site, int $mediaId, string $caption): bool
    {
        $caption = trim(str_replace('*', '', $caption));

        if ($mediaId <= 0 || $caption === '') {
            return true;
        }

        $xml = '<?xml version="1.0"?>
<methodCall>
  <methodName>wp.editPost</methodName>
  <params>
    <param><value><int>1</int></value></param>
    <param><value><string>'.$this->xmlEscape($site['username'] ?? '').'</string></value></param>
    <param><value><string>'.$this->xmlEscape($site['password'] ?? '').'</string></value></param>
    <param><value><int>'.$mediaId.'</int></value></param>
    <param><value>
      <struct>
        <member><name>post_excerpt</name><value><string>'.$this->xmlEscape($caption).'</string></value></member>
        <member><name>post_content</name><value><string>'.$this->xmlEscape($caption).'</string></value></member>
      </struct>
    </value></param>
  </params>
</methodCall>';

        return $this->request($site['url'] ?? '', $xml, 20) !== null;
    }

    public function createPost(array $site, string $title, string $contentHtml, string $slug, string $category, array $tags, int $thumbnailId, CarbonInterface $publishDate): ?string
    {
        $tagsXml = collect($tags)
            ->map(fn ($tag) => '<value><string>'.$this->xmlEscape($tag).'</string></value>')
            ->implode('');

        $xml = '<?xml version="1.0"?>
<methodCall>
  <methodName>wp.newPost</methodName>
  <params>
    <param><value><int>1</int></value></param>
    <param><value><string>'.$this->xmlEscape($site['username'] ?? '').'</string></value></param>
    <param><value><string>'.$this->xmlEscape($site['password'] ?? '').'</string></value></param>
    <param><value>
      <struct>
        <member><name>post_type</name><value><string>post</string></value></member>
        <member><name>post_status</name><value><string>publish</string></value></member>
        <member><name>post_title</name><value><string>'.$this->xmlEscape($title).'</string></value></member>
        <member><name>post_content</name><value><string><![CDATA['.$this->cdata($contentHtml).']]></string></value></member>
        <member><name>post_name</name><value><string>'.$this->xmlEscape($slug).'</string></value></member>
        <member><name>post_thumbnail</name><value><int>'.$thumbnailId.'</int></value></member>
        <member><name>post_date</name><value><dateTime.iso8601>'.$publishDate->format('Ymd\TH:i:s').'</dateTime.iso8601></value></member>
        <member><name>terms_names</name><value>
          <struct>
            <member><name>category</name><value><array><data><value><string>'.$this->xmlEscape($category).'</string></value></data></array></value></member>
            <member><name>post_tag</name><value><array><data>'.$tagsXml.'</data></array></value></member>
          </struct>
        </value></member>
      </struct>
    </value></param>
  </params>
</methodCall>';

        $body = $this->request($site['url'] ?? '', $xml, 45);

        if ($body === null) {
            return null;
        }

        if (preg_match('/<value>\s*(?:<int>|<string>)?\s*(\d+)\s*(?:<\/int>|<\/string>)?\s*<\/value>/i', $body, $match)) {
            return $match[1];
        }

        $this->logger->log('error', 'XML-RPC post creation response gagal parse ID untuk '.($site['url'] ?? '-'));

        return null;
    }

    public function getPostLink(array $site, string $postId, CarbonInterface $date, string $fallbackSlug): string
    {
        $xml = '<?xml version="1.0"?>
<methodCall>
  <methodName>wp.getPost</methodName>
  <params>
    <param><value><int>1</int></value></param>
    <param><value><string>'.$this->xmlEscape($site['username'] ?? '').'</string></value></param>
    <param><value><string>'.$this->xmlEscape($site['password'] ?? '').'</string></value></param>
    <param><value><string>'.$this->xmlEscape($postId).'</string></value></param>
  </params>
</methodCall>';

        $body = $this->request($site['url'] ?? '', $xml, 20);
        $baseUrl = $this->baseUrl($site['url'] ?? '');

        if ($body !== null && preg_match('/<name>post_name<\/name>\s*<value>\s*<string>(.*?)<\/string>\s*<\/value>/is', $body, $match)) {
            return $this->formatLink($baseUrl, html_entity_decode(trim($match[1]), ENT_QUOTES | ENT_XML1, 'UTF-8'), $date, $site['linkFormat'] ?? 'postname');
        }

        if ($body !== null && preg_match('/<name>link<\/name>\s*<value>\s*<string>(https?:\/\/[^<]+)<\/string>\s*<\/value>/is', $body, $match) && ! str_contains($match[1], '?p=')) {
            return html_entity_decode($match[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
        }

        return $this->formatLink($baseUrl, $fallbackSlug, $date, $site['linkFormat'] ?? 'postname');
    }

    public function formatLink(string $baseUrl, string $slug, CarbonInterface $date, string $linkFormat = 'postname'): string
    {
        if ($linkFormat === 'year_month_day') {
            return rtrim($baseUrl, '/').'/index.php/'.$date->format('Y/m/d').'/'.$slug.'/';
        }

        return rtrim($baseUrl, '/').'/'.$slug.'/';
    }

    private function requestOrThrow(string $url, string $xml, int $timeout): string
    {
        $body = $this->request($url, $xml, $timeout);

        if ($body === null) {
            throw new \RuntimeException('Request XML-RPC gagal untuk '.$url);
        }

        return $body;
    }

    private function request(string $url, string $xml, int $timeout): ?string
    {
        if ($url === '') {
            return null;
        }

        try {
            $response = Http::timeout($timeout)
                ->withHeaders(['Content-Type' => 'text/xml'])
                ->send('POST', $url, ['body' => $xml]);

            if (! $response->successful()) {
                $this->logger->log('error', "XML-RPC HTTP {$response->status()} dari {$url}");

                return null;
            }

            return $response->body();
        } catch (\Throwable $throwable) {
            $this->logger->log('error', "XML-RPC gagal untuk {$url}: {$throwable->getMessage()}");

            return null;
        }
    }

    private function xmlEscape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function cdata(string $value): string
    {
        return str_replace(']]>', ']]]]><![CDATA[>', $value);
    }

    private function baseUrl(string $xmlRpcUrl): string
    {
        return preg_replace('#/xmlrpc\.php$#', '', $xmlRpcUrl) ?: $xmlRpcUrl;
    }
}
