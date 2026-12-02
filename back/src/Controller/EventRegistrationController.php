<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Services\EventRegistrationService;

final class EventRegistrationController extends Controller
{
    public function __construct(private readonly EventRegistrationService $registrations)
    {
    }

    public function findMany(Request $request): Response
    {
        $userId = $this->userId($request);
        $eventId = $this->idParam($request, 'Event not found');

        return $this->ok($this->registrations->findForEvent($eventId, $userId))->withHeader('Cache-Control', CacheControl::PRIVATE_DATA);
    }
}
