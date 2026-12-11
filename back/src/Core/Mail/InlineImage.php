<?php
declare(strict_types=1);

namespace App\Core\Mail;

use InvalidArgumentException;

/** Image jointe au mail et affichee dans son HTML par <img src="cid:{name}">. */
final readonly class InlineImage
{
    private const NAME_PATTERN = '/^[a-z0-9][a-z0-9.-]{0,63}$/D';

    private const CONTENT_TYPES = ['image/png', 'image/jpeg', 'image/gif'];

    public function __construct(
        public string $name,
        public string $bytes,
        public string $contentType = 'image/png',
    ) {
        if (preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw new InvalidArgumentException("Invalid inline image name '$name'");
        }
        if (!in_array($contentType, self::CONTENT_TYPES, true)) {
            throw new InvalidArgumentException("Unsupported inline image type '$contentType'");
        }
        if ($bytes === '') {
            throw new InvalidArgumentException('Empty inline image');
        }
    }
}
