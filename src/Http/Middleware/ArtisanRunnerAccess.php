<?php

declare(strict_types=1);

namespace Xee25\ArtisanRunner\Http\Middleware;

use Xee25\ArtisanRunner\ArtisanRunner;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Runs after the configured middleware has authenticated the user.
class ArtisanRunnerAccess
{
    public function __construct(private readonly ArtisanRunner $runner)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->runner->allows(ArtisanRunner::GATE), 403);

        $response = $next($request);

        // Command output is on these pages; keep it out of shared and back-button caches.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
