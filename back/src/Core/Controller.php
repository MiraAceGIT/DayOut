<?php
declare(strict_types=1);

namespace App\Core;

use App\Core\Http\RequireAuth;

abstract class Controller
{
    protected function ok(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function noContent(): Response
    {
        return Response::noContent();
    }

    protected function validate(Request $request, array $rules): array
    {
        return Validator::check($request->json(), $rules);
    }

    protected function validateQuery(Request $request, array $rules): array
    {
        return Validator::check($request->query(), $rules);
    }

    protected function idParam(Request $request, string $notFoundMessage, string $name = 'id'): string
    {
        $raw = $request->param($name);
        // UUID format: 8-4-4-4-12 hex characters
        if ($raw === null || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $raw) !== 1) {
            throw HttpException::notFound($notFoundMessage);
        }
        return $raw;
    }

    protected function userId(Request $request): string
    {
        $userId = $request->attribute(RequireAuth::USER_ID);
        return is_string($userId) ? $userId : throw HttpException::unauthorized();
    }
}
