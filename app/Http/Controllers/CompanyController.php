<?php

namespace App\Http\Controllers;

use App\Modules\Admin\AuditLogger;
use App\Modules\Billing\Access;
use App\Modules\Billing\Trials;
use App\Modules\Companies\CurrentCompany;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Invitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function create(Request $request): Response
    {
        return Inertia::render('companies/create', ['first' => $request->user()->companies()->doesntExist()]);
    }

    public function store(Request $request, Trials $trials, Access $access): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['name' => 'required|string|max:250', 'name_en' => 'nullable|string|max:250', 'phone' => 'required|string|max:20', 'bin' => 'nullable|string|max:30']);
        $phone = Trials::phone($data['phone']) ?? throw ValidationException::withMessages(['phone' => __('app.phone_invalid')]);
        $owned = $user->companies()->wherePivot('role', 'owner')->get();
        $allowed = $owned->isEmpty() ? 1 : $owned->max(fn (Company $company): int => $access->canWrite($company) ? $access->limit($company, 'companies') ?? PHP_INT_MAX : 1);
        if ($owned->count() >= $allowed) {
            throw ValidationException::withMessages(['name' => __('app.company_limit')]);
        }

        $company = DB::transaction(function () use ($user, $data, $phone, $trials, $owned): Company {
            $user->update(['phone' => $phone]);
            $company = Company::query()->create(['name' => $data['name'], 'name_en' => $data['name_en'] ?? null, 'bin_hash' => Trials::binHash($data['bin'] ?? null)]);
            $company->users()->attach($user, ['role' => 'owner']);
            $company->profile()->create(['bin' => $data['bin'] ?? null]);
            $user->update(['current_company_id' => $company->id]);
            // Extra companies are covered by the plan of the first one.
            if ($owned->isEmpty()) {
                $trials->start($company, $user);
            }

            return $company;
        });
        $this->audit->record('company.created', [], $user->id, $company->id);

        return redirect()->route('profile.show')->with('success', __('app.company_created'));
    }

    public function switch(Request $request, int $company): RedirectResponse
    {
        abort_unless($request->user()->companies()->whereKey($company)->exists(), 404);
        $request->user()->update(['current_company_id' => $company]);

        return redirect()->route('dashboard');
    }

    public function team(CurrentCompany $current, Access $access): Response
    {
        $company = $current->get();

        return Inertia::render('team', [
            'members' => $company->users()->get()->map(fn ($user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->pivot->role]),
            'invitations' => Invitation::query()->where('expires_at', '>', now())->get(['id', 'email', 'role', 'expires_at']),
            'limit' => $access->limit($company, 'users'),
        ]);
    }

    public function invite(Request $request, CurrentCompany $current, Access $access): RedirectResponse
    {
        $company = $current->get();
        $data = $request->validate(['email' => 'required|email|max:250', 'role' => 'required|in:manager,member']);
        $email = Str::lower($data['email']);
        $limit = $access->limit($company, 'users');
        $others = Invitation::query()->where('expires_at', '>', now())->where('email', '!=', $email)->count();
        if ($limit !== null && $company->users()->count() + $others >= $limit) {
            throw ValidationException::withMessages(['email' => __('app.user_limit')]);
        }
        if ($company->users()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('app.already_member')]);
        }
        $token = Str::random(48);
        Invitation::query()->updateOrCreate(['email' => $email], ['role' => $data['role'], 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(7)]);
        $link = route('invitations.show', $token);
        rescue(fn () => Mail::raw(__('app.invite_body', ['company' => $company->name, 'link' => $link]), fn (Message $message) => $message->to($email)->subject(__('app.invite_subject', ['company' => $company->name]))));
        $this->audit->record('team.invited', ['role' => $data['role']]);

        // Shown once, so the owner can also send it by phone.
        return back()->with('success', __('app.invited'))->with('invite_link', $link);
    }

    public function showInvitation(string $token, Request $request): Response
    {
        $invitation = $this->invitation($token);

        return Inertia::render('companies/invitation', ['company' => $invitation->company->name, 'email' => $invitation->email, 'token' => $token, 'matches' => Str::lower($request->user()->email) === $invitation->email]);
    }

    public function acceptInvitation(string $token, Request $request): RedirectResponse
    {
        $invitation = $this->invitation($token);
        $user = $request->user();
        abort_unless(Str::lower($user->email) === $invitation->email, 403);
        DB::transaction(function () use ($invitation, $user): void {
            $invitation->company->users()->syncWithoutDetaching([$user->id => ['role' => $invitation->role]]);
            $user->update(['current_company_id' => $invitation->company_id]);
            $invitation->delete();
        });
        $this->audit->record('team.joined', [], $user->id, $invitation->company_id);

        return redirect()->route('dashboard');
    }

    public function cancelInvitation(Invitation $invitation): RedirectResponse
    {
        $invitation->delete();

        return back();
    }

    public function changeRole(int $user, Request $request, CurrentCompany $current): RedirectResponse
    {
        $data = $request->validate(['role' => 'required|in:manager,member']);
        $member = $current->get()->users()->findOrFail($user);
        abort_if($member->pivot->role === 'owner', 403);
        $current->get()->users()->updateExistingPivot($user, $data);
        $this->audit->record('team.role_changed', ['user' => $user, 'role' => $data['role']]);

        return back();
    }

    public function removeMember(int $user, CurrentCompany $current): RedirectResponse
    {
        $member = $current->get()->users()->findOrFail($user);
        abort_if($member->pivot->role === 'owner', 403);
        $current->get()->users()->detach($user);
        $this->audit->record('team.removed', ['user' => $user]);

        return back();
    }

    private function invitation(string $token): Invitation
    {
        return Invitation::query()->withoutGlobalScopes()->with('company')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->firstOrFail();
    }
}
