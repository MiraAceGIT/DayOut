<?php
declare(strict_types=1);

namespace App\Core\Cache;

use App\Core\Clock;
use App\Core\Log\Log;

/** Repertoire vide : cache desactive. */
final class FileCache
{
    public function __construct(private readonly string $directory, private readonly Clock $clock)
    {
    }

    public function get(string $key): mixed
    {
        if ($this->directory === '') {
            return null;
        }
        $raw = @file_get_contents($this->path($key));
        if ($raw === false) {
            return null;
        }
        $entry = json_decode($raw, true);
        if (!is_array($entry) || !is_int($entry['expiresAt'] ?? null) || $entry['expiresAt'] <= $this->clock->now()->getTimestamp()) {
            return null;
        }
        return $entry['value'] ?? null;
    }

    public function set(string $key, mixed $value, int $ttlSeconds): void
    {
        if ($this->directory === '') {
            return;
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            Log::warning('Cache directory not writable', ['directory' => $this->directory]);
            return;
        }
        $entry = ['expiresAt' => $this->clock->now()->getTimestamp() + $ttlSeconds, 'value' => $value];
        $path = $this->path($key);
        // Ecriture puis rename : une lecture concurrente ne voit jamais un fichier a moitie ecrit.
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($entry, JSON_THROW_ON_ERROR)) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            Log::warning('Cache entry not written', ['directory' => $this->directory]);
        }
    }

    private function path(string $key): string
    {
        return $this->directory . '/' . hash('sha256', $key) . '.json';
    }
}
