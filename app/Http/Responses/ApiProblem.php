<?php

namespace App\Http\Responses;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** An API error with its own stable code (ApiError renders it): `throw new ApiProblem(409, 'request_in_progress', '…')`. */
final class ApiProblem extends HttpException
{
    /** @param  array<string, string>  $headers */
    public function __construct(int $status, public readonly string $errorCode, string $message, array $headers = [])
    {
        parent::__construct($status, $message, null, $headers);
    }
}
