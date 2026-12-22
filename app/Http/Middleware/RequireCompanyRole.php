<?php

namespace App\Http\Middleware;

use App\Modules\Companies\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCompanyRole
{
    public function __construct(private CurrentCompany $current) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(in_array($this->current->get()?->pivot?->role, $roles, true), 403);

        return $next($request);
    }
}
