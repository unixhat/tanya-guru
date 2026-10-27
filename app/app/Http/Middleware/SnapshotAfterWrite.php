<?php

namespace App\Http\Middleware;

use App\Services\DatabaseSnapshotService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SnapshotAfterWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && $response->getStatusCode() < 400 && $request->user()) {
            app(DatabaseSnapshotService::class)->capture();
        }
        return $response;
    }
}
