<?php
declare(strict_types=1);

namespace App\Core\Http;

final class CacheControl
{
    public const REFERENCE_DATA = 'public, max-age=3600';

    public const NO_STORE = 'no-store';
}
