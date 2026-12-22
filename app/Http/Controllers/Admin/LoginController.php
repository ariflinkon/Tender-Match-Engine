<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Admin\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

class LoginController extends Controller
{
    public function show(Request $request): Response
    {
        $this->checkAddress($request);

        return Inertia::render('admin/login');
    }

    /** Password and one-time code together, so a wrong answer never says which part was wrong. */
    public function store(Request $request, TwoFactorAuthenticationProvider $twoFactor, AuditLogger $audit): RedirectResponse
    {
        $this->checkAddress($request);
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string', 'code' => 'required|digits:6']);
        $user = User::query()->where('email', Str::lower($data['email']))->whereNotNull('admin_role')->whereNull('suspended_at')->first();
        $passwordOk = Hash::check($data['password'], $user->password ?? Hash::make(Str::random(20)));
        $ok = $user !== null && $passwordOk && $user->two_factor_confirmed_at !== null
            && $twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $data['code']);
        if (! $ok) {
            $audit->record('admin.login_failed', ['email_hash' => substr(hash('sha256', Str::lower($data['email'])), 0, 16)], $user?->id);
            throw ValidationException::withMessages(['email' => __('app.admin_login_failed')]);
        }
        Auth::guard('admin')->login($user);
        $request->session()->regenerate();
        $audit->record('admin.login', [], $user->id);

        return redirect()->route('admin.overview');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->regenerate();

        return redirect()->route('admin.login');
    }

    private function checkAddress(Request $request): void
    {
        $allowed = config('tender.admin_ips');
        abort_if($allowed !== [] && ! in_array($request->ip(), $allowed, true), 404);
    }
}
