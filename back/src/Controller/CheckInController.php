<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Model\EventRegistration\Attendance\CheckInCreateDto;
use App\Model\EventRegistration\Attendance\CheckInService;

final class CheckInController extends Controller
{
    public function __construct(private readonly CheckInService $checkIns)
    {
    }

    public function create(Request $request): Response
    {
        $eventId = $this->idParam($request, 'Event not found');
        $dto = CheckInCreateDto::fromArray($request->json());

        return $this->ok($this->checkIns->checkIn($eventId, $dto, $this->userId($request)), 201);
    }
}
