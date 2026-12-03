<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreClientErrorRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Sink for browser failures. The text is untrusted: it is flattened to one line
 * (no forged log entries) and e-mail addresses and long digit runs are masked.
 */
final readonly class ClientErrorController
{
    public function __invoke(StoreClientErrorRequest $request): Response
    {
        Log::warning('client.error', [
            'kind' => $request->string('kind')->value(),
            'message' => $this->clean($request->string('message')->value()),
            'path' => $this->clean(strtok($request->string('path')->value(), '?') ?: ''),
            'status' => $request->filled('status') ? $request->integer('status') : null,
            'failed_request_id' => $request->input('request_id'),
            'user_id' => $request->user()?->getAuthIdentifier(),
        ]);

        return response()->noContent();
    }

    private function clean(string $value): string
    {
        return (string) preg_replace(
            ['/\p{C}+/u', '/[^\s@\/]+@[^\s@\/]+\.[^\s@\/]+/', '/\+?\d[\d\s().-]{7,}\d/'],
            [' ', '[email]', '[number]'],
            $value,
        );
    }
}
