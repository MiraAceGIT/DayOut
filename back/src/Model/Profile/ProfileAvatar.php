<?php
declare(strict_types=1);

namespace App\Model\Profile;

use App\Model\Common\UploadedImage;

final class ProfileAvatar extends UploadedImage
{
    public const URL_PREFIX = '/uploads/avatars/';

    public function __construct(string $dir = APP_ROOT . '/public/uploads/avatars')
    {
        parent::__construct($dir, self::URL_PREFIX, 'avatar');
    }
}
