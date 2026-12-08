<?php

namespace App\Services;

use App\Models\GoogleSheetSubmission;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

class GoogleSheetService
{
    private const FORM_URL = 'https://docs.google.com/forms/d/e/1FAIpQLScwyGGUm1i-35Os6BMqYiTTPqxY6UtY3dLrpaWJUk8sY-PqYA/formResponse';

    public function __construct(private readonly BotLogger $logger)
    {
    }

    public function wasSubmitted(string $link): bool
    {
        return GoogleSheetSubmission::where('link', $link)->exists();
    }

    public function submit(string $author, CarbonInterface $date, string $title, string $link): bool
    {
        if ($this->wasSubmitted($link)) {
            $this->logger->log('bot', 'SKIP Google Sheet - link sudah pernah dikirim: '.$link);

            return false;
        }

        try {
            $response = Http::asForm()->timeout(20)->post(self::FORM_URL, [
                'entry.609826128' => $author,
                'entry.726004286' => $date->format('Y-m-d'),
                'entry.959984559' => $title,
                'entry.393130259' => $link,
            ]);

            if (! $response->successful()) {
                $this->logger->log('error', "Google Sheet HTTP {$response->status()} untuk {$link}");

                return false;
            }

            GoogleSheetSubmission::create([
                'link' => $link,
                'title' => $title,
                'release_date' => $date->toDateString(),
                'author' => $author,
                'submitted_at' => now(),
            ]);

            return true;
        } catch (\Throwable $throwable) {
            $this->logger->log('error', "Google Sheet submission gagal untuk {$link}: {$throwable->getMessage()}");

            return false;
        }
    }
}
