<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\Event\PaidEventClickService;

final class PaidEventClickController extends Controller
{
    public function __construct(private readonly PaidEventClickService $ticketClicks)
    {
    }

    public function record(Request $request): Response
    {
        $eventId = $this->idParam($request, 'Event not found');
        $stats = $this->ticketClicks->recordClick($eventId, $this->userId($request));

        return $this->ok($stats, 201);
    }
}
