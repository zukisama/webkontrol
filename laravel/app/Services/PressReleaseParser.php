<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Str;

class PressReleaseParser
{
    private const MONTHS = [
        'januari' => 1,
        'februari' => 2,
        'maret' => 3,
        'april' => 4,
        'mei' => 5,
        'juni' => 6,
        'juli' => 7,
        'agustus' => 8,
        'september' => 9,
        'oktober' => 10,
        'november' => 11,
        'desember' => 12,
    ];

    public function parse(string $messageText): array
    {
        $cleanText = trim($messageText);
        $cutIndex = $this->firstMatchOffset($cleanText, '/(?:Narahubung|Narahubung:|Sekilas Tentang|Serta Dukung Program|Contact Person:)/i');

        if ($cutIndex !== null) {
            $cleanText = trim(substr($cleanText, 0, $cutIndex));
        }

        $title = '';
        $contentBody = '';

        if (preg_match('/\*([^*]{10,300})\*/u', $cleanText, $match, PREG_OFFSET_CAPTURE)) {
            $title = trim(rtrim($match[1][0], '.'));
            $titleEnd = $match[0][1] + strlen($match[0][0]);
            $contentBody = trim(substr($cleanText, $titleEnd));
        } else {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $cleanText) ?: [])));
            $filtered = array_values(array_filter($lines, fn ($line) => ! $this->isHeaderLine($line)));

            if ($filtered) {
                $title = trim(rtrim(str_replace('*', '', $filtered[0]), '.'));
                $contentBody = trim(implode("\n", array_slice($filtered, 1)));
            } elseif ($lines) {
                $title = trim(rtrim(str_replace('*', '', $lines[0]), '.'));
                $contentBody = trim(implode("\n", array_slice($lines, 1)));
            } else {
                $title = 'Press Release Auto-Post';
                $contentBody = $cleanText;
            }
        }

        if ($title === '' || strlen($title) < 5) {
            $title = 'Press Release Auto-Post';
        }

        return [
            'title' => $title,
            'contentBody' => $contentBody,
            'slug' => $this->slug($title),
            'releaseDate' => $this->parseIndonesianDate($messageText),
            'tags' => $this->extractTags($title),
        ];
    }

    public function parseIndonesianDate(string $bodyText): Carbon
    {
        $now = now(config('app.timezone'));

        if (preg_match('/(?:[A-Za-z\x{00C0}-\x{017F}\s]+,\s*)?(\d{1,2})\s+(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+(\d{4})/iu', $bodyText, $match)) {
            $month = self::MONTHS[strtolower($match[2])] ?? null;

            if ($month) {
                return Carbon::create((int) $match[3], $month, (int) $match[1], $now->hour, $now->minute, $now->second, config('app.timezone'));
            }
        }

        return $now;
    }

    public function slug(string $title): string
    {
        return Str::slug($title) ?: 'press-release-auto-post';
    }

    public function extractTags(string $title): array
    {
        $fixedTags = ['PLN', 'PLN UID Jakarta Raya'];

        if (trim($title) === '') {
            return $fixedTags;
        }

        $stopwords = array_flip([
            'dalam', 'untuk', 'dengan', 'adalah', 'bahwa', 'yaitu', 'yakni',
            'antara', 'tentang', 'seperti', 'melalui', 'secara', 'terhadap',
            'karena', 'sehingga', 'melakukan', 'tersebut', 'kembali', 'menjadi',
            'kepada', 'berada', 'selama', 'yang', 'dan', 'atau', 'pada', 'dari',
            'ini', 'itu', 'atas', 'raih', 'dapat', 'jadi', 'akan', 'telah', 'untuknya',
            'terbaik', 'award', 'tahun',
        ]);

        $cleanTitle = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-zA-Z0-9\s]/', ' ', $title)));
        $words = array_values(array_filter(explode(' ', $cleanTitle)));
        $dynamicTags = [];

        for ($i = 0; $i < count($words) - 1 && count($dynamicTags) < 4; $i++) {
            $a = $words[$i];
            $b = $words[$i + 1];

            if (strlen($a) > 3 && strlen($b) > 3 && ! isset($stopwords[strtolower($a)]) && ! isset($stopwords[strtolower($b)])) {
                $dynamicTags[] = "{$a} {$b}";
            }
        }

        foreach ($words as $word) {
            if (count($dynamicTags) >= 6) {
                break;
            }

            if (strlen($word) > 3 && ! isset($stopwords[strtolower($word)])) {
                $dynamicTags[] = $word;
            }
        }

        return array_values(array_unique(array_merge($fixedTags, $dynamicTags)));
    }

    public function formatWaFormatting(string $text): string
    {
        $safe = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safe = preg_replace('/\*+(.*?)\*+/s', '<b>$1</b>', $safe);
        $safe = preg_replace('/_+(.*?)_+/s', '<i>$1</i>', $safe);
        $safe = preg_replace('/~+(.*?)~+/s', '<del>$1</del>', $safe);
        $safe = preg_replace('/`{3}([\s\S]*?)`{3}/s', '<code>$1</code>', $safe);

        return str_replace("\n", '<br>', $safe);
    }

    public function convertParagraphsToHtml(string $contentBody, string $embedHtml = ''): string
    {
        $paragraphs = array_values(array_filter(array_map('trim', preg_split("/\n\s*\n/u", $contentBody) ?: [])));
        $formatted = [];

        foreach ($paragraphs as $index => $paragraph) {
            $paragraphHtml = $index === 0
                ? $this->formatFirstParagraph($paragraph)
                : $this->formatWaFormatting($paragraph);

            $formatted[] = '<p>'.$paragraphHtml.'</p>';
        }

        if ($embedHtml !== '' && $formatted) {
            array_splice($formatted, (int) floor(count($formatted) / 2), 0, [$embedHtml]);
        }

        return '<div style="font-size: 14px; line-height: 1.6;">'.implode("\n", $formatted).'</div>';
    }

    private function formatFirstParagraph(string $paragraphText): string
    {
        $patterns = [
            '/^([A-Za-z\x{00C0}-\x{017F} .\'-]+\s*\(\s*\d{1,2}\/\d{1,2}(?:\/\d{2,4})?\s*\))\s*([-:\x{2013}\x{2014}]?)\s*(.*)$/iu',
            '/^([A-Za-z\x{00C0}-\x{017F} .\'-]+,\s*\d{1,2}\/\d{1,2}(?:\/\d{2,4})?)\s*([-:\x{2013}\x{2014}]?)\s*(.*)$/iu',
            '/^([A-Za-z\x{00C0}-\x{017F} .\'-]+,\s*\d{1,2}\s+(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4})\s*([-:\x{2013}\x{2014}]?)\s*(.*)$/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, trim($paragraphText), $match)) {
                $header = trim($match[1]);
                $separator = ($match[2] ?? '') !== '' ? ' '.$match[2] : '';
                $rest = trim($match[3] ?? '');

                return '<strong>'.htmlspecialchars($header, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</strong>'.
                    htmlspecialchars($separator, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').
                    ($rest !== '' ? ' '.$this->formatWaFormatting($rest) : '');
            }
        }

        return $this->formatWaFormatting($paragraphText);
    }

    private function firstMatchOffset(string $text, string $pattern): ?int
    {
        if (preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
            return $match[0][1];
        }

        return null;
    }

    private function isHeaderLine(string $line): bool
    {
        return preg_match('/^(?:draft\s+)?(?:siaran\s+pers|press\s+release|info\s+pers)\b/i', $line)
            || preg_match('/^(?:no\.?|nomor)\b.*\/\d{4}/i', $line)
            || preg_match('/\b\d+[\w.-]*\/[A-Za-z\d._\/-]+\/\d{4}\b/', $line)
            || preg_match('/^PLN\s+UID\b/i', $line);
    }
}
