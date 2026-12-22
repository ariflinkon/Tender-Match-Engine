<?php

namespace App\Http\Controllers;

use App\Modules\Alerts\AlertCenter;
use App\Modules\Alerts\Channels\PushChannel;
use App\Modules\Alerts\Channels\TelegramChannel;
use App\Modules\Alerts\Models\AlertDelivery;
use App\Modules\Alerts\Models\AlertRule;
use App\Modules\Alerts\Models\PushSubscription;
use App\Modules\Alerts\Models\TelegramLink;
use App\Modules\Billing\Access;
use App\Modules\Companies\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AlertController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('alerts', [
            'alerts' => AlertDelivery::query()->where(['user_id' => $request->user()->id, 'channel' => 'in_app'])->latest('id')->paginate(30)
                ->through(fn (AlertDelivery $alert): array => [...$alert->only(['id', 'type', 'title', 'body', 'url']), 'read' => $alert->read_at !== null, 'at' => $alert->created_at->toIso8601String()]),
        ]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        AlertDelivery::query()->where(['user_id' => $request->user()->id, 'channel' => 'in_app', 'read_at' => null])->update(['read_at' => now()]);

        return back();
    }

    public function settings(Request $request, AlertCenter $alerts, CurrentCompany $current, Access $access): Response
    {
        $user = $request->user();

        return Inertia::render('settings/alerts', [
            'rules' => collect(AlertCenter::TYPES)->map(fn ($default, string $type): array => $alerts->rule($user, $type)),
            'push' => ['key' => config('tender.push.public_key'), 'devices' => PushSubscription::query()->where('user_id', $user->id)->count()],
            'telegram' => [
                'ready' => filled(config('tender.telegram.token')), 'allowed' => $access->allows($current->get(), 'telegram'), 'bot' => config('tender.telegram.username'),
                'linked' => TelegramLink::query()->where('user_id', $user->id)->whereNotNull('chat_id')->exists(), 'code' => $request->session()->get('telegram_code'),
            ],
        ]);
    }

    public function saveRule(Request $request): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(AlertCenter::TYPES))], 'frequency' => 'required|in:instant,daily,off', 'channels' => 'array', 'channels.*' => 'in:email,push,telegram']);
        AlertRule::query()->updateOrCreate(['user_id' => $request->user()->id, 'type' => $data['type']], ['frequency' => $data['frequency'], 'channels' => $data['channels'] ?? []]);

        return back()->with('success', __('app.saved'));
    }

    public function subscribePush(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => 'required|url|max:1000', 'keys.p256dh' => 'required|string|max:200', 'keys.auth' => 'required|string|max:100']);
        if (! PushChannel::allowed($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => __('app.push_unsupported')]);
        }
        PushSubscription::query()->updateOrCreate(['endpoint_hash' => hash('sha256', $data['endpoint'])], ['user_id' => $request->user()->id, 'endpoint' => $data['endpoint'], 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth']]);

        return response()->json(['ok' => true]);
    }

    /** The service worker asks this after a push, so the push itself carries no content. */
    public function latest(Request $request): JsonResponse
    {
        $alert = AlertDelivery::query()->where(['user_id' => $request->user()->id, 'channel' => 'push'])->latest('updated_at')->first(['title', 'body', 'url']);

        return response()->json($alert);
    }

    public function linkTelegram(Request $request): RedirectResponse
    {
        $code = Str::random(24);
        TelegramLink::query()->updateOrCreate(['user_id' => $request->user()->id], ['code_hash' => hash('sha256', $code), 'code_expires_at' => now()->addMinutes(15)]);

        return back()->with('telegram_code', $code);
    }

    public function unlinkTelegram(Request $request): RedirectResponse
    {
        TelegramLink::query()->where('user_id', $request->user()->id)->delete();

        return back();
    }

    public function telegramWebhook(Request $request): JsonResponse
    {
        $secret = (string) config('tender.telegram.secret');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 404);
        $chat = (string) $request->input('message.chat.id');
        if ($request->input('message.chat.type') === 'private' && preg_match('/^\/start (\w{24})$/', (string) $request->input('message.text'), $part)) {
            $link = TelegramLink::query()->where('code_hash', hash('sha256', $part[1]))->where('code_expires_at', '>', now())->first();
            $link?->update(['chat_id' => $chat, 'code_hash' => null, 'code_expires_at' => null]);
            rescue(fn () => TelegramChannel::message($chat, __($link === null ? 'app.telegram_expired' : 'app.telegram_linked', [], 'bn')));
        }

        return response()->json(['ok' => true]);
    }
}
