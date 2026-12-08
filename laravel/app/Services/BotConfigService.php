<?php

namespace App\Services;

use RuntimeException;

class BotConfigService
{
    public function path(): string
    {
        return base_path('../config.json');
    }

    public function read(): array
    {
        $path = $this->path();

        if (! file_exists($path)) {
            return $this->defaults();
        }

        $config = json_decode(file_get_contents($path), true);

        if (! is_array($config)) {
            return $this->defaults();
        }

        return array_replace_recursive($this->defaults(), $config);
    }

    public function write(array $config): void
    {
        $payload = json_encode(array_replace_recursive($this->defaults(), $config), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($payload === false || file_put_contents($this->path(), $payload) === false) {
            throw new RuntimeException('Gagal menyimpan config.json');
        }
    }

    public function activeWebsites(): array
    {
        return array_values(array_filter($this->read()['websites'] ?? [], fn ($site) => ! empty($site['active'])));
    }

    public function defaults(): array
    {
        return [
            'botActive' => true,
            'defaultAuthor' => 'Kurnia',
            'notificationNumber' => '',
            'notificationTarget' => 'source_group',
            'notificationGroupJid' => '',
            'notificationGroupName' => '',
            'monitoredGroups' => [],
            'websites' => [],
        ];
    }
}
