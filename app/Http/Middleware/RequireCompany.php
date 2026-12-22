<?php

namespace App\Http\Middleware;

use App\Modules\Billing\Access;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Site\Entitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sets the company for this request from the user's memberships, and blocks changes when access is read-only. */
class RequireCompany
{
    public function __construct(private CurrentCompany $current, private Access $access, private Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $mode = ''): Response
    {
        $user = $request->user();
        $company = $user->companies()->find($user->current_company_id) ?? $user->companies()->first();
        if ($company === null) {
            return redirect()->guest(route('companies.create'));
        }
        if ($request->isMethodSafe() && ($owner = $company->users()->wherePivot('role', 'owner')->first()) !== null) {
            $this->entitlements->refresh($owner);
        }
        $readOnly = $company->suspended_at !== null || ! $this->access->canWrite($company);
        $this->current->set($company, $readOnly);

        // Paying, exporting and team removal must work when access has lapsed.
        if ($readOnly && $mode !== 'always' && ! $request->isMethodSafe()) {
            return back()->with('error', __('app.read_only'));
        }

        return $next($request);
    }
}
