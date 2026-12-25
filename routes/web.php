<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\CustomersController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\RulesController;
use App\Http\Controllers\Admin\TwoStepController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SignInController;
use App\Http\Controllers\SiteAdminController;
use App\Http\Controllers\SiteFeedController;
use App\Http\Controllers\SiteSetupController;
use App\Http\Controllers\SupportConsentController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\VaultController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Companies\ProfileSections;
use App\Modules\Site\MainSite;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'home'])->name('home');
if (app()->isLocal()) {
    Route::inertia('preview', 'preview')->name('preview');
}
// Signing in, and links from before the move to geckox.net.
Route::get('login', [SignInController::class, 'start'])->middleware('throttle:30,1,login')->name('login');
Route::get('sso', [SignInController::class, 'finish'])->middleware('throttle:30,1,sign-in.finish')->name('sign-in.finish');
Route::get('sign-in-problem', [SignInController::class, 'showProblem'])->name('sign-in.problem');
Route::post('logout', [SignInController::class, 'signOut'])->name('logout');
foreach (['register' => 'tenders#pricing', 'demo' => 'tenders', 'page/help' => 'tenders', 'page/disclaimer' => 'tenders', 'page/privacy' => 'privacy-policy', 'page/terms' => 'terms', 'page/refund' => 'refund-policy'] as $old => $new) {
    Route::redirect($old, MainSite::url($new));
}
// geckox.net calls these for the first setup and its free preview. Each call is signed.
Route::post('site/setup', [SiteSetupController::class, 'show'])->middleware('throttle:600,1,site.setup')->name('site.setup');
Route::post('site/setup/save', [SiteSetupController::class, 'store'])->middleware('throttle:600,1,site.setup.save')->name('site.setup.save');
Route::post('site/tenders', [SiteFeedController::class, 'index'])->middleware('throttle:600,1,site.tenders')->name('site.tenders');
Route::post('site/tenders/{tender}', [SiteFeedController::class, 'show'])->whereNumber('tender')->middleware('throttle:600,1,site.tenders.show')->name('site.tenders.show');
// The sign and the pictures of the software, for everybody and without a session (App\Support\Brand).
Route::withoutMiddleware('web')->group(function (): void {
    Route::get('brand/{file}', [BrandController::class, 'picture'])->where('file', '[a-f0-9]{40}\.(png|svg)')->name('brand.picture');
    Route::get('brand-mark/{main}-{accent}.svg', [BrandController::class, 'mark'])->where(['main' => '[a-fA-F0-9]{6}', 'accent' => '[a-fA-F0-9]{6}'])->name('brand.mark');
});
// What an administrator of geckox.net chooses on the Branding page. Each call is signed.
Route::withoutMiddleware(HandleInertiaRequests::class)->middleware('throttle:300,1,site.brand')->controller(BrandController::class)->prefix('site')->group(function (): void {
    Route::post('face', 'face')->name('site.face');
    Route::post('admin/branding', 'show')->name('site.branding');
    Route::post('admin/branding/save', 'save')->name('site.branding.save');
    Route::post('admin/branding/back', 'back')->name('site.branding.back');
});

// The same data screens inside the main admin of geckox.net (Cloud projects). Each call is signed.
Route::post('site/admin/{action}', SiteAdminController::class)->where('action', '[a-z/-]+')->withoutMiddleware(HandleInertiaRequests::class)->middleware('throttle:300,1,site.admin')->name('site.admin');
Route::get('calendar/{user}/{key}.ics', [CalendarController::class, 'feed'])->whereNumber('user')->middleware('throttle:60,1,calendar.feed')->name('calendar.feed');
Route::post('language', [PublicController::class, 'language'])->name('language');
Route::get('app.webmanifest', [PublicController::class, 'manifest'])->name('manifest');
Route::get('sw.js', [PublicController::class, 'worker'])->name('worker');
Route::get('up', [PublicController::class, 'health'])->name('health');
Route::post('telegram/webhook', [AlertController::class, 'telegramWebhook'])->middleware('throttle:120,1,telegram.webhook')->name('telegram.webhook');

Route::middleware('auth')->group(function (): void {
    Route::get('companies/new', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('companies', [CompanyController::class, 'store'])->middleware('throttle:10,60,companies.store')->name('companies.store');
    Route::post('companies/{company}/switch', [CompanyController::class, 'switch'])->whereNumber('company')->name('companies.switch');
    Route::get('invitations/{token}', [CompanyController::class, 'showInvitation'])->name('invitations.show');
    Route::post('invitations/{token}', [CompanyController::class, 'acceptInvitation'])->name('invitations.accept');
    Route::get('push/latest', [AlertController::class, 'latest'])->name('push.latest');

    Route::middleware('company')->group(function (): void {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('tenders', [TenderController::class, 'index'])->name('tenders.index');
        Route::get('tenders/{tender}', [TenderController::class, 'show'])->name('tenders.show');
        Route::post('tenders/{tender}/track', [TenderController::class, 'track'])->name('tenders.track');
        Route::delete('tenders/{tender}/track', [TenderController::class, 'untrack'])->name('tenders.untrack');
        Route::post('tenders/{tender}/plan', [TenderController::class, 'plan'])->name('tenders.plan');
        Route::get('tenders/{tender}/calendar', [CalendarController::class, 'tender'])->name('tenders.calendar');
        Route::post('tenders/{tender}/report', [TenderController::class, 'report'])->name('tenders.report');
        Route::get('capacity', [TenderController::class, 'capacity'])->name('capacity');
        Route::post('filters', [TenderController::class, 'saveFilter'])->name('filters.store');
        Route::delete('filters/{filter}', [TenderController::class, 'deleteFilter'])->name('filters.destroy');

        Route::get('tenders/{tender}/analysis', [AnalysisController::class, 'create'])->name('analyses.create');
        Route::post('tenders/{tender}/analysis', [AnalysisController::class, 'store'])->name('analyses.store');
        Route::get('analyses/{analysis}', [AnalysisController::class, 'show'])->name('analyses.show');
        Route::put('analyses/{analysis}', [AnalysisController::class, 'update'])->name('analyses.update');
        Route::post('analyses/{analysis}/joint-venture', [AnalysisController::class, 'simulate'])->name('analyses.simulate');
        Route::get('analyses/{analysis}/report', [AnalysisController::class, 'report'])->name('analyses.report');

        Route::get('pipeline', [PipelineController::class, 'index'])->name('pipeline.index');
        Route::get('pipeline/export', [PipelineController::class, 'export'])->name('pipeline.export');
        Route::get('pipeline/{item}', [PipelineController::class, 'show'])->name('pipeline.show');
        Route::patch('pipeline/{item}', [PipelineController::class, 'update'])->name('pipeline.update');
        Route::post('pipeline/{item}/notes', [PipelineController::class, 'note'])->name('pipeline.note');
        Route::post('pipeline/{item}/tasks', [PipelineController::class, 'addTask'])->name('pipeline.tasks.store');
        Route::patch('tasks/{task}', [PipelineController::class, 'toggleTask'])->name('pipeline.tasks.toggle');
        Route::delete('tasks/{task}', [PipelineController::class, 'deleteTask'])->name('pipeline.tasks.destroy');

        Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');
        Route::post('alerts/read', [AlertController::class, 'readAll'])->name('alerts.read');

        // Financial figures are for the people who run the company.
        Route::middleware('role:owner,manager')->group(function (): void {
            Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::post('profile/{section}', [ProfileController::class, 'storeItem'])->whereIn('section', array_keys(ProfileSections::MODELS))->name('profile.items.store');
            Route::put('profile/{section}/{item}', [ProfileController::class, 'updateItem'])->whereIn('section', array_keys(ProfileSections::MODELS))->whereNumber('item')->name('profile.items.update');
            Route::delete('profile/{section}/{item}', [ProfileController::class, 'destroyItem'])->whereIn('section', array_keys(ProfileSections::MODELS))->whereNumber('item')->name('profile.items.destroy');
        });
        Route::get('documents', [VaultController::class, 'index'])->name('documents.index');
        Route::post('documents', [VaultController::class, 'store'])->name('documents.store');
        Route::put('documents/{document}', [VaultController::class, 'update'])->name('documents.update');
        Route::delete('documents/{document}', [VaultController::class, 'destroy'])->name('documents.destroy');
        Route::get('documents/{document}/file', [VaultController::class, 'file'])->middleware('signed')->name('documents.file');
    });

    // These stay open when access has lapsed.
    Route::middleware('company:always')->group(function (): void {
        Route::get('settings/account', [AccountController::class, 'edit'])->name('account.edit');
        Route::patch('settings/account', [AccountController::class, 'update'])->name('account.update');
        Route::post('settings/calendar', [CalendarController::class, 'change'])->middleware('throttle:6,1,calendar.change')->name('calendar.change');
        Route::get('settings/export', [AccountController::class, 'export'])->middleware('throttle:10,60,account.export')->name('account.export');
        Route::delete('settings/account', [AccountController::class, 'destroy'])->middleware('throttle:6,1,account.destroy')->name('account.destroy');
        Route::get('settings/alerts', [AlertController::class, 'settings'])->name('settings.alerts');
        Route::put('settings/alerts', [AlertController::class, 'saveRule'])->name('settings.alerts.save');
        Route::post('settings/push', [AlertController::class, 'subscribePush'])->name('push.subscribe');
        Route::post('settings/telegram', [AlertController::class, 'linkTelegram'])->name('telegram.link');
        Route::delete('settings/telegram', [AlertController::class, 'unlinkTelegram'])->name('telegram.unlink');

        Route::middleware('role:owner')->group(function (): void {
            Route::get('team', [CompanyController::class, 'team'])->name('team.index');
            Route::post('team/invitations', [CompanyController::class, 'invite'])->middleware('throttle:20,60,team.invite')->name('team.invite');
            Route::delete('team/invitations/{invitation}', [CompanyController::class, 'cancelInvitation'])->name('team.invitations.destroy');
            Route::patch('team/{user}', [CompanyController::class, 'changeRole'])->whereNumber('user')->name('team.role');
            Route::delete('team/{user}', [CompanyController::class, 'removeMember'])->whereNumber('user')->name('team.remove');
            Route::post('support-consent', SupportConsentController::class)->name('support.consent');
            Route::get('plan', PlanController::class)->name('plan');
        });
    });
});

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('sign-in', [SignInController::class, 'admin'])->middleware('throttle:20,1,sign-in')->name('sign-in');
    Route::get('login', [TwoStepController::class, 'show'])->name('login');
    Route::post('login', [TwoStepController::class, 'store'])->middleware('throttle:5,1,login.store')->name('login.store');
    Route::post('logout', [TwoStepController::class, 'destroy'])->name('logout');

    Route::middleware('admin')->group(function (): void {
        Route::get('/', [OperationsController::class, 'overview'])->name('overview');
        Route::get('collector', [OperationsController::class, 'collector'])->name('collector');
        Route::post('collector/switch', [OperationsController::class, 'switchCollector'])->name('collector.switch');
        Route::post('collector/run', [OperationsController::class, 'startRun'])->name('collector.run');
        Route::get('quality', [OperationsController::class, 'quality'])->name('quality');
        Route::post('quality/import', [OperationsController::class, 'import'])->name('quality.import');
        Route::post('quality/failures/{failure}/retry', [OperationsController::class, 'retryFailure'])->name('quality.retry');
        Route::delete('quality/failures/{failure}', [OperationsController::class, 'dismissFailure'])->name('quality.dismiss');
        Route::get('rules', [RulesController::class, 'index'])->name('rules');
        Route::post('rules/weights', [RulesController::class, 'weights'])->name('rules.weights');
        Route::post('rules/phrases', [RulesController::class, 'addPhrase'])->name('rules.phrases.store');
        Route::delete('rules/phrases/{phrase}', [RulesController::class, 'deletePhrase'])->name('rules.phrases.destroy');
        Route::post('rules/preview', [RulesController::class, 'preview'])->name('rules.preview');
        Route::post('rules/versions/{version}/restore', [RulesController::class, 'rollback'])->name('rules.rollback');
        Route::post('rules/aliases', [RulesController::class, 'addAlias'])->name('rules.aliases.store');
        Route::post('rules/templates/test', [RulesController::class, 'testTemplate'])->name('rules.templates.test');
        Route::post('rules/templates/{template}', [RulesController::class, 'saveTemplate'])->name('rules.templates.save');
        Route::post('rules/templates/{template}/activate', [RulesController::class, 'activateTemplate'])->name('rules.templates.activate');
        Route::get('matches', [OperationsController::class, 'matches'])->name('matches');
        Route::get('matches/{match}', [OperationsController::class, 'match'])->whereNumber('match')->name('matches.show');
        Route::post('matches/{match}/close', [OperationsController::class, 'closeReport'])->whereNumber('match')->name('matches.close');
        Route::get('customers', [CustomersController::class, 'index'])->name('customers');
        Route::get('customers/{company}', [CustomersController::class, 'show'])->name('customers.show');
        Route::post('customers/{company}/refresh', [CustomersController::class, 'refresh'])->name('customers.refresh');
        Route::post('customers/{company}/suspend', [CustomersController::class, 'suspend'])->name('customers.suspend');
        Route::get('customers/{company}/support', [CustomersController::class, 'support'])->name('customers.support');
        Route::post('users/{user}/suspend', [CustomersController::class, 'suspendUser'])->name('users.suspend');
        Route::get('content', [CustomersController::class, 'content'])->name('content');
        Route::post('content/announcements', [CustomersController::class, 'announce'])->name('content.announce');
        Route::delete('content/announcements/{announcement}', [CustomersController::class, 'endAnnouncement'])->name('content.announcements.end');
        Route::get('security', [OperationsController::class, 'security'])->name('security');
    });
});
