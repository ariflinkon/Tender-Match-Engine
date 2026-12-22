<?php

namespace App\Providers;

use App\Modules\Alerts\Reminders;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Matching\RuleBook;
use App\Modules\Tenders\TenderAmended;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(RuleBook::class);
        // Only its two-step codes are used, so it adds no pages of its own.
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::preventLazyLoading(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Event::listen(TenderAmended::class, fn (TenderAmended $event) => app(Reminders::class)->amended($event->tender->id, $event->tender->title, $event->version, $event->changes));
    }
}
