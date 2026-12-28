<?php

namespace App\Http\Middleware;

use App\Services\QuotaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckLinkQuota
{
    public function __construct(private readonly QuotaService $quotas) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()) {
            // Counted on every request: a cached answer would let a full account through (or keep a
            // freed one out) for minutes. The insert itself is checked again under a lock, see
            // QuotaService::createWithinLimits.
            if (! $this->quotas->checkUserLimits($request->user()->id)) {
                return response('Link quota exceeded.', Response::HTTP_TOO_MANY_REQUESTS);
            }
        } elseif (! $this->quotas->checkGuestLimits((string) $request->ip())) {
            return response('You have reached the guest link limit. Please try again later.', Response::HTTP_TOO_MANY_REQUESTS);
        }

        return $next($request);
    }
}
