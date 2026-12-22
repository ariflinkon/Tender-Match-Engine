<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\Companies\NewCompany;
use App\Modules\Site\Accounts;
use App\Modules\Site\Entitlements;
use App\Modules\Site\MainSite;
use App\Modules\Tenders\Models\District;
use App\Modules\Tenders\Models\WorkType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a new owner must answer first. geckox.net shows the page, the same for every tool (docs/online-tools.md there). */
class SiteSetupController extends Controller
{
    public function __construct(private MainSite $site, private Accounts $accounts, private Entitlements $entitlements) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->person($request);
        // An account that cannot come in yet goes on to the sign-in, which says why.
        if ($user === null || $user->suspended_at !== null || $user->companies()->wherePivot('role', 'owner')->exists()) {
            return response()->json(['ready' => true]);
        }
        $member = $user->companies()->exists();
        $name = 'name_'.app()->getLocale();
        $other = app()->getLocale() === 'bn' ? 'name_en' : 'name_bn';
        $options = fn ($rows) => $rows->map(fn ($row): array => ['value' => $row->code, 'label' => $row->{$name}, 'find' => $row->{$other}])->all();

        // With a plan of their own they start their own company, also when they are in somebody else's team.
        return response()->json($member && $user->access === null ? ['ready' => true] : ['ready' => false, 'member' => $member, 'fields' => [
            ['name' => 'work_types', 'type' => 'choices', 'label' => __('app.setup.works'), 'options' => $options(WorkType::query()->get())],
            ['name' => 'districts', 'type' => 'choices', 'label' => __('app.setup.districts'), 'options' => $options(District::query()->orderBy('name_en')->get())],
        ]]);
    }

    public function store(Request $request, NewCompany $new): JsonResponse
    {
        $user = $this->person($request);
        abort_if($user === null || $user->suspended_at !== null || $user->access === null, 403);
        $answers = $request->validate(
            ['answers.company' => 'required|string|max:250'] + collect(NewCompany::RULES)->mapWithKeys(fn (string $rule, string $field): array => ["answers.$field" => $rule])->all(),
            attributes: ['answers.company' => __('app.setup.company'), 'answers.work_types' => __('app.setup.work_type'), 'answers.districts' => __('app.setup.district')],
        )['answers'];
        $new->first($user, ['name' => $answers['company'], 'work_types' => $answers['work_types'], 'districts' => $answers['districts']]);

        return response()->json(['ok' => true]);
    }

    /** The customer this call is about, as geckox.net knows them now. */
    private function person(Request $request): ?User
    {
        abort_unless($this->site->sent($request), 401);
        $data = $request->validate(['locale' => 'required|in:bn,en', 'user' => 'required|array', 'user.id' => 'required|integer', 'access' => 'present|nullable|array']);
        app()->setLocale($data['locale']);
        $user = $this->accounts->sync($request->input('user'));
        if ($user !== null) {
            $this->entitlements->store($user, $request->input('access'));
        }

        return $user;
    }
}
