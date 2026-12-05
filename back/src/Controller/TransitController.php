<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Transit\JourneyQuery;
use App\Model\Transit\JourneyService;
use App\Model\Transit\TransitService;

final class TransitController extends Controller
{
    public function __construct(private readonly TransitService $transit, private readonly JourneyService $journeys)
    {
    }

    public function findNearEvent(Request $request): Response
    {
        $id = $this->idParam($request, 'Event not found');

        return $this->ok($this->transit->nearEvent($id))->withHeader('Cache-Control', CacheControl::REFERENCE_DATA);
    }

    public function findJourney(Request $request): Response
    {
        $id = $this->idParam($request, 'Event not found');

        return $this->ok($this->journeys->toEvent($id, JourneyQuery::fromQuery($request->query())))
            ->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
