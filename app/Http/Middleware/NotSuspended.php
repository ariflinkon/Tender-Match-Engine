<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class NotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->suspended_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('sign-in.problem')->with('problem', 'suspended');
        }

        return $next($request);
    }
}
