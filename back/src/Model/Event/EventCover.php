<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\ValidationException;
use RuntimeException;

/**
 * Images de couverture envoyees par les createurs, servies telles quelles par public/.
 * Le type est lu dans le contenu (jamais le nom ni l'en-tete) et le nom est aleatoire : rien d'executable.
 */
final class EventCover
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public const URL_PREFIX = '/uploads/events/';

    private const EXTENSIONS = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    public function __construct(private readonly string $dir = APP_ROOT . '/public/uploads/events')
    {
    }

    /** @return string chemin public (URL_PREFIX + nom) */
    public function store(string $bytes): string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::field('cover', 'Must be at most 2 MB');
        }
        $type = $bytes === '' ? false : (getimagesizefromstring($bytes)[2] ?? false);
        $extension = self::EXTENSIONS[$type] ?? throw ValidationException::field('cover', 'Must be a JPEG, PNG or WebP image');

        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        if ((!is_dir($this->dir) && !mkdir($this->dir, 0755, true)) || file_put_contents("$this->dir/$name", $bytes) === false) {
            throw new RuntimeException('Cover image could not be saved');
        }
        return self::URL_PREFIX . $name;
    }

    /** Supprime une image envoyee ici (une URL externe est ignoree). */
    public function delete(?string $url): void
    {
        if ($url !== null && preg_match('#^' . preg_quote(self::URL_PREFIX, '#') . '([0-9a-f]{32}\.(?:jpg|png|webp))$#D', $url, $m) === 1) {
            @unlink("$this->dir/$m[1]");
        }
    }
}
