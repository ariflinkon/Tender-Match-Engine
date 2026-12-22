<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\CustomersController;
use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\RulesController;
use App\Models\User;
use App\Modules\Admin\AuditLogger;
use App\Modules\Admin\Models\Announcement;
use App\Modules\Companies\Models\Company;
use App\Modules\Documents\Models\StdTemplate;
use App\Modules\Ingestion\Models\ParseFailure;
use App\Modules\Matching\Models\RuleVersion;
use App\Modules\Site\MainSite;
use App\Modules\Tenders\Models\WorkTypePhrase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Inertia\Response as Page;

/**
 * The data admin for the main admin of geckox.net: the same work as /admin, asked for by a signed server call.
 * The main site has already checked that the person is an administrator. Two things stay behind the code from the phone
 * in /admin and are not offered here: a customer's own data under support consent, and the security log.
 */
class SiteAdminController extends Controller
{
    private const READS = [
        'overview' => [OperationsController::class, 'overview'], 'collector' => [OperationsController::class, 'collector'], 'quality' => [OperationsController::class, 'quality'],
        'matches' => [OperationsController::class, 'matches'], 'match' => [OperationsController::class, 'match'], 'rules' => [RulesController::class, 'index'],
        'rules/preview' => [RulesController::class, 'preview'], 'templates/test' => [RulesController::class, 'testTemplate'],
        'customers' => [CustomersController::class, 'index'], 'customer' => [CustomersController::class, 'show', 'company', Company::class], 'content' => [CustomersController::class, 'content'],
    ];

    /** Path => controller, method, and the record the call names in its body. */
    private const CHANGES = [
        'collector/switch' => [OperationsController::class, 'switchCollector'], 'collector/run' => [OperationsController::class, 'startRun'],
        'quality/import' => [OperationsController::class, 'import'], 'quality/retry' => [OperationsController::class, 'retryFailure', 'failure', ParseFailure::class], 'quality/dismiss' => [OperationsController::class, 'dismissFailure', 'failure', ParseFailure::class],
        'matches/close' => [OperationsController::class, 'closeReport'],
        'rules/weights' => [RulesController::class, 'weights'], 'rules/restore' => [RulesController::class, 'rollback', 'version', RuleVersion::class],
        'phrases/add' => [RulesController::class, 'addPhrase'], 'phrases/delete' => [RulesController::class, 'deletePhrase', 'phrase', WorkTypePhrase::class], 'aliases/add' => [RulesController::class, 'addAlias'],
        'templates/save' => [RulesController::class, 'saveTemplate', 'template', StdTemplate::class], 'templates/activate' => [RulesController::class, 'activateTemplate', 'template', StdTemplate::class],
        'customer/refresh' => [CustomersController::class, 'refresh', 'company', Company::class], 'customer/suspend' => [CustomersController::class, 'suspend', 'company', Company::class], 'user/suspend' => [CustomersController::class, 'suspendUser', 'user', User::class],
        'content/announce' => [CustomersController::class, 'announce'], 'content/end' => [CustomersController::class, 'endAnnouncement', 'announcement', Announcement::class],
    ];

    public function __invoke(string $action, Request $request, MainSite $site, AuditLogger $audit): JsonResponse
    {
        abort_unless($site->sent($request), 401);
        app()->setLocale('en');
        $changes = isset(self::CHANGES[$action]);
        [$controller, $method, $name, $model] = (self::CHANGES[$action] ?? self::READS[$action] ?? abort(404)) + [2 => null, 3 => null];
        $this->takeFile($request);

        $by = null;
        if ($changes) {
            $by = $request->validate(['admin' => 'required|integer', 'reason' => 'required|string|min:3|max:300', 'request' => 'required|uuid']);
            $admin = User::query()->where('geckox_id', $by['admin'])->first();
            abort_if($admin?->suspended_at !== null, 403);
            if ($admin !== null) {
                Auth::guard('admin')->setUser($admin);
            }
            // A signature is good for a minute, so the same call could be sent twice.
            abort_unless(Cache::add('site-admin:'.$by['request'], true, 300), 409, 'This change was already sent.');
        }

        $input = $name === null ? [] : [$name => $model::query()->findOrFail($request->integer($name))];
        if ($request->has('match')) {
            $input['match'] = $request->integer('match');
        }
        // The list pages read their search from the address.
        $request->query->add(array_filter($request->only('q'), is_string(...)));
        $answer = app()->call([app($controller), $method], $input);

        if ($answer instanceof RedirectResponse && ($error = $answer->getSession()?->get('error')) !== null) {
            return response()->json(['ok' => false, 'message' => $error], 422);
        }
        if ($by !== null) {
            $audit->record("site-admin.$action", ['target' => $request->input($name ?? 'match'), 'reason' => mb_substr($by['reason'], 0, 250), 'geckox_admin' => (int) $by['admin']], Auth::guard('admin')->id());
        }

        return response()->json(['ok' => true, 'message' => $answer instanceof RedirectResponse ? $answer->getSession()?->get('success') : null, 'data' => match (true) {
            $answer instanceof Page => $answer->toResponse($this->asPage($request))->getData(true)['props'],
            $answer instanceof JsonResponse => $answer->getData(true),
            default => null,
        }]);
    }

    /** An import arrives inside the signed body, so the signature covers it. The import screen checks it as an upload. */
    private function takeFile(Request $request): void
    {
        $content = $request->json('file_content');
        if (! is_string($content)) {
            return;
        }
        $path = (string) tempnam(sys_get_temp_dir(), 'import');
        file_put_contents($path, (string) base64_decode($content, true));
        app()->terminating(fn () => @unlink($path));
        $request->files->set('file', new UploadedFile($path, basename((string) $request->json('file_name', 'file')), null, null, true));
    }

    private function asPage(Request $request): Request
    {
        $page = $request->duplicate();
        $page->headers->set('X-Inertia', 'true');

        return $page;
    }
}
