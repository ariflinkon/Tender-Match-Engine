<?php

namespace App\Http\Middleware;

use App\Modules\Admin\Models\Announcement;
use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Billing\Access;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Site\MainSite;
use App\Modules\Tenders\Freshness;
use App\Support\Brand;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $current = app(CurrentCompany::class);

        return [
            ...parent::share($request),
            'locale' => fn () => app()->getLocale(),
            'digits' => $user?->digits ?? $request->session()->get('digits', 'bn'),
            'brand' => Brand::shown(...),
            'site' => MainSite::url(),
            'supportEmail' => config('tender.support_email'),
            'flash' => fn () => ['success' => $request->session()->get('success'), 'error' => $request->session()->get('error'), 'invite_link' => $request->session()->get('invite_link')],
            'auth' => ['user' => $user?->only(['id', 'name', 'email', 'locale', 'digits'])],
            // Evaluated when the page renders, after the company is known.
            'company' => fn () => $user === null || ($company = $current->get()) === null ? null : [
                'id' => $company->id, 'name' => $company->name, 'role' => $company->pivot?->role, 'readOnly' => $current->isReadOnly(),
                'access' => app(Access::class)->summary($company),
                'all' => $user->companies()->get(['companies.id', 'name'])->map->only(['id', 'name']),
            ],
            'unread' => fn () => $user === null || $current->id() === null ? 0 : AlertDelivery::query()->where(['user_id' => $user->id, 'channel' => 'in_app', 'read_at' => null])->count(),
            'announcement' => fn () => $user === null ? null : Announcement::query()->where('starts_at', '<=', now())
                ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('starts_at')->first(['id', 'title', 'body']),
            'freshness' => fn () => $current->id() === null ? null : app(Freshness::class)->summary(),
            'admin' => fn () => $request->routeIs('admin.*') ? $request->user('admin')?->only(['name']) : null,
        ];
    }
}
