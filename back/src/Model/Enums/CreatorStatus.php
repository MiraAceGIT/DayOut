<?php
declare(strict_types=1);

namespace App\Model\Enums;

enum CreatorStatus: string
{
    case None = 'none';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
