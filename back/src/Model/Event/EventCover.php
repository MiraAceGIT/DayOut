<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Core\Validation\ValidationException;
use RuntimeException;

/**
 * Images de couverture envoyees par les createurs, servies par public/.
 * Le type est lu dans le contenu (jamais le nom ni l'en-tete), puis l'image est re-encodee en WebP sous un nom aleatoire :
 * les metadonnees (EXIF, position GPS) et tout contenu cache dans le fichier disparaissent.
 */
final class EventCover
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Cote maximale en pixels : borne la memoire du decodage. */
    public const MAX_SIDE = 4000;

    /** Content-Type acceptes a l'envoi (le contenu est verifie quand meme). */
    public const MEDIA_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const URL_PREFIX = '/uploads/events/';

    private const IMAGE_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(private readonly string $dir = APP_ROOT . '/public/uploads/events')
    {
    }

    /** @return string chemin public (URL_PREFIX + nom) */
    public function store(string $bytes): string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::field('cover', 'Must be at most 2 MB');
        }
        $size = $bytes === '' ? false : getimagesizefromstring($bytes);
        if ($size === false || !in_array($size[2], self::IMAGE_TYPES, true)) {
            throw ValidationException::field('cover', 'Must be a JPEG, PNG or WebP image');
        }
        if ($size[0] > self::MAX_SIDE || $size[1] > self::MAX_SIDE) {
            throw ValidationException::field('cover', 'Must be at most ' . self::MAX_SIDE . ' pixels wide and high');
        }
        $image = @imagecreatefromstring($bytes) ?: throw ValidationException::field('cover', 'Must be a JPEG, PNG or WebP image');
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);

        $name = bin2hex(random_bytes(16)) . '.webp';
        if ((!is_dir($this->dir) && !mkdir($this->dir, 0755, true)) || !imagewebp($image, "$this->dir/$name", 85)) {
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
