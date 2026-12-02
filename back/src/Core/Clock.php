<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

interface Clock
{
    public function now(): DateTimeImmutable;
}
