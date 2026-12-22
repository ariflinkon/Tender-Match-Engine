<?php

namespace App\Http\Middleware;

use App\Modules\Admin\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** The admin area: own guard, two-factor sign-in, optional address list, role check, and a log line for every change. */
class AdminAccess
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = config('tender.admin_ips');
        abort_if($allowed !== [] && ! in_array($request->ip(), $allowed, true), 404);

        $admin = Auth::guard('admin')->user();
        if ($admin === null || $admin->admin_role === null || $admin->suspended_at !== null || $admin->two_factor_confirmed_at === null) {
            Auth::guard('admin')->logout();

            return redirect()->route('admin.login');
        }
        abort_unless($roles === [] || $admin->admin_role === 'super_admin' || in_array($admin->admin_role, $roles, true), 403);

        $response = $next($request);
        if (! $request->isMethodSafe()) {
            $this->audit->record('admin.'.str($request->route()->getName())->after('admin.'), [
                'target' => array_map(fn ($value) => is_object($value) ? $value->getKey() : $value, $request->route()->parameters()),
                'status' => $response->getStatusCode(),
                'reason' => mb_substr((string) $request->input('reason'), 0, 250),
            ], $admin->id);
        }

        return $response;
    }
}
