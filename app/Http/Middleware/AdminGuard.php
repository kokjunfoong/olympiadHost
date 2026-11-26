<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminGuard
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::user()?->isAdmin()) {
            return $next($request);  // Allow the request to proceed
        }

        // If not, redirect to the unauthorized page
        return redirect()->route('unauthorized');
    }
}

