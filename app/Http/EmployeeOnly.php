<?php

namespace App\Http;

use Closure;
use Illuminate\Http\Request;

class EmployeeOnly
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()->isEmployee(), 403, 'Employee access required.');

        return $next($request);
    }
}
