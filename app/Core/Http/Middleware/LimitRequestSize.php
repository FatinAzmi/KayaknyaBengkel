<?php

namespace App\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** OWASP API4: body permintaan dibatasi (bawaan 64 KB; seluruh payload API ini kecil). */
class LimitRequestSize
{
    public function handle(Request $request, Closure $next): Response
    {
        $limit = (int) config('kayaknya.max_request_kb') * 1024;
        $size = max((int) $request->header('Content-Length', 0), strlen($request->getContent()));

        if ($size > $limit) {
            abort(413);
        }

        return $next($request);
    }
}
