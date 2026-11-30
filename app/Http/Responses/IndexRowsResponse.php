<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;

/**
 * The next batch of rows for an infinite-scroll index table.
 *
 *   if ($request->expectsJson()) {
 *       return new IndexRowsResponse($patients, 'patients.partials.rows');
 *   }
 *
 * Shape: { "html": "<tr>…</tr>…", "next": "/patients?page=3" | null }
 * Uses page numbers, not cursors: a cursor encodes the last row's sort values
 * (e.g. a patient's last name), which would put PHI into request URLs.
 */
final class IndexRowsResponse implements Responsable
{
    public function __construct(
        private readonly Paginator $rows,
        private readonly string $view,
        private readonly array $data = [],
    ) {}

    public function toResponse($request): JsonResponse
    {
        return response()->json([
            'html' => view($this->view, ['rows' => $this->rows, ...$this->data])->render(),
            'next' => $this->rows->nextPageUrl(),
        ])->header('Cache-Control', 'no-store');
    }
}
