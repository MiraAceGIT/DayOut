<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\EventRegistration\Reliability\ReliabilityService;

/** Niveau de fiabilite du compte connecte (D14), recalcule a chaque lecture. */
final class ReliabilityController extends Controller
{
    public function __construct(private readonly ReliabilityService $reliability)
    {
    }

    public function findMine(Request $request): Response
    {
        return $this->ok($this->reliability->refresh($this->userId($request)))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
