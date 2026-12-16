<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\Controller;
use App\Core\Http\CacheControl;
use App\Core\Request;
use App\Core\Response;
use App\Model\Weather\WeatherService;

final class WeatherController extends Controller
{
    public function __construct(private readonly WeatherService $weather)
    {
    }

    public function findForEvent(Request $request): Response
    {
        $id = $this->idParam($request, 'Event not found');

        return $this->ok($this->weather->forEvent($id))->withHeader('Cache-Control', CacheControl::NO_STORE);
    }
}
