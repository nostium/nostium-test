<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;

class ActiveUser
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()->active, 403, 'This account is inactive.');

        return $next($request);
    }
}
