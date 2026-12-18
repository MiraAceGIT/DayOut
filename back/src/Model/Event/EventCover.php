<?php
declare(strict_types=1);

namespace App\Model\Event;

use App\Model\Common\UploadedImage;

/** Images de couverture envoyees par les createurs. */
final class EventCover extends UploadedImage
{
    public const URL_PREFIX = '/uploads/events/';

    public function __construct(string $dir = APP_ROOT . '/public/uploads/events')
    {
        parent::__construct($dir, self::URL_PREFIX, 'cover');
    }
}
