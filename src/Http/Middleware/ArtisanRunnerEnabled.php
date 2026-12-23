<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// An environment that has not opted in answers 404, rather than admitting the page is there.
class ArtisanRunnerEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('artisan-runner.enabled') === true, 404);

        $response = $next($request);

        // The pages submit commands: never frameable.
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
