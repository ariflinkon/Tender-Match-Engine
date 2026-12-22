<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Site\MainSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The second step for administrators of geckox.net: a code from their phone. The first visit sets it up. */
class TwoStepController extends Controller
{
    private const MINUTES = 10;

    public function show(Request $request, EnableTwoFactorAuthentication $enable): Response|RedirectResponse
    {
        $user = $this->person($request);
        if ($user === null) {
            return redirect()->route('admin.sign-in');
        }
        if ($user->two_factor_confirmed_at === null) {
            $enable($user);
        }

        return Inertia::render('admin/login', ['qr' => $user->two_factor_confirmed_at === null ? $user->twoFactorQrCodeSvg() : null]);
    }

    public function store(Request $request, TwoFactorAuthenticationProvider $codes, AuditLogger $audit): RedirectResponse
    {
        $user = $this->person($request);
        if ($user === null || $user->two_factor_secret === null) {
            return redirect()->route('admin.sign-in');
        }
        $data = $request->validate(['code' => 'required|digits:6']);
        if (! $codes->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $data['code'])) {
            $audit->record('admin.login_failed', [], $user->id);
            throw ValidationException::withMessages(['code' => __('app.code_wrong')]);
        }
        if ($user->two_factor_confirmed_at === null) {
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        }
        Auth::guard('admin')->login($user);
        $request->session()->forget('admin_step');
        $request->session()->regenerate();
        $audit->record('admin.login', [], $user->id);

        return redirect()->route('admin.overview');
    }

    public function destroy(Request $request): HttpResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->regenerate();

        return Inertia::location(MainSite::url('panel'));
    }

    /** Who the main site just confirmed as an administrator, for a short time. */
    private function person(Request $request): ?User
    {
        $allowed = config('tender.admin_ips');
        abort_if($allowed !== [] && ! in_array($request->ip(), $allowed, true), 404);
        $step = $request->session()->get('admin_step');

        return $step === null || $step['at'] < time() - self::MINUTES * 60 ? null
            : User::query()->whereNotNull('admin_role')->whereNull('suspended_at')->find($step['user']);
    }
}
