<?php
declare(strict_types=1);

namespace App\Core\Mail;

use InvalidArgumentException;

/**
 * Un mail : toujours une version texte (lue par tous les clients et par les filtres anti-spam),
 * plus, au besoin, une version HTML et les images qu'elle affiche.
 */
final readonly class MailMessage
{
    /** @param list<InlineImage> $images */
    public function __construct(
        public string $to,
        public string $subject,
        public string $text,
        public ?string $html = null,
        public array $images = [],
    ) {
        if (preg_match('/[\r\n]/', $subject) === 1) {
            throw new InvalidArgumentException('A mail subject is a single line');
        }
        if ($images !== [] && $html === null) {
            throw new InvalidArgumentException('Inline images need an HTML body');
        }
        foreach ($images as $image) {
            if (!str_contains((string) $html, "cid:{$image->name}")) {
                throw new InvalidArgumentException("Inline image '{$image->name}' is not used by the HTML body");
            }
        }
    }
}
