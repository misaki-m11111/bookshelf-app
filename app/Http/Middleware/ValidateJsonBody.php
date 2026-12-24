<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

class ValidateJsonBody
{
    public function handle(Request $request, Closure $next): Response
    {
        $contentType = strtolower(trim(explode(';', $request->header('Content-Type', ''), 2)[0]));

        if (! preg_match('~\Aapplication/(?:json|[a-z0-9!#$&^_.+-]+\+json)\z~', $contentType)) {
            abort(415);
        }

        try {
            json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }

        return $next($request);
    }
}
