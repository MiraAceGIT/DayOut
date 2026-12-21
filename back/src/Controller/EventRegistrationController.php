<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\EventRegistration\EventRegistrationService;

final class EventRegistrationController extends Controller
{
    public function __construct(private readonly EventRegistrationService $registrations)
    {
    }

    public function register(Request $request): Response
    {
        return $this->ok($this->registrations->register($this->eventId($request), $this->userId($request)), 201);
    }

    public function findMine(Request $request): Response
    {
        return $this->ok($this->registrations->findMine($this->eventId($request), $this->userId($request)))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    public function unregister(Request $request): Response
    {
        $this->registrations->unregister($this->eventId($request), $this->userId($request));

        return $this->noContent();
    }

    public function findUpcoming(Request $request): Response
    {
        return $this->ok(['items' => $this->registrations->findUpcoming($this->userId($request))])
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    public function findForEvent(Request $request): Response
    {
        return $this->ok($this->registrations->findForEvent($this->eventId($request), $this->userId($request)))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }

    private function eventId(Request $request): string
    {
        return $this->idParam($request, 'Event not found');
    }
}
