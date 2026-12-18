<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Setiap request memiliki request ID (dipakai di envelope galat dan audit). */
class RequestId
{
    public function handle(Request $r, Closure $next)
    {
        $id = preg_match('/^[A-Za-z0-9\-]{8,64}$/', (string) $r->header('X-Request-Id')) ? $r->header('X-Request-Id') : (string) Str::uuid();
        app()->instance('request_id', $id);
        $res = $next($r);
        $res->headers->set('X-Request-Id', $id);
        return $res;
    }
}
