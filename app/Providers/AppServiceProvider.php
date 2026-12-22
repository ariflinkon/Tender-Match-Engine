<?php

namespace App\Providers;

use App\Modules\Admin\AuditLogger;
use App\Modules\Alerts\Reminders;
use App\Modules\Billing\Gateways\EpsGateway;
use App\Modules\Billing\Gateways\FakeGateway;
use App\Modules\Billing\Gateways\NoGateway;
use App\Modules\Billing\PaymentGateway;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Licensing\LicenseProvider;
use App\Modules\Licensing\NoLicenseProvider;
use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\TenderAmended;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(RuleBook::class);
        $this->app->bind(PaymentGateway::class, fn () => match (config('tender.payment_gateway')) {
            'eps' => new EpsGateway,
            // The fake one accepts any payment, so production can never select it.
            'fake' => $this->app->isProduction() ? new NoGateway : new FakeGateway,
            default => new NoGateway,
        });
        $this->app->bind(LicenseProvider::class, NoLicenseProvider::class);
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::preventLazyLoading(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Password::defaults(fn (): Password => Password::min(10)->letters()->numbers());
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Event::listen(TenderAmended::class, fn (TenderAmended $event) => app(Reminders::class)->amended($event->tender->id, $event->tender->title, $event->version, $event->changes));
        Event::listen(Login::class, fn (Login $event) => $event->guard === 'web' ? app(AuditLogger::class)->record('login', [], $event->user->id) : null);
        Event::listen(Failed::class, fn (Failed $event) => app(AuditLogger::class)->record('login_failed', [], $event->user?->id));
    }
}
