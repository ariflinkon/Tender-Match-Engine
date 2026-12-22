<?php

use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Admin\Backup;
use App\Modules\Alerts\DailyBrief;
use App\Modules\Alerts\DeliverAlerts;
use App\Modules\Alerts\Reminders;
use App\Modules\Billing\Access;
use App\Modules\Billing\Payments;
use App\Modules\Companies\Models\Company;
use App\Modules\Ingestion\CircuitBreaker;
use App\Modules\Ingestion\Collector;
use App\Modules\Ingestion\CollectorStopped;
use App\Modules\Ingestion\CollectorWaiting;
use App\Modules\Ingestion\ManualImport;
use App\Modules\Ingestion\ParseFailed;
use App\Modules\Ingestion\Parsers\NoticeParser;
use App\Modules\Ingestion\Sources\EgpPublicSource;
use App\Modules\Licensing\SyncLicense;
use App\Modules\Matching\MatchCompany;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

/*
 * Everything runs inside the scheduler's own process: the host has no permanent worker and shell commands are not relied on.
 * Times are Bangladesh time. The minute jobs come last, so the timed ones start on time.
 */
$dhaka = 'Asia/Dhaka';
$matchAll = fn (Access $access) => Company::query()->whereNull('suspended_at')->with('subscription.plan.features')->get()->filter($access->canWrite(...))->each(fn (Company $company) => MatchCompany::dispatch($company->id));

Schedule::call(fn (Collector $collector) => $collector->start('sweep'))->name('sweep')->timezone($dhaka)->dailyAt('00:30');
Schedule::call(fn (Collector $collector) => $collector->start('amendments'))->name('amendments')->timezone($dhaka)->dailyAt('03:30')->when(fn () => now('Asia/Dhaka')->dayOfYear % 3 === 0);
Schedule::call(fn (Collector $collector) => $collector->start('recheck'))->name('recheck')->timezone($dhaka)->dailyAt('05:30');
foreach (config('collector.light_times') as $time) {
    Schedule::call(fn (Collector $collector) => $collector->start('light'))->name("light-$time")->timezone($dhaka)->dailyAt($time);
}
Schedule::call(function (EgpPublicSource $portal, CircuitBreaker $circuit): void {
    if ($circuit->state(EgpPublicSource::NAME)->circuit === 'running') {
        try {
            $portal->refreshRobots();
        } catch (CollectorStopped|CollectorWaiting) {
            // The next day tries again.
        }
    }
})->name('robots')->timezone($dhaka)->dailyAt('00:20');

Schedule::call($matchAll)->name('match')->timezone($dhaka)->dailyAt('06:15');
Schedule::call($matchAll)->name('match-day')->timezone($dhaka)->hourlyAt(40)->between('08:00', '23:50');
Schedule::call(fn (DailyBrief $brief) => $brief->sendAll())->name('brief')->timezone($dhaka)->dailyAt('07:00');
Schedule::call(function (Reminders $reminders): void {
    $reminders->documents();
    $reminders->subscriptions();
})->name('reminders')->timezone($dhaka)->dailyAt('09:00');
Schedule::call(fn (Reminders $reminders) => $reminders->closings())->name('closings')->hourlyAt(20);

Schedule::call(function (Collector $collector): void {
    $collector->prune();
    DB::table('sessions')->where('last_activity', '<', now()->subDays(30)->timestamp)->delete();
    DB::table('cache')->where('expiration', '<', now()->timestamp)->delete();
    DB::table('alert_deliveries')->where('created_at', '<', now()->subDays(120))->delete();
})->name('prune')->timezone($dhaka)->dailyAt('03:00');
Schedule::call(fn (Backup $backup) => $backup->run())->name('backup')->timezone($dhaka)->dailyAt('02:30')->when(fn () => filled(config('tender.backup.key')));
Schedule::call(fn (Collector $collector) => $collector->checkSilence())->name('silence')->timezone($dhaka)->dailyAt('10:00');

Schedule::call(fn (Payments $payments) => $payments->recheckPending())->name('payments')->everyFifteenMinutes();
Schedule::call(fn (Payments $payments) => $payments->applyPlanChanges())->name('plan-changes')->hourly();
Schedule::call(fn () => SyncLicense::reconcile())->name('licences')->timezone($dhaka)->dailyAt('04:30');

Schedule::call(fn (DeliverAlerts $alerts) => $alerts->run(15))->name('deliver')->everyMinute()->withoutOverlapping(5);
Schedule::call(fn (Collector $collector) => $collector->work())->name('collect')->everyMinute()->withoutOverlapping(5);

Artisan::command('admin:grant {email} {role=super_admin}', function (string $email, string $role): int {
    $user = User::query()->where('email', strtolower($email))->first();
    if ($user === null || ! in_array($role, ['super_admin', 'support', 'data_editor', 'finance'], true)) {
        $this->error('No such user, or no such role.');

        return 1;
    }
    $user->forceFill(['admin_role' => $role, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
    $this->info("{$user->name} is now $role. They must turn on two-factor sign-in before the admin panel opens.");

    return 0;
})->purpose('Give an existing user an admin role');

Artisan::command('vapid:keys', function (): void {
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    openssl_pkey_export($key, $pem);
    $point = openssl_pkey_get_details($key)['ec'];
    $public = "\x04".str_pad($point['x'], 32, "\0", STR_PAD_LEFT).str_pad($point['y'], 32, "\0", STR_PAD_LEFT);
    $this->line('VAPID_PUBLIC_KEY='.rtrim(strtr(base64_encode($public), '+/', '-_'), '='));
    $this->line('VAPID_PRIVATE_KEY='.base64_encode($pem));
})->purpose('Make a key pair for browser push');

Artisan::command('backup:restore {file} {--force}', function (Backup $backup, string $file): int {
    if (! $this->option('force') && ! $this->confirm('This replaces every row in the current database. Continue?')) {
        return 1;
    }
    $this->info($backup->restore($file).' rows restored.');

    return 0;
})->purpose('Restore an encrypted backup');

Artisan::command('notices:read {files*} {--save}', function (ManualImport $import): int {
    $failed = 0;
    foreach ($this->argument('files') as $file) {
        $html = (string) file_get_contents($file);
        preg_match('/(\d+)\.html$/', $file, $id);
        try {
            $notice = NoticeParser::parse($html, $id[1] ?? '');
            if ($this->option('save')) {
                $import->notice($html);
            }
            $this->line(json_encode([...array_map(fn ($value) => $value instanceof DateTimeInterface ? $value->format('Y-m-d H:i') : $value,
                collect($notice)->only(['external_id', 'nature', 'status', 'method', 'office', 'district_text', 'closes_at', 'security_amount', 'duration_months', 'amendment_no'])->all()), 'lots' => count($notice['lots'])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (ParseFailed $error) {
            $failed++;
            $this->error("$file: {$error->getMessage()}");
        }
    }
    $this->info(count($this->argument('files'))." read, $failed failed.");

    return $failed === 0 ? 0 : 1;
})->purpose('Read notice pages saved as <id>.html, to check the parser or, with --save, to add them');

Artisan::command('app:status', function (EgpPublicSource $portal): void {
    $health = $portal->health();
    $this->table(['', ''], [
        ['Site', config('app.url').'/'.config('tender.base_path').' ('.app()->environment().', debug '.(config('app.debug') ? 'ON' : 'off').')'],
        ['PHP, database', PHP_VERSION.', '.DB::connection()->getServerVersion()],
        ['Collector', $health['circuit'].', '.($health['reason'] ?? 'no reason noted')],
        ['Open Works tenders', Tender::query()->open()->where('nature', 'Works')->count()],
        ['Companies, users', Company::query()->count().', '.User::query()->count()],
        ['Jobs waiting, failed', DB::table('jobs')->count().', '.DB::table('failed_jobs')->count()],
        ['Mail', config('mail.default')],
        ['Payment, licence', config('tender.payment_gateway').', '.config('tender.license_provider')],
        ['Telegram, push, backup key', implode(', ', array_map(fn ($value) => filled($value) ? 'set' : 'missing', [config('tender.telegram.token'), config('tender.push.private_key'), config('tender.backup.key')]))],
        ['Newest backup', collect(Storage::disk(config('tender.backup.disk'))->files('backups'))->sort()->last() ?? 'none yet'],
        ['Address seen for the latest visitor', DB::table('sessions')->latest('last_activity')->value('ip_address') ?? 'none yet'],
    ]);
})->purpose('One look at how the live app is doing');

Artisan::command('admin:candidates', function (): void {
    $this->table(['ID', 'Name', 'Email', 'Signed up (UTC)', 'Role'], User::query()->latest('id')->limit(10)->get()->map(fn (User $user): array => [
        $user->id, $user->name, preg_replace('/^(.{3}).*(.{3}@)/', '$1...$2', $user->email), $user->created_at->toDateTimeString(), $user->admin_role ?? '-',
    ]));
})->purpose('The newest accounts with part of the email hidden, to tell whose is whose before admin:grant');

Artisan::command('user:fix-domain {id} {email}', function (AuditLogger $audit, int $id, string $email): int {
    $email = strtolower($email);
    $user = User::query()->find($id);
    // Only the part after the @ may differ, so this can never hand an account to someone else.
    if ($user === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strstr($user->email, '@', true) !== strstr($email, '@', true) || User::query()->where('email', $email)->exists()) {
        $this->error('No such user, the names before the @ differ, or the address is taken. Nothing changed.');

        return 1;
    }
    $user->forceFill(['email' => $email])->save();
    $audit->record('user.email_domain_fixed', [], $user->id);
    $this->info('Corrected.');

    return 0;
})->purpose('Correct a mistyped email domain, after the owner of the account confirms it');
