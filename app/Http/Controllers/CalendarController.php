<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\Pipeline\Calendar;
use App\Modules\Pipeline\Models\TrackedTender;
use App\Modules\Tenders\Models\Tender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CalendarController extends Controller
{
    /** One tender, for people who add it by hand. */
    public function tender(Tender $tender): Response
    {
        $deposit = TrackedTender::query()->where('tender_id', $tender->id)->first()?->security_deadline;

        return $this->answer(Calendar::file([[$tender, $deposit]], 'Tender '.$tender->external_id))->header('Content-Disposition', "attachment; filename=\"tender-{$tender->external_id}.ics\"");
    }

    /** Every saved tender of the person's companies. A calendar app reads this without signing in, so the key in the address is the lock. */
    public function feed(int $user, string $key): Response
    {
        $person = User::query()->whereNull('suspended_at')->find($user);
        abort_unless($person !== null && hash_equals(Calendar::key($person), $key), 404);
        app()->setLocale($person->locale === 'en' ? 'en' : 'bn');
        $items = TrackedTender::query()->withoutGlobalScopes()->with('tender')->whereIn('company_id', $person->companies()->whereNull('companies.suspended_at')->select('companies.id'))
            ->whereHas('tender', fn ($query) => $query->where('closes_at', '>', now()->subDays(30)))->limit(300)->get();

        return $this->answer(Calendar::file($items->unique('tender_id')->map(fn (TrackedTender $item): array => [$item->tender, $item->security_deadline]), __('guide.calendar.name')));
    }

    /** A new address, for when the old one reached someone it should not have. */
    public function change(Request $request): RedirectResponse
    {
        $request->user()->increment('calendar_version');

        return back()->with('success', __('app.calendar_changed'));
    }

    private function answer(string $file): Response
    {
        return response($file, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'private, max-age=600', 'X-Robots-Tag' => 'noindex']);
    }
}
