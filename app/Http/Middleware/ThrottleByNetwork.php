<?php

namespace App\Http\Middleware;

use App\Support\ClientNetwork;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel's `throttle`, with one change: a visitor who is not signed in is counted by network (App\Support\ClientNetwork),
 * not by one IPv6 address out of the 2^64 a home connection has. Named limiters build their own key and use the same class.
 */
class ThrottleByNetwork extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        if ($request->user() || ! $route = $request->route()) {
            return parent::resolveRequestSignature($request);
        }

        return sha1($route->getDomain().'|'.ClientNetwork::key($request->ip()));
    }
}
