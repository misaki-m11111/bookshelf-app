<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    protected function shouldReturnJson($request, Throwable $e): bool
    {
        return $this->isBookApiRequest($request) || parent::shouldReturnJson($request, $e);
    }

    protected function prepareJsonResponse($request, Throwable $e): JsonResponse
    {
        if (! $this->isBookApiRequest($request)) {
            return parent::prepareJsonResponse($request, $e);
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return response()->json([
            'message' => Response::$statusTexts[$status] ?? 'Server Error',
        ], $status, $headers);
    }

    private function isBookApiRequest(Request $request): bool
    {
        return $request->is('api/v1/books')
            || ($request->is('api/v1/books/*') && $request->segment(5) === null);
    }
}
