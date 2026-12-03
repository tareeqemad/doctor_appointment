<?php

namespace App\Http\Responses;

use App\Services\Pulse\ToolDenied;
use App\Support\Database\DatabaseRefusal;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The one shape every error of the API has, whatever went wrong:
 *
 *     {"error": {"code": "not_available", "message": "That time is no longer free.", "details": {...}, "request_id": "..."}}
 *
 * `code` is stable and meant for the client to branch on; `message` is for a person (or Pulse's
 * model) to read; `details` holds the per-field messages of invalid arguments. Nothing internal
 * (exception class, file, SQL) ever leaves: a server error is just "server_error" and its request id.
 */
final class ApiError
{
    /** HTTP status => code, for errors raised as plain HTTP exceptions (abort()). */
    private const CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        422 => 'unprocessable',
        429 => 'rate_limited',
    ];

    public static function response(Throwable $error, Request $request): JsonResponse
    {
        $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];

        return new JsonResponse(['error' => self::payload($error, $request)], self::status($error), $headers);
    }

    public static function status(Throwable $error): int
    {
        return match (true) {
            $error instanceof ToolDenied, $error instanceof ValidationException => 422,
            $error instanceof ModelNotFoundException => 404,
            DatabaseRefusal::from($error) !== null => 409,
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            default => 500,
        };
    }

    /** @return array{code: string, message: string, details?: array<string, list<string>>, request_id: ?string} */
    public static function payload(Throwable $error, Request $request): array
    {
        $status = self::status($error);

        return array_filter([
            'code' => match (true) {
                $error instanceof ApiProblem => $error->errorCode,
                $error instanceof ToolDenied => $error->reason,
                $error instanceof ValidationException => 'invalid_arguments',
                $status >= 500 => 'server_error',
                default => self::CODES[$status] ?? 'error',
            },
            'message' => match (true) {
                $error instanceof ValidationException => collect($error->errors())->flatten()->first(),
                $error instanceof ModelNotFoundException => 'Not found.',
                DatabaseRefusal::from($error) !== null => DatabaseRefusal::from($error)->message,
                $status >= 500 => 'Something went wrong on our side. Apologise and offer a callback (handoff, reason tool_error).',
                default => $error->getMessage() ?: (self::CODES[$status] ?? 'Error'),
            },
            'details' => $error instanceof ValidationException ? $error->errors() : null,
            'request_id' => $request->attributes->get('request_id'),
        ], fn ($value) => $value !== null);
    }
}
