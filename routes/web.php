<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\CustomersController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\RulesController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AnalysisController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\SupportConsentController;
use App\Http\Controllers\TenderController;
use App\Http\Controllers\VaultController;
use App\Modules\Companies\ProfileSections;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'home'])->name('home');
Route::inertia('demo', 'public/demo')->name('demo');
if (app()->isLocal()) {
    Route::inertia('preview', 'preview')->name('preview');
}
Route::get('page/{slug}', [PublicController::class, 'page'])->whereIn('slug', PublicController::PAGES)->name('page');
Route::post('language', [PublicController::class, 'language'])->name('language');
Route::get('app.webmanifest', [PublicController::class, 'manifest'])->name('manifest');
Route::get('sw.js', [PublicController::class, 'worker'])->name('worker');
Route::get('up', [PublicController::class, 'health'])->name('health');
Route::post('ipn/eps', [BillingController::class, 'notification'])->middleware('throttle:60,1')->name('billing.notification');
Route::post('telegram/webhook', [AlertController::class, 'telegramWebhook'])->middleware('throttle:120,1')->name('telegram.webhook');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('companies/new', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('companies', [CompanyController::class, 'store'])->middleware('throttle:10,60')->name('companies.store');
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
        Route::put('settings/password', [AccountController::class, 'password'])->middleware('throttle:6,1')->name('account.password');
        Route::post('settings/sign-out-others', [AccountController::class, 'signOutOthers'])->middleware('throttle:6,1')->name('account.sign-out-others');
        Route::get('settings/export', [AccountController::class, 'export'])->middleware('throttle:10,60')->name('account.export');
        Route::delete('settings/account', [AccountController::class, 'destroy'])->middleware('throttle:6,1')->name('account.destroy');
        Route::get('settings/alerts', [AlertController::class, 'settings'])->name('settings.alerts');
        Route::put('settings/alerts', [AlertController::class, 'saveRule'])->name('settings.alerts.save');
        Route::post('settings/push', [AlertController::class, 'subscribePush'])->name('push.subscribe');
        Route::post('settings/telegram', [AlertController::class, 'linkTelegram'])->name('telegram.link');
        Route::delete('settings/telegram', [AlertController::class, 'unlinkTelegram'])->name('telegram.unlink');

        Route::middleware('role:owner')->group(function (): void {
            Route::get('team', [CompanyController::class, 'team'])->name('team.index');
            Route::post('team/invitations', [CompanyController::class, 'invite'])->middleware('throttle:20,60')->name('team.invite');
            Route::delete('team/invitations/{invitation}', [CompanyController::class, 'cancelInvitation'])->name('team.invitations.destroy');
            Route::patch('team/{user}', [CompanyController::class, 'changeRole'])->whereNumber('user')->name('team.role');
            Route::delete('team/{user}', [CompanyController::class, 'removeMember'])->whereNumber('user')->name('team.remove');
            Route::post('support-consent', SupportConsentController::class)->name('support.consent');
            Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
            Route::post('billing/quote', [BillingController::class, 'quote'])->name('billing.quote');
            Route::post('billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:20,60')->name('billing.checkout');
            Route::get('billing/payments/{payment}', [BillingController::class, 'payment'])->whereNumber('payment')->name('billing.payment');
            Route::get('billing/invoices/{invoice}', [BillingController::class, 'invoice'])->whereNumber('invoice')->name('billing.invoice');
        });
    });
});

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    Route::middleware('admin')->group(function (): void {
        Route::get('/', [OperationsController::class, 'overview'])->name('overview');
    });
    Route::middleware('admin:data_editor')->group(function (): void {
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
    });
    Route::middleware('admin:support,data_editor')->group(function (): void {
        Route::get('matches', [OperationsController::class, 'matches'])->name('matches');
        Route::get('matches/{match}', [OperationsController::class, 'match'])->whereNumber('match')->name('matches.show');
        Route::post('matches/{match}/close', [OperationsController::class, 'closeReport'])->whereNumber('match')->name('matches.close');
    });
    Route::middleware('admin:support,finance')->group(function (): void {
        Route::get('customers', [CustomersController::class, 'index'])->name('customers');
        Route::get('customers/{company}', [CustomersController::class, 'show'])->name('customers.show');
    });
    Route::middleware('admin:support')->group(function (): void {
        Route::post('customers/{company}/extend', [CustomersController::class, 'extend'])->name('customers.extend');
        Route::post('customers/{company}/suspend', [CustomersController::class, 'suspend'])->name('customers.suspend');
        Route::get('customers/{company}/support', [CustomersController::class, 'support'])->name('customers.support');
        Route::post('users/{user}/suspend', [CustomersController::class, 'suspendUser'])->name('users.suspend');
        Route::post('users/{user}/verify', [CustomersController::class, 'verifyUser'])->name('users.verify');
        Route::get('content', [CustomersController::class, 'content'])->name('content');
        Route::post('content/announcements', [CustomersController::class, 'announce'])->name('content.announce');
        Route::delete('content/announcements/{announcement}', [CustomersController::class, 'endAnnouncement'])->name('content.announcements.end');
        Route::put('content/pages/{page}', [CustomersController::class, 'savePage'])->name('content.pages.save');
    });
    Route::middleware('admin:finance')->group(function (): void {
        Route::get('billing', [CustomersController::class, 'billing'])->name('billing');
        Route::put('billing/plans/{plan}', [CustomersController::class, 'savePlan'])->name('billing.plans.save');
        Route::post('billing/coupons', [CustomersController::class, 'addCoupon'])->name('billing.coupons.store');
        Route::delete('billing/coupons/{coupon}', [CustomersController::class, 'endCoupon'])->name('billing.coupons.end');
        Route::put('billing/vat', [CustomersController::class, 'saveVat'])->name('billing.vat');
        Route::post('customers/{company}/payments', [CustomersController::class, 'recordPayment'])->name('customers.payment');
        Route::post('payments/{payment}/refund', [CustomersController::class, 'refund'])->name('payments.refund');
    });
    Route::middleware('admin:super_admin')->group(function (): void {
        Route::get('security', [OperationsController::class, 'security'])->name('security');
        Route::post('users/{user}/role', [CustomersController::class, 'setRole'])->name('users.role');
    });
});
