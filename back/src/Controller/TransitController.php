<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Transit\TransitService;

final class TransitController extends Controller
{
    public function __construct(private readonly TransitService $transit)
    {
    }

    public function findNearEvent(Request $request): Response
    {
        $id = $this->idParam($request, 'Event not found');

        return $this->ok($this->transit->nearEvent($id))->withHeader('Cache-Control', CacheControl::REFERENCE_DATA);
    }
}
