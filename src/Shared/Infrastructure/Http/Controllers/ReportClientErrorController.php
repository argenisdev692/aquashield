<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Log;
use Shared\Application\DTOs\ClientErrorReportData;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Writes a browser failure to the application log, so an intermittent error in
 * production leaves a trace. Nothing identifies the user. The `request_id` the
 * log context adds is this report's own, not that of the request that failed.
 */
final class ReportClientErrorController
{
    public function __construct(private readonly Router $router) {}

    public function __invoke(ClientErrorReportData $report): Response
    {
        Log::warning('client.error', [
            'kind' => $report->kind->value,
            'name' => $report->name,
            'route' => $this->routePattern($report->path),
            'info' => $report->info,
            'source' => $report->source,
        ]);

        return response()->noContent();
    }

    /**
     * The route's pattern, never the path: a path carries record ids and, on
     * some screens, tokens.
     */
    private function routePattern(string $path): string
    {
        try {
            return $this->router->getRoutes()->match(Request::create($path))->uri();
        } catch (HttpExceptionInterface) {
            return 'unmatched';
        }
    }
}
